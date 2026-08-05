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

## 2026-08-05 — Migração de Parte 1 e Parte 2 pra MySQL real (schema.sql)

No meio da Parte 3, o usuário forneceu `schema.sql` com as tabelas
`conversas`, `mensagens` e `task_tracking` de verdade (banco
`serg6465_Polaris`), confirmando que existe MySQL disponível na hospedagem
— informação que eu não tinha antes. Isso substitui a decisão de
arquitetura registrada nas Partes 1 e 2 (arquivo JSON/`.enc` em vez de
banco, por falta de evidência de que houvesse um banco disponível). Migrei
o storage de conversas e de rastreamento de tarefa pra usar exatamente o
`schema.sql` fornecido, via PDO com prepared statements.

**O que mudou:**
- `schema.sql` adicionado na raiz do repositório (conteúdo exato fornecido
  pelo usuário).
- `config-referencia-completo.php`: novas constantes `DB_HOST`, `DB_NAME`,
  `DB_USER`, `DB_PASS` documentadas como checklist.
- `polaris.php`: `polaris_db()` (conexão PDO única, lazy, com prepared
  statements em toda query — nenhuma interpolação de string em SQL, pra
  não abrir brecha de injeção). `historico_conversas`/`ver_conversa`
  reescritos como `SELECT` nas tabelas `conversas`/`mensagens` (com
  `WHERE usuario_slug = :slug` explícito em toda query — isolamento entre
  usuários agora depende disso, já que a tabela é compartilhada, diferente
  do arquivo por pessoa de antes). Persistência da conversa no fluxo de
  chat virou `INSERT`/`UPDATE` nessas tabelas. `iniciar_tarefa`/
  `pausar_tarefa`/`concluir_tarefa`/`tarefas_painel` reescritos pra
  `task_tracking`, com os valores de status alinhados ao `ENUM` do schema
  (`'iniciada'` em vez do `'em_andamento'` que eu tinha usado antes —
  `schema.sql` definiu esse nome). `tempo_total_segundos` agora é
  calculado com `TIMESTAMPDIFF` e gravado na coluna na hora de pausar/
  concluir, em vez de recalculado a cada leitura.
- `frontend/src/components/TaskTracker.*`: renomeado `em_andamento` →
  `iniciada` (estado local, CSS, teste) pra bater com o enum real.

**Nota de segurança que registro sem "consertar" por conta própria:** o
`schema.sql` fornecido guarda `mensagens.conteudo` em `MEDIUMTEXT`, texto
puro — diferente do arquivo `.enc` (AES-256) que eu tinha usado antes pra
essa mesma informação, e diferente do que o próprio Termo de Uso (Parte 3)
descreve ("Memória de longo prazo criptografada"). Não decidi criptografar
essa coluna por conta própria porque (a) o schema foi fornecido
explicitamente pelo usuário, (b) criptografar quebraria a busca por
palavra-chave via `LIKE` no conteúdo (pedida na Parte 1) a não ser que a
busca passasse a descriptografar linha por linha em memória, o que muda a
abordagem de busca combinada com o schema dado. Sinalizando isso
explicitamente para decisão do usuário, não decidindo por ele.

**Testes rodados (agora contra infraestrutura real, não mais só réplica
isolada):**
- Instalei MariaDB localmente nesta sessão (não faz parte do repositório,
  só ambiente de teste) e apliquei `schema.sql` literalmente num banco
  `serg6465_Polaris` de teste.
- Subi o `polaris.php` REAL (não uma réplica) com `php -S`, contra esse
  banco, usando um `config.php` de teste local (fora do repositório, nunca
  commitado) com 3 usuários de teste (`sergio`=Master, `daniela`=admin
  comum, `luiz`=usuário comum).
- 22/22 requisições HTTP reais passaram, incluindo: fluxo completo de
  tarefa (iniciar → pausar → concluir) pra dois usuários diferentes,
  **tentativa de acesso indevido ao painel do Master por usuário comum E
  por admin comum** (ambos recebem `{"tarefas":[]}`, idêntico), sigilo das
  notificações de rastreamento, `resumo_tarefas` conectado em
  `ver_ranking`, listagem/busca/leitura de `historico_conversas`/
  `ver_conversa` com **isolamento confirmado entre usuários** (Sérgio não
  consegue ver nem listar conversa do Luiz), e o fluxo de cadastro público
  (Parte 3) rejeitando sem `termo_aceito` e aceitando com.
