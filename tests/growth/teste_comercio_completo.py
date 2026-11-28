#!/usr/bin/env python3
"""Comércio autônomo funcionando de ponta a ponta (18/11/2026), contra o pacote REAL do site e o MariaDB de teste.

Cobre o que faltava para o comércio ser usável e seguro:
  1. Mart e Community dividem a MESMA prateleira: o que um reserva o outro não vende (vitrine, compra e corrida mista);
  2. o comprador paga o próprio pedido com o saldo do Polaris Bank, atrás da trava POLARIS_MART_DINHEIRO_REAL:
     uma vez só (clique repetido e cliques simultâneos), sem saldo é recusado sem tocar em nada, ninguém paga pelo outro;
  3. reembolso de pedido pago com saldo devolve à carteira, uma vez só, e funciona com a trava DESLIGADA;
  4. banco fora do ar com o módulo instalado: o Mart recusa vender em vez de vender no escuro.
"""
import concurrent.futures as cf, json, os, re, sys, time
sys.path.insert(0, os.path.dirname(__file__))
import teste_core as T
from teste_core import chamar, confere, sql, zerar_limites, MASTER, ADMIN, ANA, BRUNO, CARLA

CONFIG = os.path.join(T.SEC, 'config.php')
SALDOS = os.path.join(T.SEC, 'saldos-extra.json')
EXTRATO = os.path.join(T.SEC, 'extrato.jsonl')
P_MIX, P_PAGA, P_CORR = 'teste-cg-mix', 'teste-cg-paga', 'teste-cg-corr'

def limpar():
    ids = ','.join(f"'{p}'" for p in (P_MIX, P_PAGA, P_CORR))
    sql(f"DELETE FROM cg_pedidos WHERE produto_id IN ({ids}); DELETE FROM cg_estoque_trava WHERE produto_id IN ({ids}); DELETE FROM cg_limites")

def saldos(**v): open(SALDOS, 'w').write(json.dumps(v))
def saldo(slug): return round(float(json.load(open(SALDOS)).get(slug, 0)), 4)
def linhas_extrato(ref):
    if not os.path.exists(EXTRATO): return []
    return [l for l in (json.loads(x) for x in open(EXTRATO) if x.strip()) if l.get('external_reference') == ref and l.get('status') == 'APROVADO']
def produto(pid, estoque, preco=10):
    s, r = chamar(MASTER, 'mart_salvar_produto', produto_id=pid, nome='Teste ' + pid, preco_dolar=preco, estoque=estoque, tipo='interno', descricao='teste')
    assert r.get('ok'), r
def estoque_vitrine(pid, quem=BRUNO):
    s, r = chamar(quem, 'mart_catalogo')
    return next((i['estoque'] for i in r.get('itens', []) if i['id'] == pid), None)
def estoque_arquivo(pid): return json.load(open(os.path.join(T.SEC, 'produtos.json')))[pid]['estoque']
seq = [0]
def chave(): seq[0] += 1; return f'teste-chave-{seq[0]}-{int(time.time()*1000)}'
def pedir(quem, pid, qtd=1): return chamar(quem, 'cg_pedido_criar', produto_id=pid, quantidade=qtd, chave=chave())
def config_trocar(padrao, novo):
    t = open(CONFIG).read(); n = re.sub(padrao, novo, t, count=1); assert n != t, padrao; open(CONFIG, 'w').write(n)

def bruto(token, acao, **corpo):
    """Sem zerar limites (para rajadas paralelas)."""
    import urllib.request, urllib.error
    req = urllib.request.Request(T.API, data=json.dumps(dict(acao=acao, **corpo)).encode(),
        headers={'Content-Type': 'application/json', 'X-Polaris-Token': token, 'X-Forwarded-Proto': 'https'})
    try:
        with urllib.request.urlopen(req, timeout=60) as r: return r.status, json.loads(r.read() or b'{}')
    except urllib.error.HTTPError as e: return e.code, json.loads(e.read() or b'{}')

