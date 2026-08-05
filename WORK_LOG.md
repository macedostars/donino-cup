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

## 2026-08-05 — Parte 1: Histórico de conversas navegável por tópico

**Decisões de arquitetura (divergências conscientes do pedido literal, por
não existir a base assumida no repositório):**
- **Sem banco de dados SQL.** O `polaris.php` de produção não usa nenhum
  banco relacional hoje — tudo é arquivo JSON puro ou criptografado (`.enc`,
  AES-256-CBC) fora da pasta pública, sem `PDO`/`mysqli` em lugar nenhum, e
  sem nenhuma credencial de banco em `config-referencia-completo.php`.
  Introduzir MySQL exigiria o usuário provisionar um banco na hospedagem
  (HostGator/cPanel) e configurar credenciais que não estão disponíveis
  aqui — uma mudança de infraestrutura que este ambiente não tem como
  validar nem fazer o usuário configurar no meio do fluxo. Optei por manter
  a "estrutura de banco de dados" pedida no mesmo modelo já usado por todo
  o resto do sistema: um arquivo `.enc` (AES-256-CBC, mesma criptografia da
  memória) por usuário, em `polaris-secrets/conversas/conversas-{slug}.enc`,
  guardando um array de conversas (cada uma com id, título, timestamps e
  mensagens). Full histórico de mensagens, sem o corte de 30 trocas que já
  existe no `MEMORY_FILE` (que continua intocado, alimentando o contexto da
  IA como antes).
- **Endpoints como `acao` POST, não rotas `GET` literais.** O `polaris.php`
  não tem roteador — é um único endpoint POST que despacha por
  `$body['acao']`, e rejeita qualquer método que não seja POST/OPTIONS com
  405 antes de qualquer lógica de negócio. Criar `GET /historico-conversas`
  e `GET /conversa/{id}` de verdade exigiria reestruturar o bootstrap do
  arquivo (o gate de método) de um jeito que afeta todos os ~80 endpoints
  existentes em produção — risco desproporcional pro pedido. Implementei o
  equivalente dentro da convenção existente: `acao: 'historico_conversas'`
  (aceita `busca` opcional) e `acao: 'ver_conversa'` (recebe `id`).
- **Frontend novo, não integração a um app existente.** Nenhum repositório
  de frontend foi encontrado (`list_repos`/`search_repositories` sob
  `macedostars` só retornam os dois backends). Criado
  `frontend/` — um app React (Vite) novo e mínimo, isolado, hospedando só o
  componente pedido (`ConversationSidebar`). Não é o app real de produção;
  precisa ser integrado onde o frontend real mora, ou adotado como base se
  não existir nenhum.

**O que foi feito:**
- `polaris.php`: novo storage `CONVERSAS_DIR`/`CONVERSAS_FILE` +
  `polaris_ler_conversas()`/`polaris_salvar_conversas()` (cap de 500
  conversas por pessoa). Novos endpoints `historico_conversas` (lista,
  título = ~40 primeiros caracteres da 1ª mensagem, mais recente primeiro,
  busca por palavra-chave no conteúdo salvo) e `ver_conversa` (conteúdo
  completo, escopado ao arquivo da própria pessoa — sem cruzamento entre
  usuários). O fluxo de chat existente agora também persiste cada troca na
  conversa ativa (por `conversa_id` opcional no corpo — se não vier, ou não
  existir mais, começa conversa nova) e devolve `conversa_id` na resposta.
- `frontend/`: componente `ConversationSidebar` (busca com debounce, lista
  clicável, botão "+ Nova conversa"), `api.js` (cliente do endpoint único
  POST/`acao`), app de demonstração (`App.jsx`) que abre a conversa
  selecionada.

**Testes rodados (não existe suíte de testes no projeto — confirmado por
busca; nenhum `composer.json`/`phpunit.xml`/arquivo `*test*` em nenhum dos
dois repositórios):**
- `php -l polaris.php` — sem erros de sintaxe.
- Teste funcional isolado (`php`, réplica das funções novas — o
  `polaris.php` real não roda sem `polaris-secrets/config.php`, que é
  segredo de produção e não existe neste ambiente): 14/14 passos OK —
  criação de conversa, truncamento de título, continuação por
  `conversa_id`, nova conversa sem `conversa_id`, ordenação por mais
  recente (incluindo desempate no mesmo segundo — bug encontrado e
  corrigido durante o teste), busca por palavra-chave no conteúdo (não só
  título), isolamento entre usuários, e confirmação de que o conteúdo não
  aparece em texto plano no arquivo `.enc`.
- Frontend: `npm test` (vitest + Testing Library) — 5/5 testes passando
  (ordem da lista, clique seleciona conversa, clique em nova conversa,
  busca dispara a API com o termo digitado, estado vazio). `npm run build`
  — build de produção sem erros.