- O bloco de persistência de conversa dentro do fluxo de chat não dá pra
  exercitar via HTTP porque o fluxo completo depende de uma chamada de
  rede real à API da Anthropic (indisponível neste ambiente) — testei esse
  bloco específico copiado literalmente do arquivo real, rodando contra o
  mesmo MySQL real: 10/10 passos OK, incluindo continuação de conversa via
  `conversa_id`, criação de conversa nova, e confirmação de que um
  `conversa_id` de outra pessoa é ignorado (não sequestra a conversa
  alheia).
- `php -l polaris.php` — sem erros de sintaxe.

## 2026-08-05 — Parte 3: Aceite de termo no cadastro

**Achado importante:** não existe, neste repositório, nenhum endpoint
público de submissão de cadastro (`pendente`) — só os fluxos
administrativos (`ver_precadastros`, `gerar_convite`,
`admin_criar_acesso_direto`, `aprovar_precadastro`, etc.) já existiam.
O formulário público que uma pessoa nova preencheria sozinha, e o endpoint
que cria o registro `pendente`, não estavam neste snapshot — a leitura/
aprovação assume que esse registro pode existir, mas nada aqui o cria.
Criei o endpoint que faltava (`acao: 'solicitar_cadastro'`, tratado antes
da checagem de token, igual a `login_por_email`) já com o aceite do Termo
embutido, em vez de só adicionar o campo a um formulário que eu teria que
inventar do zero de qualquer forma.

**O que foi feito:**
- `polaris.php`: `acao: 'solicitar_cadastro'` — valida nome/e-mail/senha,
  **rejeita no backend se `termo_aceito` não vier `true`** (não é só
  validação de frontend), impede e-mail duplicado, gera slug único (mesmo
  padrão de `admin_criar_acesso_direto`), cria o pré-cadastro com
  `status: 'pendente'` e grava `termo_aceito_em` (timestamp) e
  `termo_versao: '2026-08-04'` no registro.
- `frontend/public/termos/index.html`: página estática do Termo de Uso,
  Coleta de Dados e Aceite de Permissões (conteúdo fornecido pelo
  usuário), em `termos/index.html` — resolve como `/termos/` (URL limpa,
  sem `.html`) em qualquer hospedagem que sirva arquivo estático padrão
  (confirmado com um servidor estático genérico simulando o comportamento
  do Apache de produção: `/termos` redireciona 301 pra `/termos/`, que
  serve a página certa). Isso ainda depende de o frontend ser publicado
  em `starspolaris.com` de fato — não tenho acesso de deploy pra isso.
- `frontend/src/pages/Cadastro.jsx`: formulário com nome/e-mail/senha e o
  checkbox obrigatório, com o texto exato pedido, linkando pra `/termos`.
  Botão "Concluir cadastro" fica desabilitado até o checkbox ser marcado
  (E até nome/e-mail/senha serem preenchidos).

**Testes rodados:**
- Ver testes de `solicitar_cadastro` na seção de migração acima (rodados
  junto, contra o servidor e banco reais): cadastro sem `termo_aceito`
  falha com a mensagem certa; com `termo_aceito: true` funciona e grava
  `termo_aceito_em`/`termo_versao` no registro (confirmado lendo o
  `pre-cadastros.json` gerado).
- Frontend: `npm test` — 18/18 testes passando (5 arquivos, incluindo
  6 testes novos de `Cadastro`: botão desabilitado sem checkbox, habilita
  ao marcar, link aponta pra `/termos`, texto exato do termo presente,
  envia `termo_aceito: true` só quando marcado, mostra erro do backend).
  `npm run build` — sem erros.
- Verificação manual no navegador (Playwright): página `/termos` carrega
  com o título certo (testada contra o build de produção servido por um
  servidor estático padrão, não o dev server do Vite — o dev server do
  Vite tem um comportamento de fallback de SPA que não reflete como o
  Apache real serve arquivo estático, então testar contra ele teria me
  dado falso negativo); formulário de cadastro com botão desabilitado até
  preencher os campos E marcar o checkbox; ao marcar, habilita; ao
  enviar, mostra a mensagem de sucesso.

## 2026-08-05 — Tarefa 1: criptografar mensagens.conteudo

Resolve a nota de segurança deixada em aberto na migração pra MySQL: o
`schema.sql` fornecido guardava `mensagens.conteudo` em texto puro
(`MEDIUMTEXT`). Agora usa exatamente a mesma função/chave AES-256 já usada
na memória (`POLARIS_ENCRYPTION_KEY`, `polaris_encrypt`/`polaris_decrypt`)
— nenhuma chave nova, nenhum segredo novo.

