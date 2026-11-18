#!/usr/bin/env python3
# Copiado de Polaris-live-location/growth-network/polaris/testes/teste_comercio.py (18/11/2026); só o destino do resultado mudou.
"""Comércio autônomo (Growth fase 6) — pedidos do Mart feitos pela Community. Bancada real (PHP + MariaDB).

Prova o que importa para dinheiro e estoque:
  - nenhum pedido é cobrado sozinho: nasce aguardando_pagamento e só vira pago com confirmação de ADMIN;
  - a reserva nunca passa do estoque, mesmo com pedidos simultâneos (12 pedidos paralelos contra estoque 5);
  - repetir a mesma chave devolve o mesmo pedido (inclusive em corrida: 6 cliques simultâneos → 1 pedido);
  - cancelar, enviar, concluir e reembolsar seguem a máquina de estados, e reembolso devolve o estoque;
  - só o dono (ou admin) vê o pedido; criança não compra; o catálogo do Mart NÃO muda.

Concorrência real exige um servidor PHP com vários processos. Use a variável GROWTH_API_PARALELA (ex.:
http://127.0.0.1:8966/api/polaris.php, servido com PHP_CLI_SERVER_WORKERS=8). Sem ela, a corrida é pulada e marcada.
"""
import concurrent.futures as cf, hashlib, json, os, sys, time, urllib.error, urllib.request
sys.path.insert(0, os.path.dirname(__file__))
import teste_core as T
from teste_core import chamar, confere, sql, zerar_limites, MASTER, ADMIN, ANA, BRUNO, CARLA, FILHO

PRODUTOS = os.path.join(T.SEC, 'produtos.json')
EXT = os.path.join(T.SEC, 'growth-mart-extensao.json')
API_PARALELA = os.environ.get('GROWTH_API_PARALELA')
P_EST, P_VAR, P_DROP, P_CONC = 'teste-cg-com-est', 'teste-cg-com-var', 'teste-cg-com-drop', 'teste-cg-com-conc'
PRODUTOS_TESTE = (P_EST, P_VAR, P_DROP, P_CONC)
REGISTRO_CORRIDA = {'executada': False}

def hash_arq(p):
    return hashlib.sha256(open(p, 'rb').read()).hexdigest() if os.path.exists(p) else None

def chamar_adm(quem, acao, **corpo):
    zerar_limites()
    return chamar(quem, acao, **corpo)

def chamar_direto(url, token, acao, **corpo):
    """Chamada sem limpar limites: usada nas rajadas (a própria suíte não pode zerar o contador no meio da rajada)."""
    req = urllib.request.Request(url, data=json.dumps(dict(acao=acao, **corpo)).encode(),
        headers={'Content-Type': 'application/json', 'X-Polaris-Token': token, 'X-Forwarded-Proto': 'https'})
    try:
        with urllib.request.urlopen(req, timeout=60) as r: return r.status, json.loads(r.read() or b'{}')
    except urllib.error.HTTPError as e:
        try: return e.code, json.loads(e.read() or b'{}')
        except Exception: return e.code, {}

def limpar():
    ids = ','.join(f"'{p}'" for p in PRODUTOS_TESTE)
    sql(f"DELETE FROM cg_pedidos WHERE produto_id IN ({ids}); DELETE FROM cg_estoque_trava WHERE produto_id IN ({ids}); DELETE FROM cg_limites")

def reservado(produto, variacao=None):
    cond = f"AND variacao_id = '{variacao}'" if variacao else "AND variacao_id IS NULL"
    return int(sql(f"SELECT COALESCE(SUM(quantidade),0) FROM cg_pedidos WHERE produto_id='{produto}' AND estado IN ('aguardando_pagamento','pago','enviado','concluido') {cond}"))

def eventos(tipo, sujeito):
    return int(sql(f"SELECT COUNT(*) FROM cg_eventos WHERE tipo='{tipo}' AND sujeito_id='{sujeito}'"))

