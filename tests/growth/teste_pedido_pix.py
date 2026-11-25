#!/usr/bin/env python3
"""Pix do pedido do Mart (Growth fase 6c) — bancada real (pacote + PHP + MariaDB) com Mercado Pago e CJ de mentira.

Prova o que importa para dinheiro:
  - a cobrança é em REAIS pela cotação, e o valor fica congelado; repetir o clique devolve a mesma cobrança;
  - o pedido só vira "pago" com o pagamento CONSULTADO aprovado e no valor exato (webhook assinado, a tela
    perguntando ou a conciliação do cron); webhook repetido não paga duas vezes nem duplica a receita;
  - valor diferente ou pagamento de pedido já cancelado vai para revisão (o admin devolve), sem mexer no pedido;
  - dropshipping pago por Pix entra na fila de envio; o app principal manda o produto de fornecedor para a tela
    de pedido e mostra o estoque do fornecedor;
  - com a trava POLARIS_MART_PIX_ATIVO desligada, não há Pix.
Variáveis (o runner tests/dropshipping_test.sh preenche): GROWTH_*, CJ_FALSA_DIR, MP_FALSO_DIR, GROWTH_BASE, CONCILIAR.
"""
import hashlib, hmac, json, os, re, subprocess, sys, time, urllib.error, urllib.request
sys.path.insert(0, os.path.dirname(__file__))
import teste_core as T
from teste_core import chamar, confere, sql, MASTER, ADMIN, ANA, BRUNO
import teste_dropshipping as D

MP = os.environ['MP_FALSO_DIR']
BASE = os.environ['GROWTH_BASE']
CONFIG = os.path.join(T.SEC, 'config.php')
SEGREDO = 'segredo-do-webhook-de-teste'
P_EST = 'teste-pix-estoque'
seq = [0]
def chave(): seq[0] += 1; return f'pix-chave-{seq[0]}-{int(time.time()*1000)}'

def mp_estado(): return json.load(open(os.path.join(MP, 'estado.json')))
def mp_mudar(f):
    e = mp_estado(); f(e); json.dump(e, open(os.path.join(MP, 'estado.json'), 'w'))
def criados(): return len([1 for x in (json.loads(l) for l in open(os.path.join(MP, 'pedidos.jsonl'))) if x['m'] == 'POST' and x['p'] == '/v1/payments']) if os.path.exists(os.path.join(MP, 'pedidos.jsonl')) else 0
def ultimo_corpo(): return json.loads([x for x in (json.loads(l) for l in open(os.path.join(MP, 'pedidos.jsonl'))) if x['m'] == 'POST' and x['p'] == '/v1/payments'][-1]['corpo'])

def webhook(pid, assinar=True):
    ts = str(int(time.time()))
    cab = {'Content-Type': 'application/json', 'x-request-id': 'req-1', 'X-Forwarded-Proto': 'https'}
    if assinar:
        v1 = hmac.new(SEGREDO.encode(), f'id:{pid};request-id:req-1;ts:{ts};'.encode(), hashlib.sha256).hexdigest()
        cab['x-signature'] = f'ts={ts},v1={v1}'
    req = urllib.request.Request(f'{BASE}/api/conectores.php?type=payment&data.id={pid}', data=json.dumps({'type': 'payment', 'data': {'id': pid}}).encode(), headers=cab)
    try:
        with urllib.request.urlopen(req, timeout=30) as r: return r.status
    except urllib.error.HTTPError as e: return e.code

def aprovar(pid, valor=None):
    def f(e):
        e['pagamentos'][str(pid)]['status'] = 'approved'
        if valor is not None: e['pagamentos'][str(pid)]['transaction_amount'] = valor
    mp_mudar(f)

def pedido(quem, pid): return chamar(quem, 'cg_pedido_ver', pedido_id=pid)[1].get('pedido', {})
def pix_linha(pedido_id, campo='estado'): return sql(f"SELECT {campo} FROM cg_pedido_pix WHERE pedido_id='{pedido_id}' ORDER BY id DESC LIMIT 1")
def config_trocar(a, b):
    t = open(CONFIG).read(); assert a in t, a; open(CONFIG, 'w').write(t.replace(a, b, 1))

def limpar():
    D.limpar()
    sql(f"DELETE FROM cg_pedido_pix; DELETE FROM cg_pedidos WHERE produto_id='{P_EST}'; DELETE FROM cg_estoque_trava WHERE produto_id='{P_EST}'; "
        f"DELETE FROM cg_receita WHERE origem_tipo='mart_pedido' AND origem_id NOT IN (SELECT pedido_id FROM cg_pedidos)")