def main():
    config_original = open(CONFIG).read(); saldos_original = open(SALDOS).read() if os.path.exists(SALDOS) else None
    try:
        limpar()
        print('== 1. Mart e Community dividem a prateleira')
        produto(P_MIX, 5)
        saldos(ana=0, bruno=100, carla=100)
        s, r = pedir(ANA, P_MIX, 3); confere('Ana reserva 3 pela Community', r.get('ok') and r['pedido']['estado'] == 'aguardando_pagamento', r)
        confere('vitrine do Mart mostra só as 2 que sobraram', estoque_vitrine(P_MIX) == 2, estoque_vitrine(P_MIX))
        confere('o arquivo do Mart não é alterado pela reserva da Community', estoque_arquivo(P_MIX) == 5)
        s, r = chamar(BRUNO, 'mart_comprar', produto_id=P_MIX, quantidade=3, idempotency_key=chave())
        confere('Mart recusa vender 3 (só 2 livres)', r.get('ok') is False and 'Estoque' in (r.get('erro') or ''), r)
        confere('e o saldo do Bruno não foi tocado', saldo('bruno') == 100)
        s, r = chamar(BRUNO, 'mart_comprar', produto_id=P_MIX, quantidade=2, idempotency_key=chave())
        confere('Mart vende as 2 livres', r.get('ok') is True, r)
        s, r = pedir(CARLA, P_MIX, 1); confere('Community recusa a Carla: prateleira vazia (sem_estoque)', s == 409 and r.get('codigo') == 'sem_estoque', (s, r))
        pid_ana = sql(f"SELECT pedido_id FROM cg_pedidos WHERE produto_id='{P_MIX}' AND comprador_slug='ana'")
        chamar(ANA, 'cg_pedido_cancelar', pedido_id=pid_ana)
        confere('Ana cancela: as 3 voltam para a vitrine do Mart', estoque_vitrine(P_MIX) == 3, estoque_vitrine(P_MIX))

        print('== 2. corrida mista: 5 rodadas de 12 pela Community + 12 pelo Mart contra 6 unidades')
        rodadas = []
        for rod in range(5):
            pc = f'{P_CORR}-{rod}'; produto(pc, 6); sql(f"DELETE FROM cg_pedidos WHERE produto_id='{pc}'")
            saldos(ana=0, bruno=1000, carla=0)
            def via_cg(i, pc=pc): return ('cg',) + bruto(ANA if i % 2 else CARLA, 'cg_pedido_criar', produto_id=pc, quantidade=1, chave=f'corr-{i}-{time.time()}')
            def via_mart(i, pc=pc): return ('mart',) + bruto(BRUNO, 'mart_comprar', produto_id=pc, quantidade=1, idempotency_key=f'corr-m-{i}-{time.time()}')
            zerar_limites()
            with cf.ThreadPoolExecutor(24) as ex:
                res = list(ex.map(lambda f: f[0](f[1]), [x for i in range(12) for x in ((via_cg, i), (via_mart, i))]))
            cg_ok = sum(1 for o, s, r in res if o == 'cg' and r.get('ok')); mart_ok = sum(1 for o, s, r in res if o == 'mart' and r.get('ok'))
            reserv = int(sql(f"SELECT COUNT(*) FROM cg_pedidos WHERE produto_id='{pc}' AND estado='aguardando_pagamento'"))
            rodadas.append(dict(cg=cg_ok, mart=mart_ok, reserv=reserv, arq=estoque_arquivo(pc), bruno=saldo('bruno'), e500=sum(1 for o, s, r in res if s >= 500), vitrine=estoque_vitrine(pc)))
            sql(f"DELETE FROM cg_pedidos WHERE produto_id='{pc}'; DELETE FROM cg_estoque_trava WHERE produto_id='{pc}'")
        confere('em cada rodada, vendas somadas = 6 exatamente (Community + Mart)', all(r['cg'] + r['mart'] == 6 and r['reserv'] == r['cg'] for r in rodadas), rodadas)
        confere('nenhum erro 500 nas corridas', all(r['e500'] == 0 for r in rodadas), rodadas)
        confere('estoque do Mart = 6 − vendas do Mart, nunca negativo', all(r['arq'] == 6 - r['mart'] for r in rodadas), rodadas)
        confere('cobrança do Mart bate com as vendas (US$ 10 cada)', all(r['bruno'] == 1000 - 10 * r['mart'] for r in rodadas), rodadas)
        # Esgotado sai da vitrine sozinho (mart-vitrine.php): o produto não aparece mais para a pessoa
        confere('esgotado sai da vitrine depois de cada rodada', all(r['vitrine'] is None for r in rodadas), rodadas)

        print('== 3. pagar o pedido com o saldo do Polaris Bank')
        produto(P_PAGA, 20, preco=12.5)
        saldos(ana=100, bruno=100, carla=5)
        s, r = pedir(ANA, P_PAGA, 2); pid = r['pedido']['pedido_id']
        confere('pedido de 2 × 12,50 = US$ 25 aguardando, e a tela pode oferecer "pagar com saldo"', r['pedido']['valor_usd'] == 25 and r['pedido']['pode_pagar_saldo'] is True, r)
        s, r = chamar(BRUNO, 'cg_pedido_pagar_saldo', pedido_id=pid); confere('Bruno não paga o pedido da Ana (404)', s == 404, (s, r))
        confere('saldo do Bruno intacto', saldo('bruno') == 100)
        s, r = chamar(ANA, 'cg_pedido_pagar_saldo', pedido_id=pid)
        confere('Ana paga com saldo: pedido pago, pago_com=saldo', r.get('ok') and r['pedido']['estado'] == 'pago' and r['pedido']['pago_com'] == 'saldo', r)
        confere('saldo da Ana 100 → 75', saldo('ana') == 75, saldo('ana'))
        confere('extrato tem UMA saída de 25 com a referência do pedido', [l['valor'] for l in linhas_extrato(f'cg-pedido:{pid}') if l['tipo'] == 'SAIDA'] == [25], linhas_extrato(f'cg-pedido:{pid}'))
        confere('receita apurada do pedido (US$ 25 = 2500 centavos)', sql(f"SELECT CONCAT(estado,':',bruto_centavos) FROM cg_receita WHERE origem_tipo='mart_pedido' AND origem_id='{pid}'") == 'apurada:2500')
        s, r = chamar(ANA, 'cg_pedido_pagar_saldo', pedido_id=pid)
        confere('pagar de novo: repetido, nada sai da carteira', r.get('ok') and r.get('repetido') is True and saldo('ana') == 75, (r, saldo('ana')))
        s, r = pedir(CARLA, P_PAGA, 1); pid_c = r['pedido']['pedido_id']
        s, r = chamar(CARLA, 'cg_pedido_pagar_saldo', pedido_id=pid_c)
        confere('Carla sem saldo (US$ 5 para 12,50): saldo_insuficiente', s == 409 and r.get('codigo') == 'saldo_insuficiente', (s, r))
        confere('pedido da Carla continua aguardando e o saldo dela continua 5', sql(f"SELECT estado FROM cg_pedidos WHERE pedido_id='{pid_c}'") == 'aguardando_pagamento' and saldo('carla') == 5)
        debitos = []
        for rod in range(4):
            saldos(ana=75, bruno=100, carla=5)
            s, r = pedir(BRUNO, P_PAGA, 1); pid_b = r['pedido']['pedido_id']
            zerar_limites()
            with cf.ThreadPoolExecutor(12) as ex: rs = list(ex.map(lambda _: bruto(BRUNO, 'cg_pedido_pagar_saldo', pedido_id=pid_b), range(12)))
            debitos.append(dict(saldo=saldo('bruno'), saidas=len([l for l in linhas_extrato(f'cg-pedido:{pid_b}') if l['tipo'] == 'SAIDA']),
                                ok=all(s == 200 and r.get('ok') for s, r in rs), e500=sum(1 for s, r in rs if s >= 500)))
        confere('4 rodadas de 12 cliques simultâneos em "pagar": todos ok, nenhum 500', all(d['ok'] and d['e500'] == 0 for d in debitos), debitos)
        confere('...e em cada rodada só US$ 12,50 saiu da carteira, com uma única saída no extrato', all(d['saldo'] == 87.5 and d['saidas'] == 1 for d in debitos), debitos)

        print('== 4. reembolso devolve o saldo (e funciona com a trava desligada)')
        config_trocar(r"define\('POLARIS_MART_DINHEIRO_REAL', true\);", "define('POLARIS_MART_DINHEIRO_REAL', false);")
        s, r = chamar(CARLA, 'cg_pedido_pagar_saldo', pedido_id=pid_c)
        confere('trava desligada: pagar com saldo responde mart_desligado (503)', s == 503 and r.get('codigo') == 'mart_desligado', (s, r))
        s, r = chamar(CARLA, 'cg_pedido_ver', pedido_id=pid_c); confere('trava desligada: a tela não oferece pagar com saldo', r['pedido']['pode_pagar_saldo'] is False, r)
        s, r = chamar(ADMIN, 'cg_pedido_reembolsar', pedido_id=pid, motivo='teste de devolução')
        confere('admin reembolsa o pedido da Ana com a trava desligada', r.get('ok') and r['pedido']['estado'] == 'reembolsado' and r['devolvido_saldo_usd'] == 25, r)
        confere('saldo da Ana volta a 100', saldo('ana') == 100, saldo('ana'))
        s, r = chamar(ADMIN, 'cg_pedido_reembolsar', pedido_id=pid, motivo='de novo')
        confere('reembolsar de novo: recusado e o saldo não dobra', s == 409 and saldo('ana') == 100, (s, r, saldo('ana')))
        confere('extrato: uma devolução de 25', [l['valor'] for l in linhas_extrato(f'cg-pedido-estorno:{pid}')] == [25])
        confere('receita do pedido estornada', sql(f"SELECT estado FROM cg_receita WHERE origem_tipo='mart_pedido' AND origem_id='{pid}'") == 'estornada')
        config_trocar(r"define\('POLARIS_MART_DINHEIRO_REAL', false\);", "define('POLARIS_MART_DINHEIRO_REAL', true);")

        print('== 5. banco fora do ar com o módulo instalado')
        config_trocar(r"define\('DB_PASS', '[^']*'\);", "define('DB_PASS', 'senha-errada');")
        antes = estoque_arquivo(P_MIX); saldo_antes = saldo('bruno')
        s, r = chamar(BRUNO, 'mart_comprar', produto_id=P_MIX, quantidade=1, idempotency_key=chave())
        confere('Mart recusa vender sem conseguir conferir as reservas', r.get('ok') is False and 'conferir o estoque' in (r.get('erro') or ''), r)
        confere('nada sai do estoque nem do saldo', estoque_arquivo(P_MIX) == antes and saldo('bruno') == saldo_antes)
        s, r = chamar(BRUNO, 'mart_catalogo'); confere('a vitrine continua abrindo', r.get('ok') is True, r)
    finally:
        open(CONFIG, 'w').write(config_original)
        if saldos_original is None:
            if os.path.exists(SALDOS): os.remove(SALDOS)
        else: open(SALDOS, 'w').write(saldos_original)
        try: limpar()
        except Exception: pass
    print(f'\nRESULTADO: {T.OK} ok, {T.FALHA} falhas')
    sys.exit(1 if T.FALHA else 0)

if __name__ == '__main__':
    main()
