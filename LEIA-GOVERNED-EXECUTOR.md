# Governed Executor — instalação

Kernel de governança para os 4 conectores de risco de negócio: **Bling
ERP, Mercado Pago, Z-API WhatsApp e WooCommerce**. Nenhum deles é
chamado direto pelo Polaris — todos passam por aqui, que aplica política,
escopo, aprovação, kill switch e auditoria imutável.

O sandbox próprio do Polaris continua cobrindo Gmail/Discord/Telegram
(risco menor). Este kernel é só pro que mexe com dinheiro e estoque.

## Estado em 13/09/2026

Validado contra um MariaDB real pela primeira vez. O que foi exercitado
ponta a ponta, não por leitura de código:

| o quê | resultado |
|---|---|
| as 8 migrations num banco limpo | todas passam, 9 tabelas criadas |
| criar agente + credencial de escopo | token de 64 chars emitido |
| ação **fora** do contrato do conector | `denied / action_not_in_connector_contract` |
| ação **dentro** do contrato, modo teste | `success`, sem chamada real à API |
| kill switch global ligado | `denied / kill_switch_active` |
| kill switch desligado | volta a executar |
| auditoria | registra o negado, o executado e o corte |

`tests/governed_executor_test.sh` repete isso tudo automaticamente
(pula com aviso se a máquina não tiver MySQL).

## Onde ele mora — e por que NÃO no site

O `polaris.php` procura o CLI em:

```
__DIR__/../../governed-executor/php/cli/execute_action.php      (deploy da raiz)
__DIR__/../../../governed-executor/php/cli/execute_action.php   (deploy da 3.0)
```

Ou seja: **`/home2/serg6465/governed-executor/`**, pasta irmã de
`polaris-secrets`, **fora do `public_html`**. Isso não é detalhe de
organização: o kernel tem banco, credenciais e um CLI que executa ações
de dinheiro. Dentro da raiz web, `execute_action.php` seria alcançável
por URL. Por isso ele não vai — e não pode ir — no pacote do site.

## Instalação no cPanel

**1. Banco.** No cPanel → *MySQL Databases*: crie o banco
`serg6465_governed` e um usuário só dele (nunca o mesmo do Polaris —
se um vazar, o outro continua fechado). Anote a senha.

**2. Migrations.** cPanel → *phpMyAdmin* → selecione o banco → aba
*Importar*, e rode os 8 arquivos de `governed-executor/sql/` **na ordem
numérica**:

```
01_kernel_identity.sql          05_seed_connectors.sql
02_policy_approval.sql          06_seed_connectors_stack_real.sql
03_audit_sessions.sql           07_runtime_account.sql
04_policies.sql                 08_seed_connector_baas_molde.sql
```

A ordem importa: os `seed` dependem das tabelas dos anteriores.

**3. Arquivos.** Suba a pasta `governed-executor/` inteira para
`/home2/serg6465/governed-executor/` — **ao lado** de `polaris-secrets`,
nunca dentro de `public_html`. Confirme abrindo
`starspolaris.com/governed-executor/` no navegador: tem que dar **404**.
Se abrir qualquer coisa, está no lugar errado — pare e mova.

**4. Credenciais do kernel.** Em `governed-executor/php/config.php` os
valores vêm de variável de ambiente com padrão inseguro
(`TROQUE_ESTA_SENHA`). Na HostGator o caminho simples é editar o
`config.php` direto e trocar `getenv(...) ?: '...'` pelos valores reais
do passo 1. **A senha do banco fica só nesse arquivo.**

**5. Credenciais dos conectores.** Cada `connectors/*.php` lê a env var
dele em runtime — nenhuma chave fica no kernel. Enquanto não configurar,
o conector responde erro claro em vez de tentar e falhar torto.

**6. Confira.** Abra o app → menu **Negócio → Conectores de risco**.
Antes da instalação ele diz que o kernel não está instalado. Depois,
lista os 4 conectores e o estado de cada um.

## Modo teste primeiro

As credenciais nascem em `mode = 'test'`, e nesse modo o conector
**simula** — devolve `"nenhuma chamada real feita"`. É o que permite
exercitar um conector de dinheiro sem mover dinheiro. Só passe pra
`'live'` depois que o fluxo inteiro estiver certo no teste.

## O kill switch

Corta tudo, na hora, em três níveis: global, por agente ou por conector.
Requer só o banco — funciona mesmo que o Polaris esteja fora do ar.

```php
require 'php/db.php'; require 'php/KillSwitch.php';
KillSwitch::activate('global', null, 'sergio', 'motivo');    // para tudo
KillSwitch::deactivate('global', null, 'sergio', 'motivo');  // volta
```

Toda ativação fica em `kill_switch_log` com quem, quando e por quê.

## Aprovar e ligar o kill switch pelo app

No Central Master há a aba **Governed Executor** (só Master Admin):

- **Fila de aprovação** — pedidos de ação de risco aguardando decisão, com
  conector, ação e os parâmetros exatos. **Aprovar e executar** roda o pedido
  como foi guardado (mesma sessão, mesmos parâmetros — nada que o navegador
  mande depois entra); **Rejeitar** só registra. Toda decisão exige motivo.
  Com o kill switch ligado para aquele pedido, aprovar é recusado (rejeitar
  continua possível).
- **Kill switch** — liga/desliga o global ou um conector, com motivo. Cada
  mudança vai para `kill_switch_log` e para a auditoria do Polaris.

Por trás, o `polaris.php` chama `governed-executor/php/cli/admin_ge.php` (JSON
no STDIN, como o `execute_action.php`). Aprovar executa com a credencial
`GOVERNED_EXECUTOR_TOKEN` do `config.php`; se ela estiver expirada, o pedido
fica aprovado mas a tela avisa que **não executou** — emita outra credencial
e repita a ação. Teste: `tests/ge_aprovacao_test.sh`.

## Um detalhe que custou tempo

O `db.php` conecta por **TCP em 127.0.0.1**, e o MySQL trata
`'usuario'@'localhost'` e `'usuario'@'127.0.0.1'` como **usuários
diferentes**. Um GRANT só em `localhost` dá `Access denied` na conexão
TCP, com o banco existindo e a senha certa. Se aparecer esse erro no
cPanel, é quase certo que é isso.
