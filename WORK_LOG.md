# Log de trabalho — Polaris-backend-v2

Registro de ações relevantes de segurança e processo aplicadas durante o
desenvolvimento deste repositório. Não substitui o histórico do `git log`
(commits, diffs e datas continuam completos e verificáveis normalmente) —
este arquivo existe para dar contexto rápido sobre decisões de segurança.

## 2026-08-04 — Ponto de partida herdado do Polaris-backend v1.0

- Conteúdo do repositório `macedostars/Polaris-backend` (v1.0, snapshot de
  03/08/2026) copiado como ponto de partida deste repositório. Cópia de
  arquivos apenas — nenhum histórico de commits do v1.0 foi trazido, nenhum
  `git merge` entre os dois repositórios. O v1.0 permanece intocado (acesso
  somente leitura).
- **Varredura de segredo realizada antes do primeiro commit**, conforme
  regra de proteção definida para este repositório:
  - `config-referencia-completo.php`: revisado, contém apenas placeholders
    (`SUA_CHAVE_REAL_AQUI`, `COLE_QUANDO_TIVER`) — nenhum segredo real.
    Copiado sem alteração.
  - `polaris.php`, `conectores.php`, `conector-worker.php`, `backup.php`:
    revisados, referenciam apenas constantes definidas externamente em
    `polaris-secrets/config.php` (fora deste repositório). Nenhum segredo
    hardcoded encontrado.
  - **`error_log`: um segredo foi encontrado e movido.** O arquivo continha,
    em 6 linhas de stack trace de erro PHP, um fragmento truncado de uma
    chave de API (prefixo de uma chave da Anthropic, decorrente de um erro
    de sintaxe histórico no `config.php` de produção que concatenou nome e
    valor da constante em um único argumento de `define()`). Em vez de
    commitar o arquivo e remover depois — o que deixaria o fragmento
    permanentemente no histórico do git — o arquivo foi **excluído do
    controle de versão via `.gitignore`** (`error_log`, `*.log`) e não foi
    trazido para este commit. O valor do segredo não é reproduzido aqui.
  - `.gitignore` criado também cobrindo `polaris-secrets/`, `config.php`,
    `*.env` — para impedir que credenciais reais entrem neste repositório
    no futuro.
- Autoria dos commits deste repositório usa `--author="Macedo Stars
  <macedostars@gmail.com>"` por commit, sem alteração de `git config` local
  ou global (regra explícita do projeto).
