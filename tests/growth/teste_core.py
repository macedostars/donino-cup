"""Base mínima dos testes do Growth (Community) no backend: chama o polaris.php REAL de um pacote montado pelo
ferramentas/montar-pacote.js e confere o banco de teste. Os testes de comércio vieram do Polaris-live-location
(growth-network/polaris/testes) e usam estes mesmos nomes, por isso o módulo se chama teste_core.

Configuração por ambiente (o runner tests/comercio_autonomo_test.sh preenche tudo):
  GROWTH_API      URL do api/polaris.php        GROWTH_SEC   pasta polaris-secrets do pacote
  GROWTH_DB_HOST/PORT/NAME/USER/PASS            banco de teste (padrão: o mesmo MariaDB 3307 da rede social)
"""
import json, os, subprocess, urllib.error, urllib.request

API = os.environ.get('GROWTH_API', 'http://127.0.0.1:8966/api/polaris.php')
SEC = os.environ.get('GROWTH_SEC', '')
DB = dict(host=os.environ.get('GROWTH_DB_HOST', '127.0.0.1'), port=os.environ.get('GROWTH_DB_PORT', '3307'),
          name=os.environ.get('GROWTH_DB_NAME', 'polaris_teste'), user=os.environ.get('GROWTH_DB_USER', 'polaris_teste'),
          senha=os.environ.get('GROWTH_DB_PASS', 'senha-de-teste'))
OK = FALHA = 0
REGISTRO = []
MASTER, ADMIN, ANA, BRUNO, CARLA, FILHO = 'tok-master', 'tok-admin', 'tok-ana', 'tok-bruno', 'tok-carla', 'tok-filho'

import shutil
CLIENTE = shutil.which('mariadb') or shutil.which('mysql') or 'mysql'   # o runner do GitHub tem só o cliente mysql

def sql(q):
    r = subprocess.run([CLIENTE, '--no-defaults', '-h', DB['host'], '-P', DB['port'], '-u', DB['user'], f"-p{DB['senha']}", DB['name'], '-N', '-e', q],
                       capture_output=True, text=True)
    if r.returncode != 0: raise RuntimeError(r.stderr)
    return r.stdout.strip()

def zerar_limites():
    for f in ('rate-limit.json', 'rate-limiter.json'):
        try: os.remove(os.path.join(SEC, f))
        except FileNotFoundError: pass

def chamar(token, acao, **corpo):
    zerar_limites()
    req = urllib.request.Request(API, data=json.dumps(dict(acao=acao, **corpo)).encode(),
        headers={'Content-Type': 'application/json', 'X-Polaris-Token': token, 'X-Forwarded-Proto': 'https'})
    try:
        with urllib.request.urlopen(req, timeout=60) as r: return r.status, json.loads(r.read() or b'{}')
    except urllib.error.HTTPError as e:
        corpo = e.read()
        try: return e.code, json.loads(corpo or b'{}')
        except Exception: return e.code, {'bruto': corpo[:200].decode('utf-8', 'replace')}

def confere(nome, cond, detalhe=''):
    global OK, FALHA
    if cond: OK += 1; print('  ok   ' + nome)
    else: FALHA += 1; print('  FALHA ' + nome + (' — ' + str(detalhe)[:300] if detalhe else ''))
    REGISTRO.append({'teste': nome, 'ok': bool(cond)})