**O que mudou em `polaris.php`:**
- Fluxo de chat: `$storableUserContent` e `$replyText` passam por
  `polaris_encrypt()` antes do `INSERT INTO mensagens`.
- `ver_conversa`: cada `conteudo` lido passa por `polaris_decrypt()` antes
  de voltar na resposta. Se a descriptografia falhar (chave errada ou
  linha corrompida), registra em `polaris_log_error()` e devolve
  `'[mensagem corrompida]'` no lugar daquela mensagem específica, em vez
  de derrubar a conversa inteira — mesmo espírito de tolerância a falha
  que `polaris_read_memory_arquivo()` já tinha pra `MEMORY_FILE`.
- `historico_conversas`: como `conteudo` agora é cifrado, a busca por
  palavra-chave não pode mais usar `LIKE` no SQL. Nova estratégia: uma
  query só traz `(conversa_id, conteudo)` de todas as mensagens do
  `usuario_slug` (via `JOIN` com `conversas`, mesmo isolamento por usuário
  de antes), agrupa em PHP por conversa, decifra cada mensagem em runtime
  e compara o termo buscado no texto decifrado (`mb_stripos`) — mais o
  título, que continua em texto puro e ainda é comparado direto. Isso
  evita N+1 (uma query de mensagens por conversa) mantendo tudo em
  memória, viável na escala pessoal deste sistema.
- `titulo` da conversa **não** foi cifrado — o pedido foi especificamente
  sobre `mensagens.conteudo`, e cifrar o título quebraria a ordenação/
  exibição da lista sem ganho real de sigilo (o título já é só um resumo
  curto da primeira mensagem, pensado pra aparecer na lista).

**Script de migração (`migrate-criptografar-mensagens.php`, raiz do
repo):** roda uma vez, lê todas as linhas de `mensagens`, tenta decifrar
cada uma com a chave atual — se conseguir, considera que já está cifrada e
pula (idempotente, seguro rodar de novo sem cifrar em cima); se não
conseguir, cifra e grava. Reusa o mesmo `require_once` de
`polaris-secrets/config.php` que o `polaris.php` usa, então precisa ser
colocado na mesma pasta dele no servidor (`public_html/api/`) pra rodar.
Instruções de uso completas no cabeçalho do próprio arquivo. Pode ser
apagado do servidor depois de rodado.

**Confirmação: nenhuma chave/segredo novo commitado.** O script e o
`polaris.php` só referenciam `POLARIS_ENCRYPTION_KEY`/`DB_*` pelo NOME
(constantes vindas de `config.php`, fora do repositório) — nenhum valor
literal de chave, senha ou token aparece em nenhum arquivo commitado
(conferido com `git diff` + busca por padrão de segredo antes do commit).

**Testes rodados (contra o MySQL real + `polaris.php` real, mesmo
ambiente das partes anteriores):**
- Script de migração: semeei mensagens em texto puro direto no banco
  (simulando dados gravados antes desta mudança), rodei o script — as 2
  linhas foram cifradas; rodei de novo — 0 migradas na segunda vez (as 2
  já cifradas foram puladas), confirmando idempotência.
- Bloco de persistência do chat (mesmo motivo de sempre pra testar assim —
  depende de chamada real à API da Anthropic, indisponível aqui): 12/12
  passos OK, incluindo confirmação de que o texto original NÃO aparece em
  texto puro na linha gravada, e que decifrar recupera o texto exato.
- HTTP real contra o servidor: `historico_conversas` sem busca lista as 2
  conversas; busca por "orcamento" (que só existe dentro de uma mensagem
  cifrada, não no título) encontra a conversa certa e só ela; busca por
  "cenoura" idem. `ver_conversa` devolve o conteúdo completo já decifrado,
  idêntico ao texto original. Conferido também direto no banco
  (`SELECT conteudo`) que o valor gravado é ciphertext, não o texto
  digitado.
- Regressão: repeti chamadas de Parte 2 (`iniciar_tarefa`/
  `concluir_tarefa`/`tarefas_painel` pro Master e pro admin comum) e Parte
  3 (`solicitar_cadastro` sem termo) — nada quebrou.
- Frontend: `npm test` — 18/18 continuam passando (contrato da API não
  mudou pro frontend, a descriptografia é transparente pra ele).
- `php -l polaris.php` — sem erros de sintaxe.
