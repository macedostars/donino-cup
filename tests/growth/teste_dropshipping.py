#!/usr/bin/env python3
"""Dropshipping (Growth fase 6b) — hub de fornecedores, importação em 1 clique e fila de envio. Bancada real
(pacote montado + PHP + MariaDB) contra uma CJ de mentira (tests/cj_falsa.php).

Prova o que importa:
  - a sincronização só traz produto com estoque no BRASIL, tira nota baixa e sem estoque, e o preço sugerido
    respeita a margem mínima (2,2× custo + frete);
  - importar cria RASCUNHO (fora da venda) com fotos e variações; publicar abaixo da margem é recusado;
  - pedido de produto do hub exige endereço válido; a compra rápida do Mart não vende sem endereço;
  - nada vai ao fornecedor antes do pagamento; com o envio automático desligado, só depois da aprovação;
  - o pedido vai à CJ uma vez só, mesmo quando a resposta se perde (recupera pelo orderNumber);
  - rastreio da CJ leva o pedido a "enviado"; reembolso cancela a fila ou avisa que já foi ao fornecedor;
  - custo que sobe e derruba a margem tira o produto da venda; token vencido é renovado;
  - endereço é apagado no prazo (LGPD).

Variáveis (o runner tests/dropshipping_test.sh preenche): GROWTH_API, GROWTH_SEC, GROWTH_DB_*, CJ_FALSA_DIR,
DROP_CRON (comando do cron), DROP_PHP_UNIT (script PHP das funções puras).
"""
import json, os, re, subprocess, sys, time
sys.path.insert(0, os.path.dirname(__file__))
import teste_core as T
from teste_core import chamar, confere, sql, MASTER, ADMIN, ANA, BRUNO, FILHO

CJ = os.environ['CJ_FALSA_DIR']
CRON = os.environ['DROP_CRON']
PRODUTOS = os.path.join(T.SEC, 'produtos.json')
EXT = os.path.join(T.SEC, 'growth-mart-extensao.json')
CONFIG = os.path.join(T.SEC, 'config.php')
IMG = 'https://cf.cjdropshipping.com/img/'

def cj_estado(): return json.load(open(os.path.join(CJ, 'estado.json')))
def cj_mudar(f):
    e = cj_estado(); f(e); json.dump(e, open(os.path.join(CJ, 'estado.json'), 'w'))
def cj_chamadas(caminho=None):
    linhas = [json.loads(l) for l in open(os.path.join(CJ, 'chamadas.jsonl'))] if os.path.exists(os.path.join(CJ, 'chamadas.jsonl')) else []
    return [l for l in linhas if caminho is None or l['p'] == caminho]
def cron(modo):
    r = subprocess.run(['php', CRON, modo], capture_output=True, text=True, timeout=120)
    return r.returncode, r.stdout + r.stderr
def catalogo(): return json.load(open(PRODUTOS))
def ext(): return json.load(open(EXT)) if os.path.exists(EXT) else {}
def fila(pedido):
    l = sql(f"SELECT estado, IFNULL(external_order_id,''), IFNULL(rastreio,''), tentativas FROM drop_fulfillment_orders WHERE pedido_id='{pedido}'")
    return l.split('\t') if l else None

def variante(vid, preco, estoque_br, estoque_cn=0, chave='Black'):
    inv = [{'countryCode': 'BR', 'totalInventory': estoque_br}] if estoque_br else []
    if estoque_cn: inv.append({'countryCode': 'CN', 'totalInventory': estoque_cn})
    return {'vid': vid, 'variantSku': 'SKU-' + vid, 'variantKey': chave, 'variantSellPrice': preco, 'variantImage': IMG + vid + '.jpg', 'inventories': inv}

def produto(nome, variantes, listados=1000, cat='Pet Supplies'):
    return {'productNameEn': nome, 'description': '<p>Ótimo produto</p>', 'productImageSet': [IMG + nome.replace(' ', '') + '-1.jpg', IMG + nome.replace(' ', '') + '-2.jpg'],
            'suggestSellPrice': '12.00-19.00', 'listedNum': listados, 'categoryName': cat, 'variants': variantes}

