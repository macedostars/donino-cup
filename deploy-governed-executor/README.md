# deploy-governed-executor/ — subida SEM SSH (Gerenciador de Arquivos + phpMyAdmin)

Confirmado: esta conta HostGator não tem shell/SSH habilitado — bloqueio
do lado do servidor, não do terminal usado. Todo o fluxo abaixo usa só
cPanel (Gerenciador de Arquivos + phpMyAdmin) e o navegador. Nada roda
sozinho — cada passo é um clique ou uma colagem sua.

**Nada aqui é marcado como implantado até você colar de volta a saída
real dos 3 validadores (passo 6).**

## Índice de arquivos deste pacote

| Arquivo/pasta | Pra que serve |
|---|---|
| `governedexecutorFINALv2.7.zip` | O pacote inteiro. Raiz do zip já é `governed-executor/` — sobe e extrai direto, sem reorganizar nada. |
| `sql/01_...sql` até `sql/08_...sql` | As 8 migrations, uma por arquivo — pra usar com "Importar" no phpMyAdmin. |
| `sql-para-colar.txt` | Os mesmos 8, em texto corrido, cada um com marcador BEGIN/END — pra copiar e colar na aba "SQL" do phpMyAdmin, um de cada vez. |
| `env-local.php.example` | Modelo do arquivo que guarda as credenciais reais do banco (fallback pra host sem painel de env var). |
| `validacao-web/deletar-depois-ge-secret-scan.php` | Versão web do `secret_scan.php`, protegida por token. |
| `validacao-web/deletar-depois-ge-verify-kill-switch.php` | Versão web do `verify_kill_switch.php`, protegida por token. |
| `validacao-web/deletar-depois-ge-integration-test.php` | Versão web do `GatewayIntegrationTest.php`, protegida por token. |
| `config.php.example` | Referência anotada de cada `GE_DB_*` (já entregue antes, continua valendo). |

## Passo 1 — Upload e extração do pacote principal

1. cPanel → **Gerenciador de Arquivos**.
2. Vá pra pasta **raiz da conta** (onde você já vê `public_html/` e
   `polaris-secrets/` lado a lado — NÃO entre em `public_html/`).
3. **Upload** → selecione `governedexecutorFINALv2.7.zip` → espera terminar.
4. Clique com o botão direito no zip enviado → **Extract** (Extrair).
5. Confirme que agora existe, na raiz, uma pasta `governed-executor/`
   com as subpastas `php/`, `sql/`, `tests/`, `docs/` dentro — igual
   `polaris-secrets/`, fora de `public_html/`.
6. Pode apagar o `.zip` da raiz depois de confirmar a extração (opcional).

## Passo 2 — Criar o banco de dados (MySQL Databases)

1. cPanel → **MySQL® Databases**.
2. Crie um banco novo (ex.: `governed_executor` — o cPanel vai prefixar
   automaticamente com o nome da sua conta, tipo `usuario_governed_executor`
   — anote o nome completo que ele gerar).
3. Crie um usuário MySQL novo (ex.: `ge_app` → vira `usuario_ge_app`) com
   uma senha forte — anote a senha, você vai precisar dela no Passo 4.
4. Na seção "Add User to Database", associe esse usuário a esse banco
   com **todos os privilégios**.

## Passo 3 — Rodar as 8 migrations no phpMyAdmin

1. cPanel → **phpMyAdmin**.
2. No menu à esquerda, clique no banco que você criou no Passo 2
   (o nome completo com prefixo, ex. `usuario_governed_executor`).
3. Duas formas de aplicar, escolha uma (o resultado final é o mesmo):
   - **Colar**: aba **SQL** → abra `sql-para-colar.txt`, copie só o
     bloco entre `ARQUIVO: 01_kernel_identity.sql — BEGIN` e `— END`,
     cole na caixa, clique **Executar**. Confirme que não deu erro.
     Repita pro `02_...`, depois `03_...`, até o `08_...`, **nesta ordem**,
     um de cada vez.
   - **Importar**: aba **Importar** → **Escolher arquivo** →
     `sql/01_kernel_identity.sql` → **Executar**. Repita pro `02_...`
     até `08_...`, na mesma ordem.
4. Ao final, confira em **Estrutura** que apareceram as tabelas
   esperadas (agents, connectors, audit_logs_ge, kill_switch_global,
   policy_rules, approval_requests, entre outras).

## Passo 4 — Configurar as credenciais do banco (sem env var no painel)