- Verificação manual no navegador (Chromium via Playwright, contra um
  backend mock local simulando os dois novos endpoints): lista carregada
  na ordem certa, clique abre a conversa com as mensagens certas, busca por
  "cenoura" filtra corretamente, "+ Nova conversa" limpa a visualização.
  Sem erros de console além de um 404 de favicon (irrelevante).

## 2026-08-05 — Parte 2: Rastreamento de tarefa por pessoa (Master Admin)

**Decisão de arquitetura — "Master Admin" não existia no sistema.** O
`polaris.php` de produção só tem um nível de admin (`$currentUserIsAdmin`,
booleano único). Não existe hoje nenhum segundo nível "Master" — nem campo,
nem endpoint, nem constante. O único precedente de sigilo por identidade é
a checagem hardcoded de um slug específico pra linha de negócio "DNL
Luxury" (`$currentUserSlug === 'daniela'`), que só afeta o que entra no
prompt da IA, não controle de acesso de endpoint. Segui esse mesmo padrão:
`define('MASTER_ADMIN_SLUG', 'sergio')` (o único usuário com `admin: true`
no `config-referencia-completo.php` de referência) e
`$currentUserIsMaster = $currentUserIsAdmin && $currentUserSlug ===
MASTER_ADMIN_SLUG`. Isso é uma inferência, não uma regra "já implementada"
que eu tenha encontrado — registrando aqui pra ficar rastreável. Se o Master
de verdade for outra pessoa/slug, é só trocar essa constante.

Mesmas duas adaptações da Parte 1 se aplicam aqui: sem SQL (arquivo
`task-tracking.json`, mesmo padrão de `AUDITORIA_FILE`/`COST_FILE` — plano,
não criptografado por pessoa, porque o painel do Master precisa ver todo
mundo de uma vez), e endpoints como `acao` POST em vez de rotas REST
literais (`iniciar_tarefa`, `pausar_tarefa`, `concluir_tarefa`,
`tarefas_painel`).

**Modelo de pausa:** só existem os 3 botões pedidos (Iniciar/Pausar/
Concluir) — não há "retomar". Então uma tarefa pausada e depois concluída
direto NÃO conta o intervalo pausado como tempo trabalhado (o relógio para
em `pausada_em`). Documentando essa escolha porque não é a única
interpretação possível do pedido.

**Sigilo (mesma regra do resto do sistema, aplicada em 2 pontos):**
- `tarefas_painel`: quem não é Master (usuário comum OU admin comum)
  recebe exatamente `{"tarefas": []}` — a mesma resposta neutra que
  qualquer outro endpoint admin-only já usa pra quem não tem permissão,
  sem distinguir "sem acesso" de "recurso não existe".
- Notificações ao Master (reaproveitando o mural já existente,
  `NOTIFICACOES_FILE`/`ver_notificacoes`): marcadas com `somente_master:
  true` e filtradas em `ver_notificacoes` pra todo mundo que não for
  Master — o mural comum de avisos não muda pra ninguém além dele.

**"Meu desempenho":** `ver_ranking` agora também devolve
`resumo_tarefas` (tarefas concluídas, em aberto, tempo total), calculado a
partir do `task-tracking.json` da pessoa — aditivo, não muda o formato de
`registros` (lançamentos manuais) que já existia.

**O que foi feito:**
- `polaris.php`: `MASTER_ADMIN_SLUG`, `$currentUserIsMaster`,
  `TASK_TRACKING_FILE` + helpers, `polaris_notificar_master()`, endpoints
  `iniciar_tarefa`/`pausar_tarefa`/`concluir_tarefa`/`tarefas_painel`,
  filtro de sigilo em `ver_notificacoes`, e `resumo_tarefas` em
  `ver_ranking`.
- `frontend/`: `TaskTracker` (botões Iniciar/Pausar/Concluir),
  `pages/MasterTaskPanel` (tabela pra todas as pessoas — sigilo garantido
  pelo backend, não pelo frontend), `pages/MeuDesempenho` (registros +
  resumo de tarefas).

**Testes rodados:**
- `php -l polaris.php` — sem erros de sintaxe.
- Teste funcional isolado (réplica das funções novas, mesmo motivo da
  Parte 1 — sem `config.php` de produção neste ambiente): 17/17 passos OK,
  incluindo a **tentativa de acesso indevido pedida explicitamente**:
  simulei usuário comum e admin comum chamando `tarefas_painel` e
  confirmei que ambos recebem a mesma resposta vazia que o Master nunca
  recebe, e que nenhum dos dois vê as notificações `somente_master` em
  `ver_notificacoes` (o Master vê as 4 esperadas).
- Frontend: `npm test` — 12/12 testes passando (4 arquivos, incluindo os 3
  novos componentes). `npm run build` — sem erros.
- Verificação manual no navegador (Playwright, backend mock): fluxo
  Iniciar → Pausar → Concluir muda o status na tela corretamente; aba
  "Meu desempenho" mostra o resumo conectado (3 concluídas, 1 em aberto,
  2h30m); aba "Painel do Master" mostra a tabela com Luiz e Daniela e o
  tempo total de cada um.