def main():
    ext_antes = open(EXT, 'rb').read() if os.path.exists(EXT) else None
    try:
        limpar()
        chamar_adm(MASTER, 'mart_salvar_produto', produto_id=P_EST, nome='Kit Comércio', preco_dolar=12.5, estoque=5, tipo='interno', descricao='teste de comércio')
        chamar_adm(MASTER, 'mart_salvar_produto', produto_id=P_VAR, nome='Camiseta Teste', preco_dolar=10, estoque=50, tipo='interno', descricao='teste de variação')
        chamar_adm(MASTER, 'mart_salvar_produto', produto_id=P_DROP, nome='Item Dropshipping', preco_dolar=20, estoque=0, tipo='interno', descricao='teste de dropshipping')
        chamar_adm(MASTER, 'mart_salvar_produto', produto_id=P_CONC, nome='Lote Concorrência', preco_dolar=3, estoque=5, tipo='interno', descricao='teste de corrida')
        if os.path.exists(EXT): os.remove(EXT)
        chamar_adm(ADMIN, 'cg_mart_ext_salvar', produto_id=P_VAR, modelo_entrega='estoque', galeria=[],
                   variacoes=[{'id': 'p', 'nome': 'Pequena', 'estoque': 2, 'preco_adicional_usd': 0}, {'id': 'g', 'nome': 'Grande', 'estoque': 1, 'preco_adicional_usd': 4.5}], fornecedor=None)
        chamar_adm(ADMIN, 'cg_mart_ext_salvar', produto_id=P_DROP, modelo_entrega='dropshipping', galeria=[], variacoes=[],
                   fornecedor={'nome': 'Fab Sul', 'prazo_dias': 7, 'site': 'https://fab.example'})
        prod_antes = hash_arq(PRODUTOS)

        print('== 1. quem pode comprar')
        s, d = chamar(FILHO, 'cg_pedido_criar', produto_id=P_EST, chave='chave-filho-001', quantidade=1)
        confere('conta infantil não compra (403, crianca)', s == 403 and d.get('codigo') == 'crianca', d)
        s, d = chamar(FILHO, 'cg_pedidos_listar'); confere('conta infantil não lista pedidos', s == 403, d)
        s, d = chamar(ANA, 'cg_pedido_criar', produto_id=P_EST, chave='curta', quantidade=1)
        confere('chave curta (menos de 8) recusada', d.get('codigo') == 'chave_invalida', d)
        s, d = chamar(ANA, 'cg_pedido_criar', produto_id=P_EST, chave='chave-ana-q0', quantidade=0)
        confere('quantidade 0 recusada', d.get('codigo') == 'quantidade_invalida', d)
        s, d = chamar(ANA, 'cg_pedido_criar', produto_id=P_EST, chave='chave-ana-q11', quantidade=11)
        confere('quantidade acima de 10 recusada', d.get('codigo') == 'quantidade_invalida', d)
        s, d = chamar(ANA, 'cg_pedido_criar', produto_id='nao-existe', chave='chave-ana-ne-01', quantidade=1)
        confere('produto inexistente: 404', s == 404 and d.get('codigo') == 'nao_encontrado', d)

        print('== 2. criar pedido: nasce aguardando pagamento, sem cobrança')
        s, d = chamar(ANA, 'cg_pedido_criar', produto_id=P_EST, chave='chave-ana-001', quantidade=2)
        pa = d.get('pedido', {})
        confere('Ana cria pedido de 2 unidades: aguardando_pagamento, valor 25.00', s == 200 and pa.get('estado') == 'aguardando_pagamento' and pa.get('valor_usd') == 25.0, d)
        confere('pagamento NÃO confirmado (nenhuma cobrança automática)', pa.get('pagamento_confirmado') is False, pa)
        pid_ana = pa.get('pedido_id')
        confere('evento commerce.order.created gravado uma vez', eventos('commerce.order.created', pid_ana) == 1)
        s, d = chamar(ANA, 'cg_estoque_livre', produto_id=P_EST)
        confere('estoque livre cai de 5 para 3 (reserva)', d.get('livre', [{}])[0].get('livre') == 3, d)

        print('== 3. idempotência: a mesma chave não cria dois pedidos')
        s, d = chamar(ANA, 'cg_pedido_criar', produto_id=P_EST, chave='chave-ana-001', quantidade=2)
        confere('repetir a chave devolve o mesmo pedido (repetido=true)', d.get('repetido') is True and d['pedido']['pedido_id'] == pid_ana, d)
        confere('repetir não reserva de novo (reservado continua 2)', reservado(P_EST) == 2, reservado(P_EST))
        confere('repetir não gera novo evento', eventos('commerce.order.created', pid_ana) == 1)

        print('== 4. estoque: não passa do limite')
        s, d = chamar(BRUNO, 'cg_pedido_criar', produto_id=P_EST, chave='chave-bruno-01', quantidade=4)
        confere('Bruno quer 4 com 3 livres: sem_estoque (409) e diz quantas restam', s == 409 and d.get('codigo') == 'sem_estoque' and 'Só restam 3' in d.get('erro', ''), d)
        confere('pedido recusado não fica gravado', sql("SELECT COUNT(*) FROM cg_pedidos WHERE chave='chave-bruno-01'") == '0')
        s, d = chamar(BRUNO, 'cg_pedido_criar', produto_id=P_EST, chave='chave-bruno-02', quantidade=3)
        pid_bruno = d.get('pedido', {}).get('pedido_id')
        confere('Bruno leva as 3 restantes', s == 200 and pid_bruno, d)
        s, d = chamar(CARLA, 'cg_pedido_criar', produto_id=P_EST, chave='chave-carla-01', quantidade=1)
        confere('Carla com o estoque zerado: sem_estoque', s == 409 and d.get('codigo') == 'sem_estoque' and 'sem estoque' in d.get('erro', ''), d)

        print('== 5. cancelar só antes de pagar, e devolve o estoque')
        s, d = chamar(CARLA, 'cg_pedido_cancelar', pedido_id=pid_bruno)
        confere('Carla não cancela pedido do Bruno (404)', s == 404, d)
        s, d = chamar(BRUNO, 'cg_pedido_cancelar', pedido_id=pid_bruno, motivo='mudei de ideia')
        confere('Bruno cancela o próprio pedido: estado cancelado', s == 200 and d['pedido']['estado'] == 'cancelado', d)
        s, d = chamar(CARLA, 'cg_pedido_criar', produto_id=P_EST, chave='chave-carla-02', quantidade=3)
        confere('cancelado libera o estoque: Carla consegue 3', s == 200, d)
        pid_carla = d.get('pedido', {}).get('pedido_id')

        print('== 6. confirmação de pagamento: só admin, exige referência')
        s, d = chamar(ANA, 'cg_pedido_confirmar_pagamento', pedido_id=pid_ana, pagamento_ref='pix-123')
        confere('Ana não confirma o próprio pagamento (403)', s == 403 and d.get('codigo') == 'sem_permissao', d)
        s, d = chamar_adm(ADMIN, 'cg_pedido_confirmar_pagamento', pedido_id=pid_ana)
        confere('admin sem referência de pagamento: recusado', s >= 400 and not d.get('ok'), d)
        s, d = chamar_adm(ADMIN, 'cg_pedido_confirmar_pagamento', pedido_id=pid_ana, pagamento_ref='pix-123')
        confere('admin confirma com referência: pago, pagamento_confirmado=true', s == 200 and d['pedido']['estado'] == 'pago' and d['pedido']['pagamento_confirmado'] is True, d)
        confere('evento commerce.order.paid gravado uma vez', eventos('commerce.order.paid', pid_ana) == 1)
        s, d = chamar_adm(ADMIN, 'cg_pedido_confirmar_pagamento', pedido_id=pid_ana, pagamento_ref='pix-999')
        confere('confirmar de novo: estado_invalido (não paga duas vezes)', s == 409 and d.get('codigo') == 'estado_invalido', d)
        s, d = chamar(ANA, 'cg_pedido_cancelar', pedido_id=pid_ana)
        confere('pedido já pago não pode mais ser cancelado (409)', s == 409 and d.get('codigo') == 'estado_invalido', d)
        confere('pago continua reservando o estoque', reservado(P_EST) == 5, reservado(P_EST))

        print('== 7. envio e conclusão')
        s, d = chamar(ANA, 'cg_pedido_enviar', pedido_id=pid_ana)
        confere('comprador não marca envio (403)', s == 403, d)
        s, d = chamar_adm(ADMIN, 'cg_pedido_enviar', pedido_id=pid_ana)
        confere('admin marca envio: enviado', s == 200 and d['pedido']['estado'] == 'enviado', d)
        s, d = chamar(CARLA, 'cg_pedido_concluir', pedido_id=pid_ana)
        confere('Carla não conclui pedido da Ana (404)', s == 404, d)
        s, d = chamar(ANA, 'cg_pedido_concluir', pedido_id=pid_ana)
        confere('Ana confirma o recebimento: concluido', s == 200 and d['pedido']['estado'] == 'concluido', d)

        print('== 8. reembolso: só admin, só pago, devolve o estoque')
        s, d = chamar_adm(ADMIN, 'cg_pedido_reembolsar', pedido_id=pid_carla, motivo='teste')
        confere('reembolso de pedido NÃO pago recusado (409)', s == 409 and d.get('codigo') == 'estado_invalido', d)
        s, d = chamar(ANA, 'cg_pedido_reembolsar', pedido_id=pid_ana, motivo='quero de volta')
        confere('comprador não reembolsa (403)', s == 403, d)
        antes_reemb = reservado(P_EST)
        s, d = chamar_adm(ADMIN, 'cg_pedido_reembolsar', pedido_id=pid_ana, motivo='produto avariado')
        confere('admin reembolsa o pedido concluído: reembolsado', s == 200 and d['pedido']['estado'] == 'reembolsado', d)
        confere('reembolso devolve as 2 unidades à reserva', reservado(P_EST) == antes_reemb - 2, (antes_reemb, reservado(P_EST)))
        confere('evento commerce.order.refunded gravado uma vez', eventos('commerce.order.refunded', pid_ana) == 1)
        s, d = chamar_adm(ADMIN, 'cg_pedido_reembolsar', pedido_id=pid_ana, motivo='de novo')
        confere('reembolsar de novo não devolve estoque em dobro', s == 409 and reservado(P_EST) == antes_reemb - 2, d)

        print('== 9. quem vê o pedido')
        s, d = chamar(CARLA, 'cg_pedido_ver', pedido_id=pid_ana)
        confere('Carla não vê o pedido da Ana (404)', s == 404, d)
        s, d = chamar(ANA, 'cg_pedido_ver', pedido_id=pid_ana)
        confere('Ana vê o próprio pedido', s == 200 and d['pedido']['pedido_id'] == pid_ana, d)
        s, d = chamar(ANA, 'cg_pedidos_listar')
        ids_ana = {p['pedido_id'] for p in d.get('pedidos', [])}
        confere('lista da Ana só traz os dela (sem os da Carla)', pid_carla not in ids_ana and pid_ana in ids_ana, d)
        s, d = chamar(ADMIN, 'cg_pedidos_listar', todos=True)
        confere('admin vê todos os pedidos (inclui o da Carla)', pid_carla in {p['pedido_id'] for p in d.get('pedidos', [])}, d)

        print('== 10. dropshipping e variações')
        s, d = chamar(ANA, 'cg_pedido_criar', produto_id=P_DROP, chave='chave-drop-0001', quantidade=5)
        confere('dropshipping com fornecedor ativo: pedido criado sem checar estoque', s == 200 and d['pedido']['modelo_entrega'] == 'dropshipping', d)
        s, d = chamar(ANA, 'cg_pedido_criar', produto_id=P_VAR, chave='chave-var-00001', quantidade=1)
        confere('produto com variações: sem variação escolhida recusado', d.get('codigo') == 'variacao_obrigatoria', d)
        s, d = chamar(ANA, 'cg_pedido_criar', produto_id=P_VAR, chave='chave-var-00002', quantidade=2, variacao_id='g')
        confere('variação G tem 1: pedido de 2 recusado (sem_estoque)', s == 409 and d.get('codigo') == 'sem_estoque', d)
        s, d = chamar(ANA, 'cg_pedido_criar', produto_id=P_VAR, chave='chave-var-00003', quantidade=1, variacao_id='g')
        confere('variação G, 1 unidade: preço 10 + 4.5 = 14.50', s == 200 and d['pedido']['valor_usd'] == 14.5, d)
        s, d = chamar(BRUNO, 'cg_pedido_criar', produto_id=P_VAR, chave='chave-var-00004', quantidade=1, variacao_id='g')
        confere('variação G esgotada (0 livres): sem_estoque', s == 409, d)
        s, d = chamar(BRUNO, 'cg_pedido_criar', produto_id=P_VAR, chave='chave-var-00005', quantidade=2, variacao_id='p')
        confere('variação P (2 livres) continua disponível para Bruno', s == 200, d)
        s, d = chamar(ANA, 'cg_estoque_livre', produto_id=P_VAR)
        livres = {x['variacao_id']: x['livre'] for x in d.get('livre', [])}
        confere('disponibilidade por variação: G=0, P=0', livres == {'p': 0, 'g': 0}, d)
        chamar_adm(ADMIN, 'cg_mart_ext_salvar', produto_id=P_DROP, modelo_entrega='dropshipping', galeria=[], variacoes=[],
                   fornecedor={'nome': 'Fab Sul', 'prazo_dias': 7, 'ativo': False, 'site': 'https://fab.example'})
        s, d = chamar(CARLA, 'cg_pedido_criar', produto_id=P_DROP, chave='chave-drop-0002', quantidade=1)
        confere('fornecedor desativado: sem_fornecedor (409)', s == 409 and d.get('codigo') == 'sem_fornecedor', d)

        print('== 11. corrida: pedidos simultâneos não passam do estoque')
        if not API_PARALELA:
            REGISTRO_CORRIDA['executada'] = False
            print('  (pulado: defina GROWTH_API_PARALELA com um PHP de vários processos)')
        else:
            REGISTRO_CORRIDA['executada'] = True
            zerar_limites()
            with cf.ThreadPoolExecutor(max_workers=12) as ex:
                res = list(ex.map(lambda i: chamar_direto(API_PARALELA, CARLA, 'cg_pedido_criar', produto_id=P_CONC, chave=f'corrida-{i:04d}-x', quantidade=1), range(12)))
            ok = [r for s, r in res if s == 200 and r.get('ok')]
            recusados = [r for s, r in res if s == 409 and r.get('codigo') == 'sem_estoque']
            confere('12 pedidos simultâneos contra estoque 5: exatamente 5 aceitos', len(ok) == 5, [s for s, _ in res])
            confere('os outros 7 recebem sem_estoque (nenhum erro 500)', len(recusados) == 7 and not any(s >= 500 for s, _ in res), [s for s, _ in res])
            confere('reserva final = 5 (nunca mais que o estoque)', reservado(P_CONC) == 5, reservado(P_CONC))
            zerar_limites()
            with cf.ThreadPoolExecutor(max_workers=6) as ex:
                same = list(ex.map(lambda i: chamar_direto(API_PARALELA, BRUNO, 'cg_pedido_criar', produto_id=P_EST, chave='chave-mesma-corrida', quantidade=1), range(6)))
            ids = {r.get('pedido', {}).get('pedido_id') for s, r in same if s == 200}
            confere('6 cliques simultâneos com a mesma chave: 1 pedido só, sem erro 500', len(ids) == 1 and not any(s >= 500 for s, _ in same), [s for s, _ in same])
            confere('a mesma chave ficou gravada uma vez no banco', sql("SELECT COUNT(*) FROM cg_pedidos WHERE chave='chave-mesma-corrida'") == '1')

        print('== 12. o catálogo do Mart e os outros dados não mudam')
        confere('produtos.json do Mart idêntico antes e depois dos pedidos (byte a byte)', hash_arq(PRODUTOS) == prod_antes)
        s, d = chamar(CARLA, 'cg_pedido_ver', pedido_id=pid_carla)
        confere('Carla continua com o próprio pedido pendente (ninguém pagou por ela)', s == 200 and d['pedido']['estado'] == 'aguardando_pagamento' and d['pedido']['pagamento_confirmado'] is False, d)
        confere('nenhum evento de pagamento para pedido não confirmado', eventos('commerce.order.paid', pid_carla) == 0)
        confere('auditoria registrou criar, pagar e reembolsar', sql("SELECT COUNT(*) FROM cg_auditoria WHERE acao IN ('pedido_criar','pedido_pago','pedido_reembolsado')") != '0')
    finally:
        if ext_antes is None:
            if os.path.exists(EXT): os.remove(EXT)
        else:
            open(EXT, 'wb').write(ext_antes)
        limpar()
    print(f'\nRESULTADO: {T.OK} ok, {T.FALHA} falhas' + ('' if REGISTRO_CORRIDA['executada'] else '  (corrida NÃO executada: sem GROWTH_API_PARALELA)'))
    json.dump({'ok': T.OK, 'falhas': T.FALHA, 'corrida_executada': REGISTRO_CORRIDA['executada'], 'testes': T.REGISTRO}, open(os.path.join(os.environ.get('GROWTH_RESULTADOS', '/tmp'), 'resultado-comercio.json'), 'w'), ensure_ascii=False, indent=1)
    sys.exit(1 if T.FALHA else 0)

if __name__ == '__main__':
    main()