A maioria dos planos cPanel/HostGator só tem painel de variável de
ambiente pra apps Node.js/Python, não pra PHP puro. Primeiro confira:

- cPanel → busque por "Environment" na busca do topo. **Se aparecer
  alguma opção pra PHP puro**, use ela pra criar as 5 variáveis abaixo
  e **pule pro Passo 5**.
- **Se não aparecer nada** (mais provável), use o fallback abaixo.

**Fallback — `env-local.php`:**

1. No Gerenciador de Arquivos, abra `governed-executor/php/`.
2. Copie `env-local.php.example` (que veio neste pacote, suba ele pra
   essa mesma pasta) e renomeie a cópia pra `env-local.php` (sem
   ".example").
3. Edite `env-local.php` pelo editor de código do próprio Gerenciador
   de Arquivos e preencha os 5 valores reais:
   - `GE_DB_HOST` → geralmente `localhost`
   - `GE_DB_PORT` → `3306`
   - `GE_DB_NAME` → o nome completo do banco do Passo 2
   - `GE_DB_USER` → o nome completo do usuário do Passo 2
   - `GE_DB_PASSWORD` → a senha que você definiu no Passo 2
4. Ainda no Gerenciador de Arquivos, abra `governed-executor/php/config.php`
   pelo editor de código. Logo depois da linha `declare(strict_types=1);`
   (linha 2), adicione uma linha nova:

   if (file_exists(__DIR__ . '/env-local.php')) require __DIR__ . '/env-local.php';

   Ou seja, o topo do arquivo fica assim (3 primeiras linhas):

   <?php
   declare(strict_types=1);
   if (file_exists(__DIR__ . '/env-local.php')) require __DIR__ . '/env-local.php';

   Salve. Essa linha só carrega o `env-local.php` SE ele existir — não
   muda nada mais no arquivo, não mexe em nenhum valor do array `return`.

## Passo 5 — Subir os 3 validadores web (temporários)

1. No Gerenciador de Arquivos, entre em `public_html/` (a pasta pública
   do site, mesmo nível de `cadastro.php`).
2. Faça upload dos 3 arquivos de `validacao-web/` deste pacote direto
   aqui, em `public_html/` (não dentro de `api/`, direto na raiz pública):
   - `deletar-depois-ge-secret-scan.php`
   - `deletar-depois-ge-verify-kill-switch.php`
   - `deletar-depois-ge-integration-test.php`

## Passo 6 — Abrir cada URL no navegador, nesta ordem, e colar a saída real

Troque `SEUDOMINIO` pelo domínio real onde o Polaris está publicado.

**1) Secret scan (não depende de banco, pode rodar logo após o Passo 1):**

https://SEUDOMINIO/deletar-depois-ge-secret-scan.php?token=1d3460884236fb9df7f22a30eedfa9b72cbac0ae100fbc34

**2) Verify kill switch (só depois dos Passos 3 e 4 prontos):**

https://SEUDOMINIO/deletar-depois-ge-verify-kill-switch.php?token=aea4afaf62593e5c97e51c63e32c38eb300f82bc3ecef7d5

**3) Integration test (só depois dos Passos 3 e 4 prontos):**

https://SEUDOMINIO/deletar-depois-ge-integration-test.php?token=4ee01851ad4236d9a499f8fb52206ea5520eeb66738a503e

Cole aqui a tela inteira de cada um dos 3 (texto puro, sem HTML) —
é a partir dessa saída real que fecho os itens 8/8, 13/13 e 3/3 como
confirmados em produção. Enquanto isso não acontecer, continuam como
"auditado localmente", não "implantado".

## Passo 7 — Deletar os 3 validadores (obrigatório)

Assim que os 3 resultados forem colados e confirmados, volte no
Gerenciador de Arquivos, entre em `public_html/` e **delete** os 3
arquivos `deletar-depois-ge-*.php`. Eles não têm utilidade depois da
validação e não podem ficar publicados — mesmo com token, é código que
executa lógica interna do Governed Executor exposta por URL.

## Segurança dos tokens

Os 3 tokens acima são aleatórios (192 bits cada, gerados uma vez, só
pra este pacote) — ninguém adivinha por tentativa. Mesmo assim, valem
as mesmas regras de qualquer segredo: não cole essas URLs em nenhum
lugar público, e delete os arquivos no Passo 7 mesmo que "pareça"
seguro deixar.