ENTREGA = {'nome': 'Bruno Teste', 'cpf': '529.982.247-25', 'telefone': '(11) 98765-4321', 'cep': '01310-100', 'logradouro': 'Av. Paulista',
           'numero': '1000', 'complemento': 'ap 12', 'bairro': 'Bela Vista', 'cidade': 'São Paulo', 'uf': 'SP'}
seq = [0]
def chave(): seq[0] += 1; return f'drop-chave-{seq[0]}-{int(time.time()*1000)}'

def limpar():
    sql("DELETE FROM drop_fulfillment_orders; DELETE FROM drop_store_links; DELETE FROM drop_hub_variants; DELETE FROM drop_hub_products; "
        "DELETE FROM drop_suppliers; DELETE FROM cg_pedido_entrega; DELETE FROM cg_pedidos WHERE produto_id LIKE 'drop-%'; DELETE FROM cg_limites")

def main():
    cat_original = open(PRODUTOS).read() if os.path.exists(PRODUTOS) else None
    ext_original = open(EXT).read() if os.path.exists(EXT) else None
    try:
        limpar()
        cj_mudar(lambda e: e.update(produtos={
            'pid-bom': produto('Pet Water Bottle', [variante('v-bom-1', '4.00', 100, chave='Blue'), variante('v-bom-2', '5.00', 50, chave='Pink')], listados=3200),
            'pid-unico': produto('LED Strip', [variante('v-unico', '10.00', 30)], listados=800, cat='Home'),
            'pid-nota': produto('Cheap Earbuds', [variante('v-nota', '3.00', 200)], listados=5000),
            'pid-china': dict(produto('Only China', [variante('v-cn', '2.00', 0, estoque_cn=999)]), mente_na_busca=True),
        }, comentarios={
            'pid-bom': {'list': [{'score': 5}, {'score': 5}, {'score': 4}], 'total': 40},
            'pid-nota': {'list': [{'score': 2}, {'score': 1}, {'score': 3}, {'score': 2}, {'score': 2}], 'total': 12},
        }))

        print('== 1. funções puras (preço, CPF, feed)')
        r = subprocess.run(['php', os.environ['DROP_PHP_UNIT']], capture_output=True, text=True)
        for linha in r.stdout.strip().splitlines():
            nome, res = linha.rsplit('=', 1); confere(nome, res == 'ok', linha)
        confere('script das funções puras rodou', r.returncode == 0 and r.stdout.strip() != '', r.stderr[-300:])

        print('== 2. quem pode')
        s, d = chamar(ANA, 'cg_drop_status'); confere('cliente não vê o painel de fornecedores', s == 403, d)
        s, d = chamar(ANA, 'cg_drop_importar', hub_product_id=1); confere('cliente não importa', s == 403, d)
        s, d = chamar(FILHO, 'cg_drop_hub_listar'); confere('conta infantil não entra', s in (403, 401) or d.get('ok') is False, d)
        s, u = chamar('tok-papel', 'usuarios'); s2, d2 = chamar('tok-papel', 'cg_drop_status')
        confere('a Community decide "admin" igual ao app (uma fonte só)', bool(u.get('admin')) == (s2 == 200), (u.get('admin'), s2, d2))
        s, u = chamar(ADMIN, 'usuarios')
        confere('o app diz que o admin é admin', u.get('admin') is True, u)
        s, d = chamar(ADMIN, 'cg_drop_status')
        confere('admin vê o status', d.get('ok') is True, d)
        confere('CJ configurada pela constante do config.php', d.get('cj_configurada') is True and d.get('cj_sandbox') is True, d)
        confere('envio automático desligado por padrão', d.get('envio_automatico') is False and d.get('pagar_com_saldo_cj') is False, d)
        confere('a chave da CJ não fica no banco', sql("SELECT COUNT(*) FROM drop_suppliers WHERE credencial_ref='DROP_CJ_API_KEY'") == '1'
                and 'chave-cj-teste' not in sql("SELECT CONCAT_WS('|', nome, IFNULL(base_url,''), IFNULL(credencial_ref,'')) FROM drop_suppliers"))

        print('== 3. sincronização: só Brasil, filtros e preço')
        s, d = chamar(ADMIN, 'cg_drop_sincronizar'); confere('sincronizar responde ok', d.get('ok') is True, d)
        confere('a tela recebe a frase do que aconteceu', any('encontrado(s)' in x and 'no hub' in x for x in d.get('resumo', [])), d.get('resumo'))
        buscas = cj_chamadas('/product/listV2')
        confere('a busca pede só estoque no Brasil (countryCode=BR)', buscas and all(b['q'].get('countryCode') == 'BR' for b in buscas), buscas[:1])
        confere('frete calculado Brasil → Brasil', all(c['corpo']['startCountryCode'] == 'BR' and c['corpo']['endCountryCode'] == 'BR' for c in cj_chamadas('/logistic/freightCalculate')))
        confere('pediu o token uma vez só', cj_estado()['tokens_emitidos'] == 1, cj_estado()['tokens_emitidos'])
        confere('o token fica fora do banco, em arquivo 0600', oct(os.stat(os.path.join(T.SEC, 'drop-cj-token.json')).st_mode & 0o777) == '0o600')
        ativos = sql("SELECT external_product_id FROM drop_hub_products WHERE ativo=1 ORDER BY external_product_id").split('\n')
        confere('ficam no hub só os bons com estoque no Brasil', ativos == ['pid-bom', 'pid-unico'], ativos)
        confere('nota baixa fica fora', 'avaliação baixa' in sql("SELECT motivo_inativo FROM drop_hub_products WHERE external_product_id='pid-nota'"))
        confere('sem estoque no Brasil fica fora', sql("SELECT motivo_inativo FROM drop_hub_products WHERE external_product_id='pid-china'") == 'sem estoque no Brasil')
        s, d = chamar(ADMIN, 'cg_drop_hub_listar')
        itens = {i['titulo']: i for i in d.get('itens', [])}
        bom = itens.get('Pet Water Bottle', {})
        confere('vitrine mostra só os ativos', set(itens) == {'Pet Water Bottle', 'LED Strip'}, list(itens))
        confere('selo "Estoque Brasil"', bom.get('selo') == 'Estoque Brasil' and bom.get('origem') == 'BR', bom)
        confere('custo = menor variação (US$ 4) e frete mais barato (US$ 2)', bom.get('custo_usd') == 4 and bom.get('frete_usd') == 2, bom)
        confere('preço sugerido 2,2 × 6 = 13,20 → 13,90', bom.get('preco_sugerido_usd') == 13.9, bom)
        confere('lucro estimado = 13,90 − 6 = 7,90', bom.get('lucro_estimado_usd') == 7.9, bom)
        confere('margem nunca abaixo de 2,2×', all(i['margem_x'] >= 2.2 for i in d['itens']), [i['margem_x'] for i in d['itens']])
        confere('o mais vendido vem primeiro (pontuação)', d['itens'][0]['titulo'] == 'Pet Water Bottle', [i['titulo'] for i in d['itens']])
        confere('nota e prazo do frete aparecem', bom.get('nota') == 4.67 and bom.get('prazo_dias') == 7, bom)
        hub_bom = bom['id']; hub_unico = itens['LED Strip']['id']

        print('== 4. importar em 1 clique')
        s, d = chamar(ADMIN, 'cg_drop_importar', hub_product_id=hub_bom)
        pid = d.get('produto_id', '')
        confere('importa como rascunho', d.get('ok') is True and d.get('rascunho') is True and pid.startswith('drop-'), d)
        c = catalogo().get(pid, {})
        confere('produto no Mart, FORA da venda', c.get('ativo') is False and c.get('preco_dolar') == 13.9 and c.get('tipo') == 'interno', c)
        e = ext().get(pid, {})
        confere('extensão: dropshipping, fotos e fornecedor', e.get('modelo_entrega') == 'dropshipping' and len(e.get('galeria', [])) == 2 and e['fornecedor']['ativo'] is True, e)
        confere('2 variações; a mais cara mantém a margem (+1 × 2,2 = +2,20)', [(v['nome'], v['preco_adicional_usd'], v['estoque']) for v in e.get('variacoes', [])] == [('Blue', 0, 100), ('Pink', 2.2, 50)], e.get('variacoes'))
        confere('vínculo por variação (vid da CJ)', sql(f"SELECT GROUP_CONCAT(CONCAT(variacao_id,':',external_sku_id) ORDER BY variacao_id) FROM drop_store_links WHERE produto_id='{pid}'") == 'v1:v-bom-1,v2:v-bom-2')
        s, d = chamar(ADMIN, 'cg_drop_importar', hub_product_id=hub_bom); confere('importar de novo não duplica', d.get('repetido') is True and d.get('produto_id') == pid, d)
        s, d = chamar(ADMIN, 'cg_drop_importar', hub_product_id=int(sql("SELECT id FROM drop_hub_products WHERE external_product_id='pid-nota'")))
        confere('produto fora do hub não importa', s == 409, d)
        s, d = chamar(ADMIN, 'cg_drop_importar', hub_product_id=hub_unico); pid_unico = d.get('produto_id')
        confere('produto de uma variação importa sem variações', ext()[pid_unico]['variacoes'] == [] and sql(f"SELECT variacao_id IS NULL FROM drop_store_links WHERE produto_id='{pid_unico}'") == '1')

        print('== 5. publicar com margem')
        s, d = chamar(ADMIN, 'cg_drop_publicar', produto_id=pid, preco_usd=9.99)
        confere('abaixo da margem mínima é recusado', s == 409 and d.get('codigo') == 'margem_baixa' and '13,20' in d.get('erro', ''), d)
        confere('...e continua fora da venda', catalogo()[pid]['ativo'] is False)
        s, d = chamar(ADMIN, 'cg_drop_publicar', produto_id=pid, preco_usd=15.9)
        confere('publica com preço do admin', d.get('ok') is True and d.get('publicado') is True and catalogo()[pid]['preco_dolar'] == 15.9, d)
        s, d = chamar(ADMIN, 'cg_drop_publicar', produto_id=pid_unico, preco_usd=40); confere('publica o segundo', d.get('ok') is True, d)
        s, d = chamar(ADMIN, 'cg_drop_publicar', produto_id='produto-qualquer'); confere('produto que não veio do hub não passa', s == 404, d)
        s, d = chamar(ADMIN, 'cg_drop_hub_listar'); confere('vitrine do hub marca como publicado', any(i['importado_como'] == pid and i['publicado'] for i in d['itens']), d)

        print('== 6. comprar: endereço obrigatório')
        s, d = chamar(BRUNO, 'cg_mart_ext_ver', produto_id=pid); confere('tela de compra sabe que precisa de endereço', d['produto'].get('precisa_endereco') is True, d)
        s, d = chamar(BRUNO, 'mart_comprar', produto_id=pid, quantidade=1, idempotency_key=chave())
        confere('compra rápida do Mart não vende dropshipping sem endereço', d.get('ok') is False and d.get('motivo') == 'precisa_endereco', d)
        s, d = chamar(BRUNO, 'cg_pedido_criar', produto_id=pid, variacao_id='v2', quantidade=1, chave=chave())
        confere('pedido sem endereço é recusado', d.get('codigo') == 'entrega_obrigatoria', d)
        s, d = chamar(BRUNO, 'cg_pedido_criar', produto_id=pid, variacao_id='v2', quantidade=1, chave=chave(), entrega=dict(ENTREGA, cpf='111.111.111-11'))
        confere('CPF inválido é recusado', d.get('codigo') == 'cpf_invalido', d)
        s, d = chamar(BRUNO, 'cg_pedido_criar', produto_id=pid, variacao_id='v2', quantidade=1, chave=chave(), entrega=dict(ENTREGA, uf='XX'))
        confere('UF inválida é recusada', d.get('codigo') == 'uf_invalida', d)
        s, d = chamar(BRUNO, 'cg_pedido_criar', produto_id=pid, variacao_id='v2', quantidade=1, chave=chave(), entrega=ENTREGA)
        p1 = d.get('pedido', {}).get('pedido_id')
        confere('pedido com endereço: ok, preço base + variação', d.get('ok') is True and d['pedido']['valor_usd'] == 18.1, d)
        confere('endereço gravado normalizado', sql(f"SELECT CONCAT(cpf,'|',cep,'|',telefone,'|',uf) FROM cg_pedido_entrega WHERE pedido_id='{p1}'") == '52998224725|01310100|11987654321|SP')
        confere('nada na fila antes do pagamento', fila(p1) is None)
        confere('quem compra vê o destino, não o endereço inteiro', d['pedido']['envio'] == {'estado': None, 'rastreio': None, 'transportadora': None, 'destino': 'São Paulo/SP', 'precisa_endereco': False}, d['pedido'].get('envio'))
        s, d = chamar(ANA, 'cg_pedido_entrega_salvar', pedido_id=p1, entrega=ENTREGA); confere('outra pessoa não mexe no endereço', s == 404, d)
        s, d = chamar(BRUNO, 'cg_pedido_criar', produto_id=pid, variacao_id='v1', quantidade=10, chave=chave(), entrega=ENTREGA)
        confere('quantidade dentro do estoque do fornecedor passa', d.get('ok') is True, d); p_cancel = d['pedido']['pedido_id']
        s, d = chamar(BRUNO, 'cg_pedido_cancelar', pedido_id=p_cancel)
        confere('cancelar pedido não pago apaga o endereço', d.get('ok') is True and sql(f"SELECT COUNT(*) FROM cg_pedido_entrega WHERE pedido_id='{p_cancel}'") == '0', d)

        print('== 7. pago → fila → aprovação → CJ')
        n_pedidos_cj = len(cj_chamadas('/shopping/order/createOrderV2'))
        s, d = chamar(ADMIN, 'cg_pedido_confirmar_pagamento', pedido_id=p1, pagamento_ref='pix-teste-1')
        confere('pagamento confirmado', d.get('ok') is True, d)
        confere('entra na fila esperando aprovação (envio automático desligado)', fila(p1)[0] == 'aguardando_aprovacao', fila(p1))
        rc, out = cron('fila'); confere('o cron não envia sem aprovação', rc == 0 and len(cj_chamadas('/shopping/order/createOrderV2')) == n_pedidos_cj, out)
        fid = int(sql(f"SELECT id FROM drop_fulfillment_orders WHERE pedido_id='{p1}'"))
        s, d = chamar(ANA, 'cg_drop_fila_aprovar', id=fid); confere('cliente não aprova envio', s == 403, d)
        s, d = chamar(ADMIN, 'cg_drop_fila_aprovar', id=fid)
        confere('aprovar manda à CJ na hora', d.get('ok') is True and d['ordem']['estado'] == 'enviado_ao_fornecedor' and d['ordem']['external_order_id'].startswith('CJ'), d)
        ped = cj_chamadas('/shopping/order/createOrderV2')[-1]['corpo']
        confere('orderNumber derivado do pedido', ped['orderNumber'] == 'polaris-' + p1, ped.get('orderNumber'))
        confere('sandbox ligado e sem pagar com saldo da CJ', ped['isSandbox'] == 1 and ped['payType'] == 3, ped)
        confere('vid da variação comprada e quantidade', ped['products'] == [{'vid': 'v-bom-2', 'quantity': 1, 'storeLineItemId': p1}], ped['products'])
        confere('endereço, CPF e frete mais barato', (ped['shippingZip'], ped['taxId'], ped['shippingProvince'], ped['logisticName'], ped['fromCountryCode']) == ('01310100', '52998224725', 'SP', 'CJPacket BR', 'BR'), ped)
        confere('frete do pedido calculado para o CEP', cj_chamadas('/logistic/freightCalculate')[-1]['corpo'].get('zip') == '01310100')
        s, d = chamar(ADMIN, 'cg_drop_fila_aprovar', id=fid); confere('aprovar de novo não manda outra vez', s == 409, d)
        s, d = chamar(BRUNO, 'cg_pedido_entrega_salvar', pedido_id=p1, entrega=ENTREGA); confere('endereço não muda depois de ir ao fornecedor', s == 409 and d.get('codigo') == 'ja_enviado', d)
        confere('custo real anotado', sql(f"SELECT custo_real_centavos FROM drop_fulfillment_orders WHERE id={fid}") == '600')

        print('== 8. rastreio e entrega')
        oid = fila(p1)[1]
        cj_mudar(lambda e: e['pedidos'][oid].update(orderStatus='SHIPPED', trackNumber='BR123456789'))
        rc, out = cron('fila')
        confere('CJ enviou: fila em trânsito com rastreio', fila(p1)[:3] == ['em_transito', oid, 'BR123456789'], (fila(p1), out))
        s, d = chamar(BRUNO, 'cg_pedido_ver', pedido_id=p1)
        confere('pedido vira "enviado" e o comprador vê o rastreio', d['pedido']['estado'] == 'enviado' and d['pedido']['envio']['rastreio'] == 'BR123456789', d['pedido'])
        cj_mudar(lambda e: e['pedidos'][oid].update(orderStatus='DELIVERED'))
        cron('fila')
        confere('entregue', fila(p1)[0] == 'entregue')
        confere('endereço marcado para apagar em até 30 dias', sql(f"SELECT apagar_apos < DATE_ADD(UTC_TIMESTAMP(), INTERVAL 31 DAY) FROM cg_pedido_entrega WHERE pedido_id='{p1}'") == '1')

        print('== 9. resposta perdida: uma ordem só na CJ')
        s, d = chamar(BRUNO, 'cg_pedido_criar', produto_id=pid_unico, quantidade=2, chave=chave(), entrega=ENTREGA); p2 = d['pedido']['pedido_id']
        chamar(ADMIN, 'cg_pedido_confirmar_pagamento', pedido_id=p2, pagamento_ref='pix-teste-2')
        cj_mudar(lambda e: e.update(modo_pedido='perde_resposta'))
        fid2 = int(sql(f"SELECT id FROM drop_fulfillment_orders WHERE pedido_id='{p2}'"))
        s, d = chamar(ADMIN, 'cg_drop_fila_aprovar', id=fid2)
        confere('resposta perdida: fica pronto para tentar de novo', fila(p2)[0] == 'pronto' and fila(p2)[3] == '1', fila(p2))
        rc, out = cron('fila')
        confere('na próxima rodada recupera o pedido que já existia', fila(p2)[0] == 'enviado_ao_fornecedor' and fila(p2)[1].startswith('CJ'), (fila(p2), out))
        confere('a CJ tem UMA ordem com esse número', sum(1 for x in cj_estado()['pedidos'].values() if x['orderNumber'] == 'polaris-' + p2) == 1)

        print('== 10. reembolso')
        s, d = chamar(ADMIN, 'cg_pedido_reembolsar', pedido_id=p2, motivo='cliente desistiu')
        confere('reembolso de pedido que já foi à CJ avisa o admin', d.get('ok') is True and 'fornecedor' in (d.get('aviso_fornecedor') or ''), d)
        confere('fila: cancelar no fornecedor', fila(p2)[0] == 'cancelamento_pendente')
        s, d = chamar(BRUNO, 'cg_pedido_criar', produto_id=pid_unico, quantidade=1, chave=chave(), entrega=ENTREGA); p3 = d['pedido']['pedido_id']
        chamar(ADMIN, 'cg_pedido_confirmar_pagamento', pedido_id=p3, pagamento_ref='pix-teste-3')
        s, d = chamar(ADMIN, 'cg_pedido_reembolsar', pedido_id=p3, motivo='erro')
        confere('reembolso antes de enviar cancela a fila, sem aviso', fila(p3)[0] == 'cancelado' and d.get('aviso_fornecedor') is None, d)
        s, d = chamar(ADMIN, 'cg_drop_fila_aprovar', id=int(sql(f"SELECT id FROM drop_fulfillment_orders WHERE pedido_id='{p3}'")))
        confere('ordem cancelada não se aprova', s == 409, d)

        print('== 11. token vencido e custo que sobe')
        cj_mudar(lambda e: e.update(token='tok-2'))
        cj_mudar(lambda e: e['produtos']['pid-bom']['variants'][1].update(variantSellPrice='9.00'))
        sql("UPDATE drop_hub_products SET sincronizado_em = DATE_SUB(UTC_TIMESTAMP(), INTERVAL 2 DAY)")
        rc, out = cron('catalogo')
        confere('token inválido: renovou e seguiu', rc == 0 and cj_estado()['tokens_emitidos'] == 2, out)
        confere('custo novo gravado', sql("SELECT custo_centavos FROM drop_hub_variants WHERE external_sku_id='v-bom-2'") == '900')
        e = ext()[pid]
        confere('margem caiu: produto sai da venda sozinho', e['fornecedor']['ativo'] is False and 'margem' in (e['fornecedor'].get('motivo_pausa') or ''), e['fornecedor'])
        s, d = chamar(BRUNO, 'cg_pedido_criar', produto_id=pid, variacao_id='v2', quantidade=1, chave=chave(), entrega=ENTREGA)
        confere('ninguém compra com a margem negativa', d.get('codigo') == 'sem_fornecedor', d)
        s, d = chamar(ADMIN, 'cg_drop_publicar', produto_id=pid, preco_usd=15.9)
        confere('republicar no mesmo preço é recusado (mínimo novo)', s == 409 and d.get('codigo') == 'margem_baixa', d)
        confere('o outro produto segue à venda', ext()[pid_unico]['fornecedor']['ativo'] is True)

        print('== 12. endereço vencido é apagado (LGPD) e feed nacional')
        sql(f"UPDATE cg_pedido_entrega SET apagar_apos = DATE_SUB(UTC_TIMESTAMP(), INTERVAL 1 DAY) WHERE pedido_id='{p1}'")
        rc, out = cron('fila')
        confere('cron apaga o endereço vencido', sql(f"SELECT COUNT(*) FROM cg_pedido_entrega WHERE pedido_id='{p1}'") == '0', out)
        s, d = chamar(ADMIN, 'cg_drop_fornecedor_salvar', nome='Fab Nacional', url='http://feed.example/x.xml')
        confere('feed sem https é recusado', s == 400 or d.get('codigo') == 'url_invalida', d)
        s, d = chamar(ADMIN, 'cg_drop_fornecedor_salvar', nome='Fab Nacional', url='https://feed.example/x.xml', frete_padrao_usd=3, prazo_dias=5, tipo='xml_feed')
        confere('feed https cadastrado', d.get('ok') is True and any(f['nome'] == 'Fab Nacional' for f in d['fornecedores']), d)
        rc, out = cron('nao-existe'); confere('cron com modo errado não roda', rc == 2)

        print('== 13. busca sem nenhum produto no Brasil: a tela diz o motivo')
        cj_mudar(lambda e: e.update(produtos={}))
        sql("UPDATE drop_hub_products SET sincronizado_em = DATE_SUB(UTC_TIMESTAMP(), INTERVAL 2 DAY)")
        s, d = chamar(ADMIN, 'cg_drop_sincronizar')
        txt = ' '.join(d.get('resumo', []))
        confere('diz que a CJ não devolveu produto com estoque no Brasil (não "ok: 0 no hub")', 'não devolveu nenhum produto com estoque no Brasil' in txt, txt)
        s, d = chamar(ADMIN, 'cg_drop_status')
        confere('a mesma frase fica no topo da tela', any('não devolveu nenhum produto' in (f.get('ultimo_resultado') or '') for f in d.get('fornecedores', [])), d.get('fornecedores'))
        s, d = chamar(ANA, 'cg_drop_diagnostico'); confere('cliente não roda o diagnóstico', s == 403, d)
        s, d = chamar(ADMIN, 'cg_drop_diagnostico')
        resp = {l['pergunta']: l['resposta'] for l in d.get('linhas', [])}
        confere('diagnóstico lista os armazéns da CJ', 'BR Brazil Warehouse' in resp.get('Armazéns que a CJ lista', ''), resp)
        confere('diagnóstico conta os produtos com estoque no Brasil', resp.get('Com estoque no Brasil (countryCode=BR)') == '0', resp)
        confere('diagnóstico não mostra chave nem token', 'chave-cj-teste' not in json.dumps(d) and 'tok-' not in json.dumps(d), d)
    finally:
        if cat_original is None:
            if os.path.exists(PRODUTOS): os.remove(PRODUTOS)
        else: open(PRODUTOS, 'w').write(cat_original)
        if ext_original is None:
            if os.path.exists(EXT): os.remove(EXT)
        else: open(EXT, 'w').write(ext_original)
        try: limpar()
        except Exception: pass
    print(f'\nRESULTADO: {T.OK} ok, {T.FALHA} falhas')
    sys.exit(1 if T.FALHA else 0)

if __name__ == '__main__':
    main()