def main():
    cat_original = open(D.PRODUTOS).read() if os.path.exists(D.PRODUTOS) else None
    ext_original = open(D.EXT).read() if os.path.exists(D.EXT) else None
    cfg_original = open(CONFIG).read()
    try:
        limpar()
        D.cj_mudar(lambda e: e.update(produtos={'pid-garrafa': D.produto('Pet Bottle', [D.variante('v-gar', '4.00', 80)], listados=2000)}, comentarios={}))
        chamar(ADMIN, 'cg_drop_sincronizar')
        hub = chamar(ADMIN, 'cg_drop_hub_listar')[1]['itens'][0]
        pdrop = chamar(ADMIN, 'cg_drop_importar', hub_product_id=hub['id'])[1]['produto_id']
        chamar(ADMIN, 'cg_drop_publicar', produto_id=pdrop, preco_usd=15.9)
        chamar(MASTER, 'mart_salvar_produto', produto_id=P_EST, nome='Caneca Polaris', preco_dolar=12.5, estoque=20, tipo='interno', descricao='teste do Pix')

        print('== 1. preço em reais e o app principal')
        s, d = chamar(BRUNO, 'mart_catalogo')
        it = {i['id']: i for i in d.get('itens', [])}
        confere('vitrine do app em reais pela cotação (12,50 × 5 = 62,50)', it.get(P_EST, {}).get('preco_brl') == 62.5, it.get(P_EST))
        dr = it.get(pdrop, {})
        confere('produto de fornecedor marcado e com link para a tela de pedido', dr.get('entrega_fornecedor') is True and dr.get('link_pedido') == 'community/index.html#/comprar/' + pdrop, dr)
        confere('estoque mostrado é o do fornecedor (não zero)', dr.get('estoque') == 80, (dr.get('estoque'), json.load(open(D.EXT)).get(pdrop, {}).get('fornecedor')))
        confere('produto comum não muda', it[P_EST].get('entrega_fornecedor') is False and it[P_EST].get('link_pedido') == '' and it[P_EST]['estoque'] == 20, it[P_EST])
        idx = open(os.path.join(os.path.dirname(T.SEC), 'pacote', 'index.html')).read()
        confere('o app leva o produto de fornecedor para a tela de pedido', re.search(r'(\w+)\.entrega_fornecedor && \1\.link_pedido\) \{ window\.location\.href = \1\.link_pedido', idx) is not None)
        s, d = chamar(BRUNO, 'cg_mart_ext_ver', produto_id=pdrop)
        confere('tela de compra recebe a cotação e sabe que o Pix está ligado', d['produto'].get('cotacao') == 5.0 and d['produto'].get('pix_ligado') is True, d.get('produto'))

        print('== 2. cobrança Pix em reais, uma só')
        s, d = chamar(BRUNO, 'cg_pedido_criar', produto_id=P_EST, quantidade=2, chave=chave()); p1 = d['pedido']['pedido_id']
        confere('pedido mostra o valor em reais (2 × 12,50 × 5 = 125)', d['pedido']['valor_brl'] == 125.0 and d['pedido']['valor_usd'] == 25.0, d['pedido'])
        confere('pedido oferece Pix', d['pedido']['pode_pagar_pix'] is True)
        s, d = chamar(ANA, 'cg_pedido_pix', pedido_id=p1); confere('outra pessoa não gera Pix do pedido', s == 404, d)
        antes = criados()
        s, d = chamar(BRUNO, 'cg_pedido_pix', pedido_id=p1); px = d.get('pix', {})
        confere('gera a cobrança em reais', d.get('ok') is True and px.get('valor_brl') == 125.0 and px.get('estado') == 'pendente', d)
        confere('devolve o Pix copia e cola e o QR', (px.get('copia_e_cola') or '').startswith('00020126PIXFALSO') and px.get('qr_base64'), px)
        corpo = ultimo_corpo()
        confere('Mercado Pago recebe R$ 125, pix e a referência do pedido', corpo['transaction_amount'] == 125.0 and corpo['payment_method_id'] == 'pix' and corpo['external_reference'].startswith('cgped:' + p1 + ':'), corpo)
        confere('aviso do Mercado Pago volta para o conectores', 'conectores.php' in corpo.get('notification_url', ''), corpo.get('notification_url'))
        s, d = chamar(BRUNO, 'cg_pedido_pix', pedido_id=p1)
        confere('clicar de novo devolve a MESMA cobrança', d.get('repetido') is True and criados() == antes + 1, (d.get('repetido'), criados(), antes))
        pay1 = pix_linha(p1, 'payment_id')

        print('== 3. webhook e tela')
        confere('webhook sem assinatura é recusado', webhook(pay1, assinar=False) == 401)
        confere('webhook com o Pix pendente: 200 e nada muda', webhook(pay1) == 200 and pedido(BRUNO, p1)['estado'] == 'aguardando_pagamento')
        s, d = chamar(BRUNO, 'cg_pedido_pix_status', pedido_id=p1); confere('tela pergunta: ainda pendente', d.get('pix', {}).get('estado') == 'pendente' and d.get('estado_pedido') == 'aguardando_pagamento', d)
        aprovar(pay1)
        s, d = chamar(BRUNO, 'cg_pedido_pix_status', pedido_id=p1)
        confere('a tela confirma sem esperar o webhook', d.get('estado_pedido') == 'pago' and d['pix']['estado'] == 'pago' and d['pix']['copia_e_cola'] is None, d)
        pe = pedido(BRUNO, p1)
        confere('pedido pago com Pix', pe['estado'] == 'pago' and pe['pago_com'] == 'pix' and pe['valor_brl'] == 125.0, pe)
        confere('referência do pagamento no pedido', sql(f"SELECT pagamento_ref FROM cg_pedidos WHERE pedido_id='{p1}'") == 'pix:' + pay1)
        confere('receita apurada uma vez', sql(f"SELECT COUNT(*) FROM cg_receita WHERE origem_tipo='mart_pedido' AND origem_id='{p1}'") == '1')
        confere('webhook depois de pago: 200, sem pagar de novo', webhook(pay1) == 200 and webhook(pay1) == 200
                and sql(f"SELECT COUNT(*) FROM cg_receita WHERE origem_tipo='mart_pedido' AND origem_id='{p1}'") == '1'
                and sql(f"SELECT COUNT(*) FROM cg_eventos WHERE tipo='commerce.order.paid' AND sujeito_id='{p1}'") == '1')
        s, d = chamar(BRUNO, 'cg_pedido_pix', pedido_id=p1); confere('pedido pago não gera outro Pix', s == 409, d)

        print('== 4. dropshipping pago por Pix entra na fila')
        s, d = chamar(BRUNO, 'cg_pedido_criar', produto_id=pdrop, quantidade=1, chave=chave(), entrega=D.ENTREGA); p2 = d['pedido']['pedido_id']
        confere('pedido de fornecedor em reais (15,90 × 5 = 79,50)', d['pedido']['valor_brl'] == 79.5, d['pedido'])
        s, d = chamar(BRUNO, 'cg_pedido_pix', pedido_id=p2); pay2 = pix_linha(p2, 'payment_id'); aprovar(pay2)
        confere('webhook assinado paga o pedido', webhook(pay2) == 200 and pedido(BRUNO, p2)['estado'] == 'pago')
        confere('e o envio entra na fila esperando aprovação', (D.fila(p2) or [''])[0] == 'aguardando_aprovacao', D.fila(p2))

        print('== 5. revisão: valor diferente e pagamento depois de cancelar')
        s, d = chamar(BRUNO, 'cg_pedido_criar', produto_id=P_EST, quantidade=1, chave=chave()); p3 = d['pedido']['pedido_id']
        chamar(BRUNO, 'cg_pedido_pix', pedido_id=p3); pay3 = pix_linha(p3, 'payment_id'); aprovar(pay3, valor=1.0)
        webhook(pay3)
        confere('valor diferente: pedido NÃO é pago', pedido(BRUNO, p3)['estado'] == 'aguardando_pagamento')
        confere('...e o Pix vai para revisão', pix_linha(p3) == 'revisao' and 'diferente' in pix_linha(p3, 'motivo'))
        s, d = chamar(BRUNO, 'cg_pedido_criar', produto_id=P_EST, quantidade=1, chave=chave()); p4 = d['pedido']['pedido_id']
        chamar(BRUNO, 'cg_pedido_pix', pedido_id=p4); pay4 = pix_linha(p4, 'payment_id')
        s, d = chamar(BRUNO, 'cg_pedido_cancelar', pedido_id=p4)
        confere('cancelar o pedido cancela o Pix em aberto', pix_linha(p4) == 'cancelado', pix_linha(p4))
        aprovar(pay4); webhook(pay4)
        confere('pago depois de cancelado: pedido continua cancelado', pedido(BRUNO, p4)['estado'] == 'cancelado')
        confere('...e vai para revisão', pix_linha(p4) == 'revisao' and 'cancelado' in pix_linha(p4, 'motivo'))
        s, d = chamar(BRUNO, 'cg_pedido_pix_revisao'); confere('cliente não vê a revisão', s == 403, d)
        s, d = chamar(ADMIN, 'cg_pedido_pix_revisao')
        confere('admin vê os 2 Pix para devolver', sorted(x['pedido_id'] for x in d.get('itens', [])) == sorted([p3, p4]), d)
        rid = [x['id'] for x in d['itens'] if x['pedido_id'] == p4][0]
        s, d = chamar(ADMIN, 'cg_pedido_pix_revisao', resolver_id=rid); confere('admin marca como devolvido', len(d.get('itens', [])) == 1, d)
        s, d = chamar(ADMIN, 'cg_pedido_pix_revisao', resolver_id=rid); confere('marcar de novo é recusado', s == 409, d)

        print('== 6. Pix recusado e conciliação do cron')
        s, d = chamar(BRUNO, 'cg_pedido_criar', produto_id=P_EST, quantidade=1, chave=chave()); p5 = d['pedido']['pedido_id']
        chamar(BRUNO, 'cg_pedido_pix', pedido_id=p5); pay5 = pix_linha(p5, 'payment_id')
        mp_mudar(lambda e: e['pagamentos'][pay5].update(status='rejected'))
        chamar(BRUNO, 'cg_pedido_pix_status', pedido_id=p5)
        confere('Pix recusado deixa de valer', pix_linha(p5) == 'expirado')
        s, d = chamar(BRUNO, 'cg_pedido_pix', pedido_id=p5); pay5b = pix_linha(p5, 'payment_id')
        confere('e o comprador gera outro', d.get('repetido') is False and pay5b != pay5, (pay5, pay5b))
        aprovar(pay5b)   # aprovado sem webhook: quem acha é a conciliação
        r = subprocess.run(['php', os.environ['CONCILIAR']], capture_output=True, text=True, timeout=60)
        confere('conciliação em ensaio não paga', pedido(BRUNO, p5)['estado'] == 'aguardando_pagamento' and 'ensaio' in r.stdout, r.stdout[-400:] + r.stderr[-300:])
        r = subprocess.run(['php', os.environ['CONCILIAR'], '--aplicar'], capture_output=True, text=True, timeout=60)
        confere('conciliação com --aplicar paga o pedido que perdeu o webhook', pedido(BRUNO, p5)['estado'] == 'pago', r.stdout[-600:] + r.stderr[-300:])
        confere('...e reconhece os já pagos sem pagar de novo', sql(f"SELECT COUNT(*) FROM cg_receita WHERE origem_tipo='mart_pedido' AND origem_id='{p1}'") == '1'
                and 'PEDIDO' in r.stdout and 'duplicado' in r.stdout, r.stdout[-600:])

        print('== 7. trava desligada')
        config_trocar("define('POLARIS_MART_PIX_ATIVO', true);", "define('POLARIS_MART_PIX_ATIVO', false);")
        s, d = chamar(BRUNO, 'cg_pedido_criar', produto_id=P_EST, quantidade=1, chave=chave()); p6 = d['pedido']['pedido_id']
        confere('sem a trava, o pedido não oferece Pix', d['pedido']['pode_pagar_pix'] is False, d['pedido'])
        s, d = chamar(BRUNO, 'cg_pedido_pix', pedido_id=p6); confere('e gerar Pix é recusado', s == 503 and d.get('codigo') == 'pix_desligado', d)
        s, d = chamar(BRUNO, 'cg_mart_ext_ver', produto_id=P_EST); confere('a tela de compra sabe que o Pix está desligado', d['produto'].get('pix_ligado') is False)
    finally:
        open(CONFIG, 'w').write(cfg_original)
        for arq, orig in ((D.PRODUTOS, cat_original), (D.EXT, ext_original)):
            if orig is None:
                if os.path.exists(arq): os.remove(arq)
            else: open(arq, 'w').write(orig)
        try: limpar()
        except Exception: pass
    print(f'\nRESULTADO: {T.OK} ok, {T.FALHA} falhas')
    sys.exit(1 if T.FALHA else 0)

if __name__ == '__main__':
    main()
