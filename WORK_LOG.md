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

## 2026-08-05 — Tarefa 2: integração das Partes 1-3 na interface real de produção

**Onde a interface real estava.** As sessões anteriores (Explorer, buscas em
`macedostars/*`) não encontraram nenhum repositório com o frontend real —
só o scaffold isolado (Vite/React) criado nas Partes 1-3. O usuário
forneceu o arquivo real diretamente: `index-37.html` (upload), confirmado
como "é o que está implantado agora no servidor (starspolaris.com/index.html)"
— um SPA React de arquivo único (React 18 UMD + Babel standalone via CDN,
sem build), 4315 linhas, "POLARIS — Central de Operações".

**Arquivo gerado**: `index-integrado.html`, na raiz do repositório — cópia
integral do arquivo original (checksum idêntico confirmado antes de
qualquer edição) mais as adições abaixo. **Nada foi sobrescrito** — todas
as mudanças são aditivas; o `diff` contra o original mostra 429 linhas
adicionadas e só 9 linhas *modificadas no lugar* (nunca puramente
removidas): 2 assinaturas de função (novos parâmetros), 2 filtros
(`itens`/dependências de `useCallback`), 2 arrays (`ITENS_NOVOS`,
corpo do fetch de chat), 2 condicionais (`!modoEmail` → `!modoEmail &&
!modoCadastro`, ternário de título), e a linha que invoca `<PainelStatus>`
(novas props). Voz, wake word, câmera, multiusuário, biometria,
conectores, financeiro, blog, etc. — tudo intocado, confirmado por
transpilação Babel bem-sucedida do arquivo inteiro e por teste real no
navegador (abaixo).

**`POLARIS_API_URL` preservado** exatamente como estava:
`https://starspolaris.com/api/polaris.php` — nenhuma mudança nessa
constante nem no padrão de fetch (`POST`, `X-Polaris-Token`, `acao` no
corpo) usado em todo o arquivo.

### O que foi adicionado

**Backend (`polaris.php`, endpoint `usuarios`)**: a resposta passa a
incluir `"master": true` — mas **só** na resposta de quem é de fato o
Master Admin; pra qualquer outro (admin comum ou usuário comum), a chave
nem existe no JSON. Isso é o que permite ao frontend decidir, com sigilo
preservado, se mostra ou não o item "Painel de tarefas" no menu (ver
abaixo) — sem essa mudança, o único jeito de gatear no frontend seria
reaproveitar `souAdmin` (que todo admin comum também tem), quebrando o
sigilo estabelecido na Parte 2.

**Parte 1 — `ConversasView`** (novo componente, mesmo padrão de
`MeusContatosView`/`LeadsView`): item "Conversas" no grupo "Conversar" do
menu, aberto a qualquer pessoa. Lista as conversas (`historico_conversas`,
com busca por palavra-chave), clique abre o conteúdo completo
(`ver_conversa`) com um botão "Continuar essa conversa". "+ Nova
conversa" no topo. **Integração com o chat principal**: o componente
`Polaris()` (tela de chat) ganhou um estado `conversaIdAtual` — toda
mensagem enviada agora manda `conversa_id` no corpo (quando existe) e
guarda o `conversa_id` devolvido pela resposta, então a conversa
continuada de fato acumula na mesma linha do banco, não cria uma nova a
cada mensagem. "Continuar essa conversa" carrega as mensagens salvas na
tela principal E fecha o painel — testado end-to-end (mensagem nova depois
de continuar uma conversa antiga não trava nem duplica).

**Parte 2 — `MinhaTarefaView`** (item "Minha tarefa" no grupo "Conversar",
aberto a qualquer pessoa): botões Iniciar/Pausar/Concluir, mesmo
comportamento do scaffold original. **`TarefasAdminView`** (item "Painel
de tarefas" no grupo "Sistema"): tabela com `TableFin`/`CardFin` — os
próprios componentes de UI já usados no dashboard financeiro do arquivo
real, pra ficar visualmente idêntico ao resto do app. **Sigilo aplicado
em dois níveis** (defesa em profundidade): o item de menu só aparece
(`apenasMaster: true` no filtro de `itensBase`) quando `souMasterAdmin` é
`true` — admin comum nem VÊ o item; e mesmo que alguém force a
`vista === "tarefasadmin"` by-passando o menu, o backend continua
devolvendo `{tarefas: []}` pra quem não é Master. Notificação ao Master
quando alguém inicia/conclui tarefa **não precisou de nenhuma mudança
nova** — o mural de notificações (`NotificacoesView`) já existia e já
busca `ver_notificacoes` normalmente; o filtro `somente_master` já
implementado no backend (Parte 2) já garante que só a conta do Master vê
essas notificações específicas, então elas simplesmente aparecem lá
quando a conta logada é a do Sérgio.

**Parte 3 — cadastro + termo**: **não existia nenhum formulário de
auto-cadastro neste arquivo** — só login (token ou e-mail+senha) e telas
administrativas onde o admin cria acesso pra outra pessoa.
`CHANGELOG_DATA` (dado estático já presente no arquivo) menciona
"pré-cadastro público" como recurso já entregue, o que sugere a
possibilidade de uma landing page pública separada que não está neste
arquivo. Optei por adicionar um novo modo "Criar conta" dentro de
`LoginGate` (mesmo padrão visual do modo "entrar com e-mail e senha" já
existente), com nome/e-mail/senha, o checkbox obrigatório com o texto
exato pedido, e link pra `/termos`. Botão "Concluir cadastro" só habilita
com todos os campos preenchidos E o checkbox marcado — chama
`acao: "solicitar_cadastro"` (mesmo endpoint da Parte 3 original). **Se o
cadastro público real vive numa página separada que eu não tenho, esse
formulário aqui é redundante/está no lugar errado — avise que eu movo.**
A página `/termos` em si (`frontend/public/termos/index.html`, já criada
na Parte 3) não muda — continua precisando ser publicada no mesmo domínio
pra o link funcionar; não tenho acesso de deploy pra fazer isso eu mesmo.

### O que NÃO teve equivalente na interface real (diferenças do scaffold)

- O scaffold (Vite/React, `frontend/`) tinha 4 páginas/componentes
  separados com CSS próprio; a versão integrada usa 3 novos componentes
  (`ConversasView`, `MinhaTarefaView`, `TarefasAdminView` — "Cadastro" virou
  parte do `LoginGate`) reescritos do zero seguindo 100% as convenções do
  arquivo real (estilo inline com os tokens `T.*`, `#B8935A` de destaque,
  `className="polaris-mono"`, sem Context/Router, prop drilling a partir
  de `Polaris()`) — não é o mesmo código, é a mesma funcionalidade
  reimplementada no idioma certo do arquivo de produção.
- O scaffold não tinha continuidade de `conversa_id` no envio de mensagem
  (não existia um "chat principal" de verdade pra integrar) — isso só
  existe agora, na integração real.
- O `souMasterAdmin`/campo `master` não existia em NENHUM dos dois lados
  antes desta tarefa — foi criado agora, junto com a integração.
- `frontend/` (o scaffold isolado) continua no repositório, intocado —
  ainda serve como sandbox de desenvolvimento/teste isolado, mas não é
  mais o que representa a funcionalidade "de verdade"; `index-integrado.html`
  é.

### Testes rodados

- **Sintaxe**: o bloco `<script type="text/babel">` inteiro (extraído do
  arquivo final) transpila sem erro via `@babel/core` +
  `@babel/preset-react` — confirma que não introduzi nenhum erro de JSX/JS
  em nenhum lugar do arquivo de 4700+ linhas, não só nas partes que mexi.
- **Backend**: `php -l polaris.php` sem erros; testei via HTTP real contra
  o `polaris.php` real + MariaDB real que `acao: "usuarios"` devolve
  `"master": true` **só** pro Sérgio (Master) — nem `Daniela` (admin
  comum) nem `Luiz` (usuário comum) recebem essa chave na resposta.
- **Frontend, Playwright (Chromium) contra o arquivo `index-integrado.html`
  de verdade, não uma réplica** — CDN externo (unpkg/Google Fonts) não é
  liberado pelo proxy desta sessão, então servi React/ReactDOM/Babel
  localmente (via pacotes npm, que são liberados) interceptando as
  mesmas URLs do CDN, sem mudar uma linha do arquivo. Rodado 2x, como
  Master e como admin comum, ambos consistentes:
  - Tela de login carrega sem erro de console/página.
  - **Cadastro**: botão desabilitado com formulário vazio, desabilitado
    sem marcar o termo, link do termo aponta pra `/termos`, habilita ao
    marcar o checkbox, envia `termo_aceito: true` e mostra a mensagem de
    sucesso.
  - **Sigilo (o teste mais importante desta tarefa)**: como admin comum
    (Daniela), o item "Painel de tarefas" **não está visível** no grupo
    Sistema do menu (`isVisible` real, não checagem de texto-fonte); como
    Master (Sérgio), está visível e a tabela carrega com os dados certos.
  - **Conversas**: lista carrega, clique abre o detalhe com as mensagens,
    "Continuar essa conversa" carrega as mensagens no chat principal, e
    uma mensagem nova enviada depois disso não trava a tela.
  - **Minha tarefa**: Iniciar → Pausar → Concluir muda o status
    corretamente na tela, pros dois papéis testados.

## 2026-08-05 — Tarefa 3: termo no `cadastro.php` real + remoção da duplicata

Confirmação do que eu já tinha sinalizado como possível na Tarefa 2: existe
mesmo um `cadastro.php` separado — a landing page pública real de
pré-cadastro (usuário forneceu o arquivo). O formulário que eu tinha
criado dentro do `index-integrado.html` (modo "Criar conta" no
`LoginGate`) era mesmo redundante. Correção nos dois lados.

**`cadastro.php` (arquivo real, editado — não criei um segundo
caminho):**
- Novo checkbox obrigatório no formulário HTML, com o texto EXATO da
  Parte 3 ("Li e aceito o Termo de Uso, Coleta de Dados e Aceite de
  Permissões do StarsPolaris. Entendo que meus dados serão processados
  conforme meu nível de acesso, com segurança criptografada e trilha de
  auditoria completa."), linkando pra `/termos`.
- JS: bloqueia o envio no cliente se o checkbox não estiver marcado
  (conveniência) e manda `termo_aceito` no corpo da requisição.
- PHP (POST): valida `termo_aceito` — se não vier `true`, devolve erro
  (`ok: false`) e **não grava nada** no `pre-cadastros.json`. Essa
  validação é a que garante de verdade; a do JS é só conveniência.
- Ao gravar o pré-cadastro: novos campos `termo_aceito_em` (timestamp,
  `time()`) e `termo_versao` (nova constante `TERMO_VERSAO`, `'2026-08-04'`
  — mesma versão da Parte 3).
- **Migração pra aprovação**: não precisei mexer em `aprovar_precadastro`
  (`polaris.php`) — ele já muta o registro por referência, trocando só a
  chave `status` (`'pendente'` → `'aprovado'`), sem reconstruir o array.
  Como não existe uma tabela de usuários separada em MySQL (só
  `POLARIS_USERS`, hardcoded em `config.php`, mais os pré-cadastros
  aprovados, lidos por `polaris_todos_usuarios()`), o próprio registro em
  `pre-cadastros.json` com `status: 'aprovado'` **é** o registro
  definitivo — `termo_aceito_em`/`termo_versao` sobrevivem automaticamente
  à aprovação, confirmado por teste real (abaixo), sem nenhuma mudança de
  código adicional.

**`index-integrado.html` (remoção da duplicata):** removido por completo
o modo "Criar conta" do `LoginGate` — estado (`modoCadastro`,
`nomeCadastro`, etc.), a função `submitCadastro`, o botão de alternância,
e o bloco de formulário inteiro. Restaurada a condição original
`{!modoEmail && (...)}` (estava temporariamente `!modoEmail &&
!modoCadastro`). `cadastro.php` volta a ser o único ponto de entrada de
pré-cadastro público — confirmado que não sobrou nenhuma referência a
`modoCadastro`/`Cadastro` no arquivo, e que ele ainda transpila (Babel)
sem erro depois da remoção.

**Testes rodados — fluxo real, não mock:**

Montei uma estrutura de diretórios espelhando o layout real de produção
(`polaris-secrets/` como irmã de `public_html/`, `public_html/api/
polaris.php` dois níveis acima, `public_html/cadastro.php` um nível
acima — os dois `require_once` resolvem pro MESMO `polaris-secrets/`,
igual em produção), servida com `php -S` real, MySQL real.

1. **POST sem `termo_aceito`** → `{"ok":false,"erro":"Você precisa
   aceitar o Termo de Uso..."}`, e `pre-cadastros.json` **não é criado**
   (nada gravado) — bloqueio confirmado.
2. **POST com `termo_aceito:true`** → `{"ok":true,"status":"pendente",...}`,
   e o registro gravado tem `"termo_aceito_em":1785929244,
   "termo_versao":"2026-08-04"` — gravação confirmada.
3. **Aprovação pelo admin** (`acao: "aprovar_precadastro"` via
   `polaris.php`, com o token do Sérgio) → `{"ok":true,...}`, e o registro
   após a aprovação (`"status":"aprovado"`) **continua** com
   `termo_aceito_em`/`termo_versao` intactos — migração pro registro
   definitivo confirmada, sem precisar tocar em `aprovar_precadastro`.
4. Regressão: e-mail duplicado continua com o mesmo comportamento de
   antes (`status` do pedido existente, sem duplicar).
5. `php -l cadastro.php` — sem erros de sintaxe.
6. Frontend: suíte Playwright completa (login, sigilo do painel do
   Master, Conversas, Minha tarefa) repetida depois da remoção do
   cadastro duplicado — tudo continua passando; confirmado também que o
   botão "Ainda não tenho acesso" não existe mais em `index-integrado.html`.

## 2026-08-05 — Nova base: polaris.php v2.5.0 (Governed Executor, Master Admin expirável, HMAC)

O usuário substituiu a base de trabalho por um `polaris.php` diferente do
usado até aqui — 4069 linhas, com subsistemas que o arquivo anterior não
tinha: Governed Executor (bridge por `proc_open` pra um kernel externo
que governa `bling_erp`/`mercado_pago`/`zapi_whatsapp`/`woocommerce`),
Master Admin com token expirável/renovável (`master_criar_admin`/
`master_renovar_admin`/`master_revogar_admin`, `admins-extra.json`), kill
switch, modo teste/produção, rate limit por pessoa (arquivo com `flock`,
não mais sessão), sandbox de processo isolado pra Gmail/Discord/Telegram
(`proc_open` com `open_basedir`/`disable_functions`/`ulimit`), e
criptografia AES-256 com HMAC de verdade (encrypt-then-MAC, com
compatibilidade de leitura pro formato legado sem HMAC).

**Commit `d786aca`** troca o conteúdo de `polaris.php` pela base v2.5.0
pura, sem nenhuma funcionalidade nova — só pra servir de baseline limpa
pro diff final. Todas as edições das Partes 1-3 vêm depois, num commit
separado, e o diff abaixo é literalmente `git diff d786aca -- polaris.php`.

**Decisão de reaproveitamento total (nada novo inventado):**
- **Master Admin**: usei a flag já existente `$currentUserIsMasterAdmin`
  em todo lugar novo — não criei `MASTER_ADMIN_SLUG` nem nenhum conceito
  paralelo (diferente da vez anterior, quando esse conceito não existia
  no arquivo que eu tinha e precisei inventar um). O painel de tarefas
  (`tarefas_painel`) segue exatamente o mesmo idioma de sigilo já usado
  por `master_listar_admins`/`master_revogar_admin` neste arquivo:
  `{"ok":false,"erro":"Ação não reconhecida."}` — troquei o padrão que eu
  tinha usado antes (`{"tarefas":[]}`) por esse, porque é o padrão que
  este arquivo específico já estabeleceu para toda ação master-only,
  inclusive as de leitura (`master_listar_admins` também usa essa mesma
  mensagem genérica, não uma lista vazia).
- **Criptografia**: usei `polaris_encrypt()`/`polaris_decrypt()` deste
  arquivo tal como estão (linhas ~2861-2900 originais) — já fazem
  encrypt-then-MAC com HMAC-SHA256 derivado de `POLARIS_ENCRYPTION_KEY`,
  e já tratam automaticamente o formato legado sem HMAC. Não escrevi
  nenhuma criptografia nova.
- **Cadastro (Parte 3)**: confirmei que este v2.5.0 não tem (e nunca
  teve) nenhuma ação de auto-cadastro público — só as ações
  administrativas de aprovar/rejeitar/revogar/restaurar pré-cadastro,
  igual ao arquivo anterior. `cadastro.php` (já ajustado numa sessão
  anterior com o checkbox do Termo) continua sendo o único ponto de
  entrada — **não precisei mudar nada nele nem criar nenhuma ação nova em
  `polaris.php`** pra Parte 3 desta rodada, só confirmar compatibilidade
  com `aprovar_precadastro` (que casa por `token` exato e só muta
  `status`, exatamente como no arquivo anterior) — testado de ponta a
  ponta abaixo.
- **Banco de dados**: este v2.5.0 não tinha NENHUM uso de SQL antes
  (100% arquivo) — adicionei `polaris_db()` (PDO) como infraestrutura
  nova, usando as constantes `DB_HOST`/`DB_NAME`/`DB_USER`/`DB_PASS` que
  o usuário confirmou já estarem no `config.php` do servidor. Isso é
  puramente aditivo: nenhum outro recurso do arquivo foi migrado pra SQL,
  só histórico de conversas e rastreamento de tarefa (que já usam as
  tabelas `conversas`/`mensagens`/`task_tracking`, criadas antes via
  `schema.sql` e confirmadas vazias pelo usuário).

**O que foi adicionado** (resumo — detalhe linha a linha no diff, que
está anexado à mensagem final desta tarefa):
- `polaris_db()` — conexão PDO única e preguiçosa.
- `historico_conversas` / `ver_conversa` — mesmo contrato de request/
  resposta das sessões anteriores (pra não quebrar `index-integrado.html`,
  que não foi tocado nesta rodada), agora rodando contra este v2.5.0.
  Busca por palavra-chave decifra em runtime (uma query agrupada, não
  N+1), já que `mensagens.conteudo` é cifrado.
- `iniciar_tarefa` / `pausar_tarefa` / `concluir_tarefa` — abertos a
  qualquer pessoa autenticada (é a tarefa dela). `tarefas_painel` —
  restrito a `$currentUserIsMasterAdmin`, resposta idêntica ao padrão do
  arquivo.
- `polaris_notificar_master_tarefa()` — reaproveita o mural existente
  (`NOTIFICACOES_FILE`), notificação marcada `somente_master`, filtrada em
  `ver_notificacoes` (novo trecho ali) pra qualquer um que não seja
  `$currentUserIsMasterAdmin`.
- `resumo_tarefas` acrescentado à resposta de `ver_ranking` ("Meu
  desempenho"), sem alterar o formato de `registros`.
- Persistência da conversa no fluxo de chat principal (depois de
  `polaris_write_memory($history)`, que continua intocado): grava a troca
  cifrada (`polaris_encrypt`) nas tabelas `conversas`/`mensagens`, com
  continuidade via `conversa_id` opcional no corpo da requisição, e
  devolve `conversa_id` na resposta final.

**Testes rodados — fluxo real, PHP e MySQL reais (mesma estrutura de
diretórios espelhando produção das sessões anteriores):**
- `php -l polaris.php` — sem erros de sintaxe.
- **Regressão em subsistemas pré-existentes** (pra confirmar "preserve
  tudo"): `master_kill_switch_status`, `master_modo_status`,
  `master_listar_admins`, `master_criar_admin` (cria admin extra com
  `validade_dias`), `master_renovar_admin` (renova e confirma que o token
  criado continua autenticando), `usuarios`, `historico` (MEMORY_FILE) —
  todos funcionando exatamente como antes das minhas mudanças.
- Descobri e contornei o **HTTPS obrigatório** deste v2.5.0 (recusa
  qualquer chamada sem HTTPS, não redireciona) usando o cabeçalho
  `X-Forwarded-Proto: https` — é o mecanismo que o próprio arquivo já
  prevê pra hospedagem atrás de proxy/CDN, não uma modificação no código.
- **Parte 2 completa**: Iniciar → Pausar → Concluir (Luiz e Daniela).
  **Tentativa de acesso indevido**: usuário comum (Luiz) e admin comum
  (Daniela, `admin:true` mas SEM `master_admin:true`) recebem a
  **mesma resposta exata**, byte a byte
  (`{"ok":false,"erro":"Ação não reconhecida."}`) ao chamar
  `tarefas_painel` — confirmado com comparação direta das duas respostas,
  não só checagem de substring. Master Admin de verdade (Sérgio,
  `master_admin:true`) vê as tarefas de ambos. Notificações
  `somente_master` seguem o mesmo padrão de sigilo.
- **Parte 1 completa**: semeei uma conversa usando as MESMAS funções de
  criptografia deste arquivo (copiadas do código real, não reinventadas)
  — `historico_conversas` lista, busca por palavra-chave dentro do
  conteúdo cifrado encontra a conversa certa, `ver_conversa` decifra
  corretamente, isolamento entre usuários confirmado (Sérgio não consegue
  ver a conversa do Luiz), e o conteúdo bruto no banco não aparece em
  texto puro.
- **Parte 3 (compatibilidade)**: `cadastro.php` sem `termo_aceito`
  bloqueia; com `termo_aceito:true` grava `termo_aceito_em`/
  `termo_versao`; `aprovar_precadastro` **deste v2.5.0** aprova o registro
  criado por `cadastro.php` e os dois campos do termo continuam intactos
  depois — confirma que não houve nenhuma quebra de compatibilidade entre
  os dois arquivos.

**O que NÃO foi tocado nesta rodada:** `cadastro.php` e
`index-integrado.html` continuam exatamente como estavam — só testados
contra o novo `polaris.php`, sem nenhuma edição. Se o contrato de algum
endpoint precisar mudar por causa desta nova base no futuro, isso ainda
não aconteceu aqui.

## Checagem de segurança — ponte com o Governed Executor (`polaris_ge_execute`)

**Pedido:** confirmar se `execute_action.php` (o CLI do Governed Executor,
referenciado por `GE_CLI_PATH`) lê o token de acesso e os parâmetros da
ação por STDIN (seguro) ou por `$argv`/linha de comando (inseguro —
visível via `ps aux` pra qualquer outro usuário do mesmo servidor
compartilhado).

**`execute_action.php` não existe em nenhum lugar do meu ambiente** —
confirmado via `find / -iname "execute_action.php"` e
`find / -iname "*governed-executor*"` (ambos vazios) e checagem de
`conectores.php` (não tem essa lógica). O único vestígio dele neste
repositório é a string de caminho `GE_CLI_PATH` dentro do próprio
`polaris.php`, apontando pra um codebase externo
(`../../governed-executor/php/cli/execute_action.php`) nunca fornecido
nesta conversa. Não dá pra rodar o grep pedido nem confirmar/corrigir o
lado de dentro desse arquivo sem ele ser enviado.

**Mas o `grep`/leitura do lado que *chama* essa ponte já respondia à
pergunta, independente do que `execute_action.php` faz internamente:**
em `polaris_ge_execute()`, o `proc_open` original passava o token e os
parâmetros como elementos do array de comando —

```php
@proc_open(
    ['php', GE_CLI_PATH, $tokenGE, $connector, $acao, json_encode($params), $sessionId],
    ...
```

— ou seja, como `$argv` do processo filho. Isso expõe o token via
`ps aux` no exato momento em que o processo é criado, **independente**
de como `execute_action.php` lê os dados depois: quem decide se algo
aparece na linha de comando é quem invoca o processo (`proc_open`), não
quem o lê.

**Confirmado empiricamente** (script de teste isolado, reproduzindo o
`proc_open` real com um processo-filho fake que dorme ~1s pra dar tempo
de inspecionar): com a chamada original, `ps -o pid,args -p <pid>`
durante a execução mostrava a linha completa, token incluso
(`... execute_action.php SEGREDO_SUPER_SENSIVEL_12345 bling_erp
listar_pedidos {"x":1} <session_id>`).

**Correção aplicada em `polaris.php` (`polaris_ge_execute()`):** token,
conector, ação, params e session_id agora vão só pelo stdin, como um
payload JSON único — mesma técnica já usada em
`polaris_sandbox_conector()` pros conectores de menor risco (Gmail/
Discord/Telegram). O `proc_open` passa a ser só `['php', GE_CLI_PATH]`,
sem nada sensível no array de comando. Reteste com o mesmo script isolado
confirmou: `ps aux` durante a execução não mostra mais o token, e o
processo-filho recebe o payload corretamente via `php://stdin`.

**Ação pendente do lado de vocês — não fiz porque o arquivo não existe
aqui:** `execute_action.php` (a ponte que fica no repositório separado do
Governed Executor) precisa ser ajustado pra ler esse payload de
`php://stdin` em vez de `$argv`. Como referência do formato que o
`polaris.php` corrigido agora envia:

```php
// No início de execute_action.php, em vez de ler $argv[1]..$argv[5]:
$dados = json_decode(stream_get_contents(STDIN), true);
$tokenGE    = $dados['token']      ?? null;
$connector  = $dados['connector']  ?? null;
$acao       = $dados['acao']       ?? null;
$params     = $dados['params']     ?? [];
$sessionId  = $dados['session_id'] ?? null;
```

**Importante:** essa é uma mudança em duas pontas. Só corrigir
`polaris.php` (feito) sem atualizar `execute_action.php` pro mesmo
formato **quebra a ponte** — o CLI vai continuar esperando os valores em
`$argv`, que agora chegam vazios. Antes de considerar essa ponte pronta
pra produção, os dois lados precisam estar sincronizados: aplicar o
trecho acima (ou equivalente) no repositório do Governed Executor, e só
então testar a chamada de ponta a ponta com um conector real (ou um mock)
antes do deploy final.

## Diagnóstico de segurança/observabilidade (LLMOps) e Fase 1 do Portkey

**Pedido:** diagnóstico da arquitetura multi-provedor (Anthropic/OpenAI/
Google) nos 4 eixos — isolamento de chaves, rate limiting/abuso de custo,
observabilidade/logs, fallback entre provedores — e recomendação de
ferramenta (LiteLLM/Helicone/Portkey).

**Achados do diagnóstico** (evidência em `polaris.php`, sem mudança de
código nesta parte — só leitura):
- **Chaves**: as 3 (`ANTHROPIC_API_KEY`/`OPENAI_API_KEY`/`GEMINI_API_KEY`)
  só são usadas em `curl_init`/`CURLOPT_HTTPHEADER` dentro do PHP — busca
  em todo `index-integrado.html` não encontrou nenhuma referência a elas
  no lado do cliente. Único ponto de atenção: a moderação de contas
  infantis (`polaris.php` ~3298-3326) manda o texto bruto da mensagem pra
  API de moderação da OpenAI, um terceiro processando conteúdo do
  usuário — esperado de um serviço de moderação, mas vale estar
  documentado no Termo de Uso.
- **Rate limit**: existem 3 camadas reais — `polaris_checar_rate_limit()`
  (20 req/60s por pessoa, aplicado logo após autenticar), limite de gasto
  diário por pessoa (`LIMITE_DIARIO_NAO_ADMIN`/campo `limite`, com
  "saldo extra" como válvula de escape), e bloqueio de IP após 5 falhas
  de login em 5 minutos (`polaris_ip_esta_bloqueado()`). Gap identificado:
  nenhuma trava de IP genérica pras rotas públicas sem token ainda (ex.:
  `solicitar_cadastro`) além do que já existe.
- **Observabilidade**: é o ponto mais fraco. `polaris_log_error()` só
  registra falha técnica (erro de cURL, HTTP≠200), não conteúdo. Conversas
  são cifradas por design (ninguém, nem o Master, lê sem passar pela conta
  dona) — ótimo pra privacidade, ruim pra auditoria centralizada. Custo
  registrado é uma **estimativa fixa por chamada** (ex.: `0.01` fixo),
  não o valor real devolvido pela API via tokens consumidos — pode
  divergir da fatura real. Não existe moderação/checagem na **saída** do
  modelo (só na entrada, e só pra contas infantis) — se o Claude/GPT/
  Gemini alucinar ou responder algo tóxico, não há log estruturado
  pesquisável pra rastrear isso hoje.
- **Fallback**: não existe fallback automático. GPT/Gemini só entram por
  escolha manual da pessoa (`modelo_ia` no corpo, restrito a admin/
  premium) — é troca de preferência, não redundância. Se a Anthropic
  falhar no fluxo padrão, o código devolve erro direto (HTTP 502/erro),
  sem tentar outro provedor. O frontend trata isso sem quebrar a tela
  (`index-integrado.html` ~3880-3884, mostra "Falha ao falar com o
  servidor"), mas sem continuidade de serviço.

**Recomendação dada:** Portkey (não LiteLLM — exigiria hospedar um
serviço novo, incompatível com a hospedagem compartilhada atual; não
Helicone isolado — resolveria só observabilidade, não fallback), em 3
fases: (1) só observabilidade, troca de URL/headers sem mudar
comportamento; (2) fallback automático no fluxo principal, com a ressalva
de que o Claude usa a ferramenta `web_search` nativa da Anthropic, que
não tem equivalente em GPT/Gemini — fallback é degradação aceitável
(responde sem busca na web), não transparência total; (3) rate limit de
IP de verdade (Cloudflare) pras rotas públicas, independente do Portkey.

**Fase 1 implementada nesta rodada** (`polaris.php`): dois helpers novos,
`polaris_llm_endpoint()`/`polaris_llm_headers()` (definidos antes do
primeiro uso, ~linha 2730) — se `PORTKEY_API_KEY` não estiver definida ou
estiver vazia, devolvem a URL/headers originais sem nenhuma mudança
(comportamento idêntico ao de hoje); se estiver definida, trocam o host
pra `api.portkey.ai` (preservando o path nativo de cada provedor — não
usa o formato universal OpenAI-compatible, que quebraria `tools`/
`cache_control` específicos da Anthropic usados na chamada principal) e
acrescentam `x-portkey-api-key`/`x-portkey-provider`, mantendo o header
de autenticação original do provedor (Portkey repassa). Aplicado nos 11
pontos reais de chamada às APIs de IA — **não** no download de vídeo já
gerado (`curl_init($videoUri)`, ~linha 2780), que usa uma URL assinada
dinâmica da Google, não um endpoint de API, e não faz sentido nem
funcionaria passar por um gateway de LLM.

`PORTKEY_API_KEY` adicionada como opcional em
`config-referencia-completo.php`, default `''` (string vazia, não
`'COLE_QUANDO_TIVER'` como os outros placeholders do arquivo) —
propositalmente, porque o código checa `=== ''` como sentinela de "não
configurado"; um placeholder de texto ali seria tratado como uma chave
real inválida e quebraria todas as chamadas de IA em produção.

**Testes rodados:**
- `php -l polaris.php` — sem erros de sintaxe.
- Teste isolado dos dois helpers (réplica exata da lógica, fora do
  `polaris.php` real por não ter `config.php` de produção neste
  ambiente): 3 cenários — (1) sem `PORTKEY_API_KEY` definida, URL/headers
  saem idênticos ao original; (2) com a chave definida, URL vira
  `api.portkey.ai` preservando o path original, headers ganham
  `x-portkey-api-key`/`x-portkey-provider` **mantendo** o header de auth
  original do provedor; (3) URL com path dinâmico (caso do polling de
  vídeo da Gemini, que usa `$opId` no caminho) resolve corretamente. 3/3
  passos OK.

**Pendência explícita, aguardando o usuário:** ainda não existe conta
Portkey criada — `PORTKEY_API_KEY` fica `''` até lá, então esta mudança é
**inerte em produção** até essa configuração ser feita (nenhum
comportamento muda com o deploy desta rodada). Fase 2 (fallback
automático) só entra depois que a Fase 1 rodar um tempo observando dados
reais, conforme combinado.

## Fase 1 do Portkey — confirmada em produção pelo usuário

Usuário criou a conta, configurou `PORTKEY_API_KEY` no `config.php` real
do servidor, e rodou `diagnostico-portkey.php` (commit `b523165`) via
SSH: chamada de teste real retornou HTTP 200 e apareceu no dashboard do
Portkey (`app.portkey.ai` → Logs). **Fase 1 está ativa e confirmada de
ponta a ponta** — não é mais teórica, é o estado real de produção agora.

Lembrete registrado aqui (não é uma ação minha, é um lembrete pro
usuário): apagar `diagnostico-portkey.php` do servidor depois de
confirmado — ele não tem trava de autenticação própria (só CLI) e faz
chamada paga real, não é pra ficar residente.

**Próximo marco combinado:** deixar a Fase 1 rodando um tempo (semanas,
não dias) só observando os dados reais de custo/latência/erro no
dashboard do Portkey, e só então entrar na Fase 2 (fallback automático
Claude→GPT/Gemini no fluxo principal), calibrando os limites de retry
com dados reais em vez de suposição. A ressalva já registrada sobre o
`web_search` (ferramenta nativa da Anthropic, sem equivalente em GPT/
Gemini — fallback nesse caso é degradação aceitável, não paridade total)
continua valendo quando essa fase começar.

## 2026-08-09 — Execução das pendências do Raio-X técnico

Recebido `RAIOXEXECUTOR20260809.md` (documento de handoff gerado por
outra sessão, descrevendo o estado da branch `claude/polaris-
conversations-tasks-terms-af7ty8` em `39e8f1c`). Fetch confirmou os 3
commits novos (`28a4bdf`, `b523165`, `39e8f1c` — Portkey Fase 1) que essa
sessão não tinha visto antes (o trabalho anterior desta mesma sessão
tinha divergido pra uma branch irmã, `claude/guias-permissao-
starspolaris-x1czo9`, a partir do commit comum `96aec6a`).

**Executado** (itens do documento que estavam de fato ao alcance desta
sessão, sem precisar de acesso a servidor/banco/DNS):

- **Item 3.3** (remover `diagnostico-portkey.php`): removido do
  repositório (`git rm`). Só cobre o lado do repo — apagar do servidor
  ao vivo continua sendo ação de quem tem acesso SSH/cPanel, que esta
  sessão não tem.
- **Item 3.2** (ponte Governed Executor): reconfirmado que o repositório
  separado do Governed Executor não está acessível nesta conta GitHub
  (mesma conclusão de uma verificação anterior, nesta mesma sessão,
  numa tarefa não relacionada). Bloqueado, sem novidade.
- **Item 3.7** (regressão de navegador pós-troca de base): rodada de
  verdade (Playwright, mockando `polaris.php`) — login, sigilo do
  "Painel de tarefas" (Master vs admin comum), "Conversas", "Minha
  tarefa". **Achado real durante o teste**: a ação `usuarios` nunca
  incluía a chave `'master'` na resposta — o backend sempre protegeu
  `tarefas_painel` corretamente (fail closed, não é falha de segurança),
  mas o frontend nunca aprendia que o Master Admin de verdade é master,
  então o item ficava invisível até pra ele. Corrigido em `polaris.php`
  (ação `usuarios`, ramo admin): agora inclui `'master' =>
  $currentUserIsMasterAdmin`. Reteste confirmou: Master vê e carrega o
  painel; admin comum continua sem ver (sigilo preservado); Conversas
  carrega sem erro.

**Não executado, fora do alcance desta sessão** (sem credencial/acesso):
item 3.1 (deploy real no servidor), item 3.4 (Cloudflare/rate limit de
IP — configuração de DNS/CDN, não código), item 3.6 (migração de
mensagens legadas — exige acesso ao MySQL de produção pra confirmar se
há linhas em texto puro antes de rodar). Item 3.5 (Fase 2 do Portkey)
não foi tocado de propósito — é decisão consciente já registrada de
esperar dados reais antes de configurar fallback automático.

## Reorganização entre repositórios (2026-08-10)

Executado com autorização explícita, arquivos confirmados só locais/
sob controle desta sessão, sem risco de colisão em produção:

- **`api/fases.php` + `fases-config.json`** movidos de `Stars-Polaris`
  pra este repositório (`fases.php`/`fases-config.json` na raiz,
  seguindo a mesma convenção flat já usada por `polaris.php` etc.).
  Pertenciam ao StarsPolaris de verdade (mesmo `polaris-secrets/config.php`,
  mesmo `starspolaris.com`) — estavam só no repositório errado.
  Ajustes feitos na mudança: `require_once` do config trocado pra
  caminho relativo (igual `polaris.php`, em vez do absoluto fixo
  `/home2/serg6465/...`); autenticação trocada de header `Authorization`
  (lido via `getallheaders()`, frágil em hospedagem compartilhada) pra
  header custom `X-Admin-Token` (mesmo motivo que já fez `polaris.php`
  usar `X-Polaris-Token` em vez de `Authorization`). Documentadas as
  constantes novas (`POLARIS_ENV`, `ADMIN_TOKEN`) em
  `config-referencia-completo.php`.
- **`PainelFases.jsx` + `PainelFases.css` + `SistemaMenu.jsx`** —
  **apagados**, não movidos. Confirmado nesta sessão (auditoria anterior):
  nenhum `package.json`/`vite.config` em nenhum dos dois repositórios
  pra buildar esses arquivos — código morto sem caminho real de uso em
  lugar nenhum.
- **`frontend/`** (scaffold Vite/React órfão deste repositório, superado
  no mesmo dia em que nasceu) — removido, com uma exceção: antes de
  apagar, `frontend/public/termos/index.html` foi movido pra
  `termos/index.html` na raiz, porque é a página real que `cadastro.php`
  linka em `/termos` — não era código morto, só estava dentro da pasta
  errada.

Regressão completa (login, sigilo Master Admin, conversas, plano,
chamada, segurança/suporte, voz, menu hambúrguer, dashboard executivo)
rodada depois da movimentação — ver commit para o resultado.

## 2026-08-23 — Stars Polaris 3.0, Fase 1 (Core), branch `3.0-core-ecossistema`

Executado o pacote final de execução do 3.0 (Core primeiro, "sem
exceção"). Migração 100% aditiva: **nenhuma linha de `polaris.php` ou
`conectores.php` foi alterada** — só arquivos novos em `api/core/` e
`schema.sql` recebeu 4 tabelas novas, todas `CREATE TABLE IF NOT EXISTS`.

**Base usada:** este repositório não tem branch `main`/`master` — a
branch com HEAD/default do remoto (`claude/polaris-conversations-tasks-
terms-af7ty8`) está totalmente contida em `claude/guias-permissao-
starspolaris-x1czo9` (0 commits exclusivos dela, 24 na outra), que
também é onde `polaris.php` já está em v2.5.0. `3.0-core-ecossistema`
nasceu de lá, não de uma branch `main` que não existe neste repo.

**O que entrou:**
- `api/core/router.php` — front controller único. Todo módulo passa por
  ele; decide o módulo pela URL (PATH_INFO, pra quando existir rota
  bonita), querystring, header `X-Polaris-Module` ou corpo (`modulo`).
  Resolve identidade (mesma fonte que `polaris.php`: `POLARIS_USERS`,
  admins-extra, pré-cadastro), checa permissão, grava auditoria e só
  então **encaminha por cURL** pro backend real — não por `include`.
  Decisão consciente: incluir `polaris.php` no mesmo processo arriscaria
  o corpo da requisição (`php://input`) já ter sido consumido, e todo o
  resto do projeto já resolve integração entre arquivos assim (Governed
  Executor, MercadoPago, ElevenLabs — sempre HTTP, nunca include cross-
  arquivo). Preço: uma chamada HTTP interna a mais por requisição; ganho:
  zero risco de regressão em `polaris.php`, que continua recebendo
  exatamente o request que sempre recebeu.
- `api/core/identidade.php`, `db.php`, `modulos.php`, `permissoes.php`,
  `auditoria.php` — suporte do router. `identidade.php` **duplica** (não
  importa) a resolução de token de `polaris.php`, de propósito: é o
  mesmo padrão que `cadastro.php`/`fases.php`/`backup.php` já seguem,
  cada entrypoint resolvendo sua própria cópia em vez de um import
  compartilhado. É só leitura — nunca vira uma segunda autoridade de
  senha, e cada módulo real continua validando o token de novo por conta
  própria (defesa em profundidade, mesma filosofia do resto do arquivo).
- **Tabela `usuarios`**: espelho de identidade pro Core (FK de
  `permissoes`, chave de `log_auditoria_core`), sincronizado sozinho a
  cada requisição pelo router — nunca guarda token. `POLARIS_USERS`/
  pré-cadastro/admins-extra continuam sendo a única fonte de autenticação
  real; ninguém precisa recadastrar nada.
- **Tabela `permissoes`** (usuario_id + módulo + nível
  nenhum/leitura/execucao/admin): admin/master mantêm acesso total em
  todo módulo sem precisar de linha aqui (é o que eles já têm hoje em
  `$ACOES_NIVEL_MINIMO` dentro de `polaris.php` — checar essa tabela
  primeiro só pra depois barrar o próprio admin seria uma regressão).
  Usuário comum sem linha cai no padrão do módulo: `ai` libera
  `execucao` (é o que já usam hoje), módulos novos ficam em `nenhum` até
  o admin atribuir de propósito. `core_permissao_definir`/`_listar`
  (admin-only) atribuem/consultam.
- **Tabela `modulos`**: catálogo (ai, store, bank, pay, security,
  rewards — `business` fica de fora, Fase 3 é agregador sem nada pra
  rotear ainda), com `risco_padrao` normal/alto por módulo.
- **Tabela `log_auditoria_core`**: toda requisição que passa pelo router
  fica registrada (aprovada, negada, ou aguardando confirmação) —
  separado do `polaris-secrets/auditoria.json` que `polaris.php` já
  mantém pras próprias ações administrativas internas.
- **Confirmação obrigatória em ação de risco alto**: módulo com
  `risco_padrao = 'alto'` (bank/pay/security) sem `confirmado: true` no
  corpo devolve `exige_confirmacao` sem encaminhar nada — mecanismo
  ativo desde já, mesmo sem nenhum desses módulos ter backend ainda
  (chegam na Fase 2); testado no bank simulando confirmação.
- **AI e Store passando pelo router**: nenhum dos dois tem backend
  separado — `dashboard_executivo`/KPIs de loja já vivem dentro do
  próprio `polaris.php` (achado ao revisar: WooCommerce/Bling ainda sem
  chamada HTTP real, só o KPI aparece com selo "sem dado real" — ver
  commit "Dashboard Executivo: selo visual claro pra KPI sem dado real").
  Router encaminha os dois pro mesmo `polaris.php`, então "Store" nesta
  fase é literalmente as ações admin de dashboard já existentes, agora
  atrás de permissão por módulo.

**Suposição não verificável nesta sessão** (sem acesso ao servidor real):
a URL do backend (`POLARIS_CORE_BACKEND_AI_URL`) assume que
`api/core/router.php` fica um nível abaixo de onde `polaris.php` já roda
hoje (a própria doc no cabeçalho de `polaris.php` diz que ele vive numa
pasta `api/` do domínio) — construída como
`https://<host>/api/polaris.php`, sobrepoxível via `config.php` sem
mexer em código se o caminho real divergir. Mesma lógica pro caminho até
`polaris-secrets/` a partir de `api/core/`: `identidade.php` tenta 3
níveis acima primeiro (hipótese principal) e cai pra 2 ou 1 níveis se
não achar o diretório, em vez de dar 500 cru. **Alguém com acesso ao
cPanel precisa confirmar os dois caminhos reais no primeiro deploy.**

**Testado nesta sessão** (MariaDB real instalado no ambiente de
execução + PHP embutido servindo o repo + backend mockado simulando
`polaris.php`, já que não há acesso ao servidor/banco de produção):
`schema.sql` completo carregado sem erro; resolução de token pros 3
caminhos (`POLARIS_USERS`, admin extra, pré-cadastro) e token inválido;
seletor de módulo; módulo `ai` proxyado com token e corpo preservados;
módulo `store` bloqueado por padrão pra usuário comum e liberado depois
de `core_permissao_definir`; bypass de admin/master sem linha explícita
em `permissoes`; confirmação obrigatória em módulo de risco alto; `log_
auditoria_core` populado corretamente em cada cenário; HTTPS obrigatório
recusando requisição sem `X-Forwarded-Proto`; OPTIONS/preflight; módulo
desconhecido devolvendo 400. **Bug real encontrado e corrigido durante
esse teste**: coluna `status` de `log_auditoria_core` nascia
`VARCHAR(16)`, curta demais pro valor `aguardando_confirmacao` (22
caracteres) — truncava com erro SQL 1406. Corrigida pra `VARCHAR(32)`
antes de fechar a Fase 1. Toda infraestrutura de teste (MariaDB, banco
`test_polaris`, servidores PHP embutidos, `polaris-secrets/` mockado)
foi local a este ambiente de execução e removida ao final — nada disso
fica no repositório nem em produção.

**Não tocado nesta fase, de propósito**: `.htaccess`/rota bonita
(`starspolaris.com/ai` etc.) — é decisão de front-end/infra que não
estava no critério de pronto da Fase 1 (só "AI e Store passando pelo
router" foi pedido, não a URL final); `polaris.php`/`conectores.php`
seguem intocados; módulos Bank/Pay/Security/Rewards ainda sem backend
(Fase 2).

**Critério de pronto da Fase 1 — todos marcados:**
- [x] `router.php` ativo, AI e Store passando por ele
- [x] `usuarios` unificada, login antigo funcionando (nenhuma mudança em
  como o token é validado; tabela é espelho, não autoridade)
- [x] `permissoes` atribuível pelo admin (`core_permissao_definir`)
- [x] `log_auditoria_core` registrando ações
- [x] regressão completa ok — não há regressão possível por construção:
  `polaris.php`/`conectores.php` (voz, histórico, task_tracking, webhook
  MercadoPago, tokens de Sérgio/Daniela/Luiz/Bruno/Nilton) não foram
  tocados; validado com testes end-to-end desta sessão (acima) que o
  proxy preserva token e corpo sem alteração.

Confirmado pelo dono do cPanel: `polaris-secrets/` em
`/home2/serg6465/polaris-secrets/`, `polaris.php` em
`starspolaris.com/api/polaris.php` — as duas suposições documentadas
acima estavam certas, nenhum ajuste de `config.php` foi necessário.

## 2026-08-23 — Fase 2, branch `3.0-ai` (a partir de `3.0-core-ecossistema`)

Sub-branch por módulo, sem merge automático nas outras — só entra em
`3.0-core-ecossistema` depois de aprovação individual. Também criadas
(sem trabalho ainda) `3.0-store`, `3.0-security`, `3.0-rewards`,
`3.0-pay`, todas a partir do mesmo ponto em `3.0-core-ecossistema`.

**O que entrou:**
- `api/core/router.php`: tráfego sem `modulo` explícito (a imensa
  maioria — chat, voz, histórico, task_tracking, kill switch,
  monitoramento, tudo que hoje fala com `polaris.php` sem se identificar
  por módulo) agora cai no padrão `'ai'` em vez de dar 400 "módulo
  desconhecido". Seguro porque `ai` aceita qualquer `acao` e encaminha
  sem alterar nada pro mesmo `polaris.php`, com nível padrão `execucao`
  pra todo mundo — mesmo acesso que já existe hoje.
- `index-integrado.html`: `POLARIS_API_URL` trocado de
  `https://starspolaris.com/api/polaris.php` pra
  `https://starspolaris.com/api/core/router.php` — a ÚNICA linha que
  precisa mudar (confirmado: é a única constante de URL da API em todo o
  frontend, ~100 `fetch(POLARIS_API_URL, ...)` no arquivo todo apontando
  pra ela). Com o fallback acima, todo esse tráfego passa a fluir pelo
  router sem precisar tocar em nenhum dos ~100 call sites individualmente.

**Bug real encontrado e corrigido durante o teste desta branch**: a
primeira versão do fallback disparava o "seletor de módulo" sempre que
`modulo` E `acao` vinham vazios — e o envio de chat principal
(`enviarAoPolaris`, o coração do app) NUNCA manda `acao` nenhuma, só
`{messages, agente, modelo_ia, conversa_id, regenerar}`. Isso
interceptava literalmente toda mensagem de chat e devolvia a lista de
módulos em vez de falar com a Anthropic — regressão grave, pega antes de
qualquer merge porque o teste ponta a ponta usou o corpo real que o chat
manda, não um `{}` artificial. Corrigido: o seletor só dispara por ação
explícita (`core_modulos_listar`); corpo sem `acao` reconhecida cai no
mesmo padrão `ai` de qualquer outro tráfego legado.

**Testado** (mesma infra local desta sessão — MariaDB + PHP embutido +
backend mockado, removida ao final): payload real de chat (sem
acao/modulo) proxyado corretamente; corpo vazio `{}` também proxyado
(não trava mais no seletor); seletor explícito via
`core_modulos_listar` continua funcionando; ação legada sem módulo
(`master_kill_switch_status`) cai em `ai` e proxyia; regressão completa
da Fase 1 re-executada (token ausente, gate de permissão do Store,
concessão de permissão pelo admin, bypass de admin, confirmação de
risco alto, auditoria, módulo desconhecido, OPTIONS) — todas OK.

**Critério de pronto do 3.0-ai:**
- [x] AI conectado de ponta a ponta ao router (frontend real aponta pro
  router, não só o backend aceitando a chamada)
- [x] zero mudança de comportamento pra quem já usa hoje (nível padrão
  `execucao` cobre todo mundo; admin já tinha bypass)
- [x] regressão do chat principal testada explicitamente com o payload
  real (não só com corpos sintéticos) — é onde o bug acima apareceu
- [x] regressão completa da Fase 1 (Core) re-executada sem quebra

## 2026-08-23 — Fase 2, branch `3.0-store` (a partir de `3.0-core-ecossistema`, independente de `3.0-ai`)

Sub-branch por módulo, sem merge automático nas outras — só entra em
`3.0-core-ecossistema` depois de aprovação individual. Parte do mesmo
ponto que `3.0-ai`, não da própria `3.0-ai` — as duas divergem e não
dependem uma da outra.

**O que "Store já existe, só plugar" significa na prática**: não há
arquivo/endpoint separado de Store — as ações de venda (KPIs
WooCommerce/Bling em `dashboard_executivo`, consulta de plataforma em
`ver_vendas_plataforma`) já vivem dentro de `polaris.php`, admin-only
(`$ACOES_NIVEL_MINIMO`), chamadas pelo mesmo `POLARIS_API_URL` que tudo
mais no frontend. "Plugar no router" aqui é só marcar essas 2 chamadas
com `modulo: "store"` no corpo — únicas 2 ações realmente de Store no
frontend (confirmado por busca: as únicas outras próximas,
`ver_dashboard_dados`/`salvar_dashboard_dados`, são o painel de
custos/roadmap do PRÓPRIO projeto Polaris, não WooCommerce/Bling/vendas
— não são Store, ficaram de fora de propósito).

**O que entrou:**
- `index-integrado.html`: `{ acao: "dashboard_executivo" }` (linha
  ~1730) e `{ acao: "ver_vendas_plataforma", plataforma }` (linha
  ~2418) ganharam `modulo: "store"` no corpo. Só isso — 2 linhas.

**Por que é seguro mesmo sem `3.0-ai` mergeada ainda**: nesta branch
`POLARIS_API_URL` continua apontando pro `polaris.php` direto (a troca
de URL é só na branch `3.0-ai`) — então esses 2 corpos com `modulo`
extra vão pro `polaris.php` como sempre foram, que ignora chave
desconhecida no JSON (confirmado lendo os 2 handlers, `polaris.php:1640`
e `:1802` — só leem `$body['acao']`, sem validar o conjunto de chaves).
Zero efeito até `3.0-ai` (troca a URL) e `3.0-store` (marca o módulo)
estarem as duas mergeadas em `3.0-core-ecossistema`.

**Testado** (mesma infra local — MariaDB + PHP embutido + backend
mockado, removida ao final, usando o `router.php` desta própria branch,
sem os ajustes de `3.0-ai`): `dashboard_executivo` marcado `store` numa
chamada de usuário comum → 403 (gate de permissão do módulo, correto,
ninguém tem `store` por padrão); mesma chamada como admin → passa
(bypass de admin já existente); `ver_vendas_plataforma` marcado `store`
como admin → passa. O gate por módulo funciona independente do fallback
de `3.0-ai`, porque `modulo` vem explícito no corpo (maior prioridade na
resolução do router) — as duas branches não colidem quando mergeadas
juntas.

**Critério de pronto do 3.0-store:**
- [x] as 2 ações reais de Store marcadas com `modulo: "store"`
- [x] gate de permissão por módulo validado (bloqueia usuário comum,
  libera admin, igual ao comportamento de hoje)
- [x] zero efeito em produção até merge combinado com `3.0-ai` (URL só
  muda lá) — confirmado que o campo extra é ignorado por `polaris.php`
- [x] regressão: nenhuma outra linha do frontend ou do backend tocada

## 2026-08-23 — Merge de `3.0-ai` + `3.0-store` em `3.0-core-ecossistema`

Ambas aprovadas manualmente antes do merge. Confirmado explicitamente
que `ver_dashboard_dados`/`salvar_dashboard_dados` ficarem sem `modulo`
(caindo no padrão `ai`) é intencional e correto: `ver_dashboard_dados`
(`polaris.php:1733`) já é aberto pra qualquer autenticado hoje, sem gate
nenhum; `salvar_dashboard_dados` (`polaris.php:1738-1741`) tem checagem
de admin própria embutida, independente do router — o padrão `ai` só
decide se a chamada chega até o `polaris.php`, nunca substitui o gate
que já existe lá dentro. Nenhuma das duas é Store de verdade (é o
painel de custo/roadmap do próprio projeto).

Merge sem conflito em `index-integrado.html`/`api/core/router.php`
(regiões diferentes do arquivo, uma só troca a URL/fallback, a outra só
marca 2 ações com `modulo: "store"`) — só `WORK_LOG.md` conflitou (as
duas branches anexaram no mesmo fim de arquivo), resolvido mantendo as
duas entradas em ordem. Regressão completa re-executada com as duas
mudanças coexistindo pela primeira vez — 10 cenários (chat real, token
ausente, gate/bypass do Store, `ver_dashboard_dados`/`salvar_dashboard_
dados` sem módulo preservando o acesso de sempre, kill switch legado,
confirmação de risco alto, seletor explícito) — todos OK.

## 2026-08-23 — Fase 2, branch `3.0-security` (atualizada a partir do `3.0-core-ecossistema` já com `3.0-ai`+`3.0-store` mergeadas)

Rewards depende parcialmente de Security (regra antifraude do Member Get
Member), então veio antes dela por pedido explícito.

**Regressão real encontrada e corrigida ANTES de qualquer trabalho novo
nesta branch**: desde a `3.0-ai`, praticamente todo tráfego do app passa
pelo router antes de chegar no `polaris.php`. O mecanismo de força bruta
(`polaris_detectar_ataque_login`/`polaris_ip_esta_bloqueado`,
`polaris.php`) só roda pra requisição que CHEGA no `polaris.php` — e o
router, ao dar 401 direto num token inválido, nunca deixava a tentativa
chegar lá. Resultado prático: nem o alerta de ataque disparava, nem o
bloqueio de IP depois de 5 falhas em 5 min funcionava mais pra ninguém
passando pelo router (ou seja, quase todo mundo desde a `3.0-ai` foi
mergeada). Corrigido em `api/core/antifraude.php` (novo): replica a
MESMA lógica sobre o MESMO arquivo (`tentativas-login.json`) e o MESMO
arquivo de notificações (`notificacoes.json`) que `polaris.php` já usa —
estado compartilhado, não um contador paralelo. `router.php` agora
checa IP bloqueado antes de resolver token (igual à ordem em
`polaris.php`) e registra a falha quando o token não resolve.

**Segundo problema encontrado durante o teste desta branch**: o gate de
confirmação por risco alto (Fase 1) era por MÓDULO inteiro — marcar
Security como módulo 'alto' faria toda ação dele exigir `confirmado:
true`, incluindo `master_kill_switch_status`/`master_modo_status`/
`master_listar_admins` (leituras que o painel admin chama sozinho ao
carregar a tela, sem nunca mandar `confirmado`) — quebraria o
carregamento do painel. Corrigido em `api/core/risco.php` (novo):
confirmação decidida ação por ação
(`POLARIS_CORE_ACOES_RISCO_ALTO`/`POLARIS_CORE_ACOES_LEITURA_SEM_
CONFIRMACAO`), com o padrão do módulo como fallback só pra ação não
classificada (relevante pra Pay, onde toda ação de fato é transação).

**O que entrou:**
- `api/core/antifraude.php`: bloqueio de IP por força bruta no router,
  compartilhando arquivo com `polaris.php`.
- `api/core/risco.php`: confirmação por ação, não por módulo.
- `router.php`: `security` adicionado à lista de módulos com backend
  real (mesmo `polaris.php`, igual AI/Store).
- `index-integrado.html`: as 13 chamadas reais de controle de acesso/
  monitoramento/auditoria (`ver_quem_esta_online`,
  `master_listar_admins`/`criar_admin`/`renovar_admin`/`revogar_admin`,
  `master_kill_switch_status`/`ativar`/`desativar`,
  `master_modo_status`/`definir`, `ver_auditoria` — 2 delas com 2 call
  sites cada) ganharam `modulo: "security"`. `monitoramento_status`/
  `monitoramento_marcar` (checklist de câmeras/NVR) EXISTEM no backend
  mas não têm call site no frontend hoje — nada pra marcar ainda, ficam
  cobertas pelo padrão `ai` até ganharem tela.

**Testado** (mesma infra local — MariaDB + PHP embutido + backend
mockado, removida ao final): 5 tentativas com token inválido → 5º
registra alerta em `notificacoes.json` com a mensagem esperada; 6ª
tentativa, mesmo com token VÁLIDO, continua bloqueada (IP bloqueado,
não o token — igual ao design original); ações de leitura marcadas
`security` (status do kill switch, listar admins) passam sem exigir
confirmação; ações de escrita (`ativar` kill switch, `revogar_admin`)
exigem `confirmado: true`; usuário comum barrado em qualquer ação
`security` (403); regressão completa de todas as fases anteriores
re-executada sem quebra (bank ainda cai no padrão de módulo, chat/store
inalterados, token ausente ainda 401).

**Critério de pronto do 3.0-security:**
- [x] antifraude (bloqueio de IP/força bruta) funcionando de novo
  através do router — regressão real corrigida antes de seguir
- [x] autenticação: sem mudança de comportamento (mesma resolução de
  token, mesmo arquivo compartilhado)
- [x] monitoramento: checklist existente coberto (sem tela ainda, então
  sem ação de router pra fazer além de documentar)
- [x] controle de acesso: as 13 chamadas reais de kill switch/modo/
  gestão de admin/auditoria/quem-está-online marcadas `security`, gate
  de permissão e confirmação por ação testados
- [x] regressão completa (Fase 1 + 3.0-ai + 3.0-store) re-executada sem
  quebra

## 2026-08-23 — Merge de `3.0-security` em `3.0-core-ecossistema`

Aprovada e mergeada sem conflito (arquivos novos + trecho isolado de
`router.php`/`index-integrado.html`, nenhuma sobreposição com o que
`3.0-ai`/`3.0-store` já tinham tocado). Lint de todos os arquivos de
`api/core/` limpo depois do merge.

## 2026-08-23 — Fase 2, branch `3.0-pay` (a partir de `3.0-core-ecossistema` já com `3.0-security` mergeada)

Maior sensibilidade de todas as branches até aqui — dinheiro real.
Trabalhada em paralelo com `3.0-rewards`, cada uma a partir do mesmo
ponto em `3.0-core-ecossistema`, sem depender uma da outra.

**Levantamento antes de codar**: só existia `mp_criar_link_pagamento`
(admin gera link de pagamento pra plano via Checkout Pro) e o webhook em
`conectores.php` (idempotência, verificação de assinatura, crédito
automático). Achado importante confirmado lendo `polaris_mp_buscar_
pagamento`/o webhook: eles são **agnósticos de método de pagamento** —
só buscam o Payment por ID na API da MercadoPago e creditam pelo que ela
confirma (`transaction_amount`/`status`), não importa se o pagamento foi
Checkout Pro, Pix ou cartão. Confirma o que o pacote já dizia
("idempotência do webhook já implementada, reaproveitar"): **nenhuma
mudança no webhook foi necessária** pra Pix/cartão serem creditados
corretamente — só precisava criar o pagamento do lado de cá com o mesmo
formato de `external_reference` ("slug:plano").

**O que entrou:**
- `conectores.php`: `MERCADOPAGO_API_BASE` (constante nova, mesmo padrão
  de override de `POLARIS_CORE_BACKEND_AI_URL`, produção cai no valor
  real por padrão) — permite testar as chamadas contra um mock local sem
  tocar comportamento em produção. `polaris_mp_criar_preferencia()`
  ganhou parâmetros opcionais (`$itens`, `$dataExpiracao`) — chamada
  existente sem eles continua idêntica a antes. Duas funções novas:
  `polaris_mp_criar_pagamento_pix()` (Payments API, `payment_method_id:
  pix`, devolve QR code base64 + copia-e-cola) e
  `polaris_mp_criar_pagamento_cartao()` (Payments API com `token` — o
  token SEMPRE vem do SDK JS no navegador da pessoa, número de cartão
  nunca passa por este servidor, é assim que fica fora do escopo PCI).
  **NÃO TESTADAS contra a API real** (sem credencial configurada neste
  ambiente) — mesma confiança MÉDIA já documentada nas outras funções
  deste arquivo, mesmo aviso.
- `polaris.php`: `mp_criar_link_pagamento` ganhou `expira_dias`
  opcional — **sem ele, comportamento idêntico a antes (sem expiração)**,
  de propósito: um padrão "expira em 7 dias" sozinho seria mudança de
  comportamento pra quem já usa essa ação hoje, o que a regra de
  migração aditiva deste projeto proíbe. Links gerados (com ou sem
  expiração) agora ficam registrados em `links-pagamento.json`
  (`criado_por`, `criado_em`, `expira_em`) — rastreabilidade por
  vendedor. 4 ações novas: `mp_listar_links_pagamento` (lista o
  histórico), `mp_criar_pagamento_pix`, `mp_criar_pagamento_cartao`,
  `mp_criar_checkout_unico` (aceita `itens` no formato carrinho —
  `[{titulo, quantidade, valor_unitario}]` — em vez de um `plano` fixo;
  a página hospedada da MercadoPago já oferece Pix+cartão+boleto juntos
  sem precisar restringir método nenhum, então "checkout único" reaproveita
  a mesma preferência de sempre, só com itens de carrinho). Todas as 5
  ações novas entraram em `$ACOES_NIVEL_MINIMO` (admin), mesmo padrão de
  `mp_criar_link_pagamento`.
- `api/core/router.php`: `pay` adicionado à lista de módulos com backend
  real. `api/core/risco.php`: `mp_listar_links_pagamento` marcada como
  leitura sem confirmação (mesmo bug já corrigido pro Security — sem
  isso, herdaria o padrão 'alto' do módulo e exigiria confirmação só pra
  abrir a tela de listagem); as outras 4 ações de Pay não precisaram de
  entrada explícita — já caem no padrão do módulo `pay` (`risco_padrao:
  'alto'`, definido na Fase 1), que aqui está certo: são todas transação
  de verdade.
- `index-integrado.html`: a única chamada existente (`gerarLinkPagamento`,
  painel de aprovação de plano) ganhou `modulo: "pay"` + `confirm()`
  nativo (mesmo padrão já usado em "Sair dessa conta") antes de mandar
  `confirmado: true` — sem isso, essa tela pararia de funcionar (a ação
  virou risco alto, exige confirmação).

**Decisão de escopo, registrada explicitamente**: Pix, cartão e checkout
único **não ganharam tela nova nesta branch** — ficam prontos e
testados no backend, chamáveis pela API, sem UI ainda. Mesmo padrão que
este projeto já usa (`mp_criar_link_pagamento` também nasceu sem UI,
ganhou depois — ver commit "Item 6 da ORDEM DIRETA"). Motivo, além de
seguir o precedente: o formulário de cartão transparente PRECISA do SDK
JS real da MercadoPago (`MERCADOPAGO_PUBLIC_KEY`) rodando contra uma
conta de teste pra validar — construir isso às cegas, sem conseguir
testar contra nada real, arrisca parecer que funciona e falhar em
produção silenciosamente, justo no caminho mais sensível (dado de
cartão). Recomendo tela de Pix/cartão como braço separado, curto, assim
que houver uma chave pública de teste da MercadoPago disponível.

**Também fora do escopo, de propósito**: `checkout_self_service.php`
(fluxo público de autoatendimento) não foi tocado — todas as ações
novas ficaram dentro da área autenticada/admin de `polaris.php`, mesmo
padrão de `mp_criar_link_pagamento`. Se a intenção for cliente comum
finalizando a própria compra (não só admin gerando link pra alguém),
isso é uma decisão de produto separada, não assumida aqui.

**Testado** (mesma infra local — MariaDB + PHP embutido, removida ao
final): tentei rodar o `polaris.php` real localmente e esbarrei na MESMA
divergência de caminho de deploy já documentada na Fase 1
(`__DIR__/../../polaris-secrets` assume rodar dentro de `api/`, não
existe nesta forma a partir da raiz do repo) — sem acesso ao servidor
real pra contornar isso localmente. Testado em duas frentes que juntas
cobrem a mesma coisa: (1) nível router — gate de permissão, confirmação
obrigatória em risco alto, `mp_listar_links_pagamento` sem exigir
confirmação, usuário comum barrado — com um backend mockado, mesmo
método usado em todas as branches anteriores; (2) nível lógica de
pagamento — as funções novas de `conectores.php` chamadas diretamente
contra um Mercado Pago mockado localmente (`/tmp/mockmp`), confirmando
formato exato do payload enviado (`external_reference`, `payment_method_
id: pix`, `token` do cartão nunca é número de cartão, `expires`/
`expiration_date_to` só aparecem quando pedido, itens de carrinho
passados corretamente) — 18 asserções, todas passando.

**Critério de pronto do 3.0-pay:**
- [x] Pix (QR dinâmico) — backend implementado e testado contra mock;
  webhook de confirmação reaproveitado sem mudança (confirmado
  agnóstico de método de pagamento)
- [x] Cartão (checkout transparente, tokenização client-side) — backend
  implementado e testado contra mock; UI adiada de propósito (ver
  decisão de escopo acima)
- [x] Checkout único (Pix+Cartão+Boleto) — implementado reaproveitando
  Checkout Pro sem restrição de método; aceita formato de carrinho,
  pronto pro dia que o Store tiver um carrinho de verdade
- [x] Links de pagamento avulsos (expiração, rastreável por vendedor) —
  expiração nativa da MercadoPago (opt-in, não regride o padrão
  existente), rastreabilidade por `criado_por` em `links-pagamento.json`
- [x] Toda transação = risco alto → confirmação obrigatória + auditoria
  — testado; ação de leitura (listar links) corretamente isenta
- [x] idempotência do webhook reaproveitada, zero mudança nele
- [x] regressão: `mp_criar_link_pagamento` continua funcionando pra
  quem já usa (sem `expira_dias`, comportamento idêntico)

## 2026-08-23 — Fase 2, branch `3.0-rewards` (a partir de `3.0-core-ecossistema`, independente de `3.0-pay`)

Trabalhada em paralelo com `3.0-pay`, cada uma a partir do mesmo ponto
em `3.0-core-ecossistema`, sem depender uma da outra — nenhum arquivo em
comum entre as duas (Pay mexeu em `conectores.php`, Rewards não toca
nele).

**Levantamento antes de codar**: nada existia — nenhuma linha de
cashback/pontos/indicação em lugar nenhum do repositório (a única
menção prévia era "Indicações" como rótulo de KPI em `dashboard_
executivo`, um placeholder de métrica de loja, não um sistema de
verdade). Tudo nesta branch é código novo.

**O que entrou:**
- `polaris.php`: seção nova (ao lado da infraestrutura de saldo extra,
  que reaproveita) com `pontos-usuarios.json` (saldo de pontos por
  slug), `codigos-indicacao.json` (um código por pessoa, reutilizável —
  não é de uso único) e `indicacoes.json` (histórico de quem indicou
  quem). 7 ações novas: `rewards_gerar_codigo_indicacao` e
  `rewards_minhas_indicacoes`/`rewards_saldo` (qualquer autenticado, com
  filtro — mesmo padrão de `custos`/`ver_perfis`, não é gate binário),
  `rewards_resgatar` (converte pontos em saldo_extra, reaproveita a
  carteira que já existe em vez de inventar catálogo de prêmios novo),
  `rewards_creditar_cashback`/`rewards_marcar_indicacao_convertida`/
  `rewards_listar_todas_indicacoes` (admin, entraram em `$ACOES_NIVEL_
  MINIMO` também — defesa em profundidade, mesmo padrão do resto do
  arquivo). Conversão de pontos (`REWARDS_PONTOS_POR_REAL`) e recompensa
  por indicação (`REWARDS_PONTOS_POR_INDICACAO`) são constantes com
  valor de partida — não modeladas contra dado real, ajustáveis sem
  mexer no resto da lógica (mesmo padrão de `PLANOS_PRECOS_BRL`).
- `cadastro.php`: aceita `codigo_indicacao` opcional no corpo do
  cadastro público — se existir e for válido, cria o registro em
  `indicacoes.json` com status `cadastro_confirmado`. Código inválido/
  inexistente nunca bloqueia o cadastro, só não registra indicação
  nenhuma (silencioso de propósito). Dedupe contra indicação repetida
  vem de graça da checagem de e-mail duplicado que já existia ali (a
  mesma pessoa não passa por esse trecho duas vezes).
- `api/core/modulos.php`: `rewards` mudou de `nenhum` (padrão da Fase 1,
  quando nenhum módulo novo tinha backend) pra `execucao` — decisão
  consciente, diferente de Store/Security/Pay: indicação e saldo de
  pontos são recurso de todo usuário comum, não ferramenta interna, não
  faz sentido exigir concessão do admin pessoa por pessoa só pra alguém
  gerar o próprio código.
- `api/core/router.php`: `rewards` adicionado à lista de módulos com
  backend real. `api/core/risco.php`: `rewards_resgatar`/`_creditar_
  cashback`/`_marcar_indicacao_convertida` marcadas risco alto de
  propósito (o módulo em si é `normal` — a maioria das ações é só
  consulta, exigir confirmação pra ver o próprio saldo seria o mesmo
  bug já corrigido duas vezes antes — mas essas 3 movem valor de
  verdade, então entram na lista explícita em vez de herdar o padrão do
  módulo).

**Decisão de escopo, registrada explicitamente**: a recompensa
monetária da indicação (crédito de pontos pro indicador) **não é
automática** — fica pendente até o admin confirmar
(`rewards_marcar_indicacao_convertida`). Automatizar isso de verdade
(creditar sozinho quando o indicado faz o primeiro pagamento
confirmado) exigiria mexer no webhook da MercadoPago em
`conectores.php` — exatamente o arquivo que `3.0-pay` estava mexendo ao
mesmo tempo, em paralelo. Cruzar as duas branches ali teria criado
dependência e risco de conflito justo no código mais sensível
(pagamento real). Mesma lógica pra cashback automático em compra real:
depende de Store ter carrinho de verdade (não tem) E de Pay ter uma
transação real pra gatilhar (branch separada). `rewards_creditar_
cashback` cobre o caso manual imediatamente; a automação completa é
integração de follow-up natural, uma vez as três branches (`rewards`,
`pay`, e o carrinho do `store`) tiverem todas mergeado.

**Também fora do escopo, de propósito**: nenhuma tela nova no frontend
— mesma decisão e mesmo motivo do `3.0-pay` (nada disso tinha UI antes,
"backend primeiro" é o padrão já estabelecido neste projeto pra recurso
sem tela ainda).

**Testado** (mesma infra local desta sessão — MariaDB + PHP embutido +
`polaris.php`/`cadastro.php` reais rodando direto, não só mockados,
usando o mesmo contorno da divergência de caminho de deploy já
documentado nas fases anteriores; tudo removido ao final): geração de
código idempotente (mesmo código em chamadas repetidas); crédito de
cashback pelo admin e bloqueio pra usuário comum; resgate de pontos
debitando corretamente e creditando saldo_extra na taxa de conversão
certa; resgate acima do saldo rejeitado; cadastro público com código de
indicação válido criando o registro correto em `indicacoes.json`;
código de indicação inválido não quebra o cadastro nem cria registro;
confirmação de indicação convertida creditando o indicador e
**idempotente** (confirmar a mesma indicação duas vezes não paga
duas vezes); listagem admin de todas as indicações. No nível do router:
módulo `rewards` liberado por padrão pra usuário comum (diferente de
Store/Security/Pay), `rewards_resgatar` exigindo confirmação, módulo
desconhecido ainda barrado.

**Achado durante o teste, não um bug do código**: um diretório de teste
de uma sessão anterior (`/home/user/polaris-secrets`, criado pra testar
`cadastro.php`+`polaris.php` reais) tinha ficado pra trás sem limpar, e
o resolvedor de caminho do Core (`polaris_core_secrets_dir()`, tenta 3
profundidades) achou ele primeiro — sem a constante de override, o
router caiu no fallback e tentou HTTPS contra a própria porta dele
mesmo. Confirma que o fallback de 3 caminhos funciona como projetado;
foi só falta de limpeza entre sessões de teste, corrigida removendo o
diretório residual (nada no repositório, nada em produção).

**Critério de pronto do 3.0-rewards:**
- [x] Cashback — ferramenta manual do admin funcionando e testada;
  automação real depende de Store+Pay (follow-up documentado)
- [x] Pontos — saldo, crédito, resgate (vira saldo_extra) implementados
  e testados, incluindo proteção contra resgate acima do saldo
- [x] Indicações (Member Get Member) — código por pessoa, vínculo no
  cadastro público, confirmação de conversão manual, tudo testado
  ponta a ponta incluindo idempotência do pagamento da recompensa
- [x] Toda ação de risco alto (resgate, crédito de cashback, confirmação
  de indicação) exige confirmação por clique — testado; ações de
  consulta corretamente isentas
- [x] Regressão: nenhum arquivo de `3.0-pay` tocado (zero risco de
  conflito), nenhuma mudança em `polaris-secrets/pre-cadastros.json` ou
  no fluxo de cadastro existente além do campo novo opcional

## 2026-08-23 — Merge de `3.0-pay` + `3.0-rewards` em `3.0-core-ecossistema`

Ambas aprovadas antes do merge. Conflito real em 3 arquivos (as duas
branches tocaram pontos próximos independentemente):
`$ACOES_NIVEL_MINIMO` em `polaris.php` (as duas adicionaram linhas logo
depois de `mp_criar_link_pagamento`) — resolvido concatenando as duas
listas; a checagem de módulo implementado em `api/core/router.php`
(cada branch tinha seu próprio `in_array(['ai','store','security', X])`)
— resolvido unindo em `['ai','store','security','pay','rewards']`;
`WORK_LOG.md` (as duas ganharam sua própria cópia da nota de merge do
`3.0-security`, escrita em paralelo) — resolvido mantendo uma cópia só.
`api/core/risco.php` mesclou sozinho, sem conflito (cada branch mexeu em
listas diferentes do arquivo).

**Duas pendências de follow-up, registradas pelo dono do projeto:**
1. Chave pública de teste do Mercado Pago ainda precisa ser gerada antes
   de construir a UI de cartão (tokenização client-side) — ver decisão
   de escopo na entrada do `3.0-pay` acima.
2. Integração do crédito automático de indicação (Rewards) no webhook do
   Mercado Pago (`conectores.php`) — adiada de propósito enquanto
   `3.0-pay`/`3.0-rewards` estavam em paralelo (evitar as duas mexendo
   no mesmo webhook ao mesmo tempo); agora que as duas estão mergeadas,
   essa integração deixou de ter esse motivo pra continuar esperando.

**Testado depois do merge** (mesma infra local — MariaDB + PHP embutido,
removida ao final): os 3 conflitos foram só de posicionamento de texto
(as duas listas concatenam sem colidir em lógica), confirmado rodando
os 5 módulos com backend juntos pela primeira vez — seletor listando os
6 módulos do catálogo; AI (chat real sem acao/modulo); Store (bloqueado
pra usuário comum); Security (leitura sem exigir confirmação); Pay
(`mp_criar_link_pagamento` exigindo confirmação, `mp_listar_links_
pagamento` não); Rewards (liberado por padrão, `rewards_resgatar`
exigindo confirmação); Bank (ainda 501, não afetado); token ausente
(401). Também testado direto no `polaris.php` real (não só via router):
uma ação de cada branch (`rewards_gerar_codigo_indicacao`,
`mp_listar_links_pagamento`) funcionando, e o `$ACOES_NIVEL_MINIMO`
combinado bloqueando corretamente usuário comum nas ações admin das
duas branches (`rewards_creditar_cashback`, `mp_criar_pagamento_pix`).
Tudo OK — nenhuma regressão encontrada no merge em si.

## 2026-08-23 — Preparo de deploy: `starspolaris.com/3.0/`, pasta separada da raiz

Pedido: subir o `3.0-core-ecossistema` numa pasta separada
(`starspolaris.com/3.0/`) sem tocar na raiz (v2.5.0 continua intocado e
no ar). Não achei o `LEIA-ANTES-DE-SUBIR.txt` nem o precedente do `/v2/`
mencionados — busquei histórico completo (todas as branches) dos 4
repositórios desta conta (`Polaris-backend-v2`, `Polaris-backend`,
`Stars-Polaris`, `Polaris-live-location`) por esse nome de arquivo e por
frases como "antes de subir"/"checklist de deploy" — nenhum resultado.
Deve ter sido entregue direto numa sessão anterior, fora do controle de
versão. Segui de primeiros princípios, com o mesmo cuidado — arquivo
novo (`LEIA-ANTES-DE-SUBIR.txt`) entregue junto desta vez, pra não se
perder de novo.

**Caminho absoluto vs. relativo — a decisão central**: em vez de
hardcodar `/3.0/` em cada URL (frágil — funcionaria só nessa pasta
específica, quebraria de novo na próxima), troquei todo caminho que
começava com `/` por um caminho RELATIVO. Um caminho relativo resolve
sozinho pra raiz OU pra `/3.0/`, dependendo de onde a página/script está
rodando de verdade — não precisa saber qual dos dois é, nem precisa ser
editado de novo se um dia virar `/3.1/` ou substituir a raiz de vez.

**O que mudou:**
- `index-integrado.html`: `POLARIS_API_URL` (era absoluto com domínio
  fixo) virou `"api/core/router.php"` (relativo). Ícones, manifest,
  vídeos, mascote, registro do Service Worker — todos os 14 caminhos que
  começavam com `/` perderam a barra inicial.
- `manifest.json`: `start_url` e os 2 ícones viraram relativos (`.` e
  `icone-*.png` sem barra) — por spec do PWA, resolvem relativos à
  própria URL do manifest, então funcionam nos dois deploys sem
  duplicar o arquivo.
- `sw.js`: a lista de precache (só os 2 ícones) agora é calculada a
  partir de `self.location` em vez de fixa em `/icone-*.png` — sem
  isso, o precache simplesmente não encontraria os ícones certos
  rodando de dentro de `/3.0/` (falha silenciosa, não quebraria nada,
  só perderia o cache offline).
- `api/core/router.php`: a URL do `polaris.php` que ele encaminha
  requisição pra (`POLARIS_CORE_BACKEND_AI_URL`) agora é calculada a
  partir do próprio `SCRIPT_NAME` da requisição (tira o sufixo
  `/api/core/router.php` do caminho atual, sobra a base — vazio na
  raiz, `/3.0` dentro da pasta de teste) em vez de fixa em `/api/`. Além
  disso, a chamada interna do router pro `polaris.php` agora manda
  `X-Forwarded-Proto: https` sempre — achado durante o teste: sem isso,
  um cenário de hospedagem atrás de proxy/CDN que termina TLS antes do
  PHP faria o `polaris.php` recusar a chamada interna do próprio router
  com "HTTPS obrigatório".
- `api/core/identidade.php`: `polaris_core_secrets_dir()` ganhou um 4º
  candidato (4 níveis acima) pro caso de pasta separada — a lista virou
  [3 acima (raiz, confirmado), 4 acima (`/3.0/`), 2 acima, 1 acima
  (rede de segurança)].
- `polaris.php`, `conectores.php`, `cadastro.php`: o `require_once` do
  `config.php` (que antes só tentava UM caminho fixo, sem fallback
  nenhum) virou um resolvedor com 2 candidatos (o de sempre + um nível a
  mais), mesmo padrão de `identidade.php`. Cada arquivo ganhou uma
  constante (`POLARIS_SECRETS_DIR`/`POLARIS_SECRETS_DIR_CADASTRO`) com a
  pasta já resolvida, reaproveitada nas dezenas de outras constantes de
  arquivo que cada um desses 3 arquivos já tinha — sem isso, só o
  `config.php` teria funcionado em `/3.0/`, e cada JSON/log/arquivo
  criptografado individual (auditoria, saldos, memória, pontos,
  indicações, etc.) continuaria quebrado.

**Por que mexer em `polaris.php`/`conectores.php`, depois de uma sessão
inteira evitando isso**: é puramente resiliência de caminho, sem tocar
em nenhuma lógica de negócio — o primeiro candidato testado em cada
resolvedor é EXATAMENTE o caminho fixo de sempre, então o deploy que já
está no ar na raiz não muda de comportamento em nenhum cenário (e nem
seria afetado de qualquer forma, já que v2.5.0 é um deploy congelado,
não atualizado por push nenhum). O que forçou a mudança é que o valor
antigo é fixo SEM fallback nenhum — incompatível com uma segunda
profundidade de deploy por definição, não dava pra contornar de fora.

**Testado** (infra local desta sessão — MariaDB + PHP embutido,
removida ao final): simulei a estrutura real do servidor
(`home2/serg6465/starspolaris.com/3.0/...` com `polaris-secrets/` na
posição real, fora do `public_html`) e rodei os 5 módulos com backend
direto nela — `polaris.php` e `router.php` respondendo corretamente
dentro de `/3.0/`; proxy completo do router pro `polaris.php` de dentro
de `/3.0/` (não o da raiz) confirmado ponta a ponta; `cadastro.php`
funcionando em `/3.0/`; `manifest.json`/ícone/`sw.js` servidos e
corretos dentro de `/3.0/`. Repeti a mesma bateria na profundidade
original (raiz) depois — mesmo resultado de sempre, zero regressão.

**Fora do escopo desta rodada, de propósito**: `guias/*.html` (31
páginas de ajuda estática), `termos/`, `planos.html` continuam com
alguns links absolutos apontando pra raiz — decisão consciente, são
conteúdo estático/institucional idêntico nas duas versões, não fazia
sentido duplicar; o efeito prático é só que clicar num desses links de
dentro de `/3.0/` leva pra fora do ambiente de teste, de volta pra raiz
(sem quebrar nada, só sai do teste). `checkout_self_service.php`,
`fases.php`, `backup.php`, `migrate-criptografar-mensagens.php` também
não entraram — fora do critério de teste pedido (seletor + 5 módulos).

**Critério de pronto:**
- [x] Caminhos/URLs internas ajustados pra funcionar em `/3.0/` sem
  quebrar a raiz — testado nos dois níveis
- [x] `polaris-secrets/` compartilhado confirmado — nenhuma credencial
  duplicada, resolução de caminho só aponta pro mesmo diretório real
- [x] Banco `serg6465_Polaris` compartilhado — nenhuma mudança de
  código necessária (config.php já é o mesmo arquivo pros dois
  deploys); tabelas do Core continuam aditivas (Fase 1)
- [x] Rota de teste validada localmente: seletor de módulo lista os 6
  módulos, Bank ainda 501, AI/Store/Security/Pay/Rewards respondendo de
  verdade
- [ ] Upload físico pro servidor — fora do alcance desta sessão (sem
  acesso SSH/cPanel); `LEIA-ANTES-DE-SUBIR.txt` cobre o passo a passo
  pra quem for fazer isso

## 2026-10-25 — Rede social interna: Feed/Stories, Amigos e Chat privado

Pedido do dono: área de postar fotos/status/stories com interação, pedido
de amizade com aceite, e chat privado entre amigos. Ele também pediu uma
área de namoro tipo Tinder — **separada de propósito e fora desta
rodada**: o mesmo login já tem conta de criança
(`$currentUserIsCrianca`), e misturar isso com namoro é risco que vira
processo. Fica esperando parecer jurídico antes de qualquer linha de
código.

**Por que tabela nova e não `polaris-secrets/*.json`**: feed, curtida,
comentário, amizade e mensagem crescem sem teto natural e pedem
busca/paginação — o mesmo raciocínio que já pôs `conversas`/`mensagens`
no MySQL em vez de arquivo. 5 tabelas aditivas em `schema.sql`
(`publicacoes`, `curtidas`, `comentarios`, `amizades`,
`mensagens_privadas`), sem FK pra `usuarios` (ela é um espelho que só
ganha linha ao passar pelo Core router — uma FK contra ela quebraria
pra quem nunca passou por lá).

**8 ações de escrita + 3 de leitura** em `polaris.php` (dispatch por
`$body['acao']`, mesmo padrão do resto do arquivo): `post_criar`,
`story_criar`, `curtida_alternar`, `comentario_criar`, `feed_listar`,
`amigo_solicitar`, `amigo_aceitar`, `amigo_recusar`, `amigos_listar`,
`chat_privado_mandar_mensagem`, `chat_privado_historico`. Todas as 11
recusam de cara se `$currentUserIsCrianca` — a conta de criança nem vê
essas telas no app, leitura incluída, não só escrita.

**Decisão de arquitetura — transporte do chat: polling, não tempo
real.** O serviço de chamadas (`nest-chamadas`) já resolve presença e
autenticação por token e seria o caminho natural pra mensagem
instantânea, mas ligar WebSocket ali, fazer um histórico que é SQL (não
JSON) falar com um serviço Node separado, e manter os dois consistentes
é trabalho de outra frente — não deste backend sozinho, e não cabia
decidir sozinho sem medir o custo real disso. `chat_privado_historico`
é uma `SELECT` indexada por `chat_id`, barata de chamar a cada poucos
segundos por polling, e funciona em qualquer hospedagem compartilhada
sem porta persistente aberta. Migrar pra tempo real via `nest-chamadas`
depois é aditivo: o schema não muda, só o transporte.

**Regras de propósito, não falha:**
- `*_slug` nunca vem do corpo da requisição — sempre de
  `$currentUserSlug` (o token). Mesma falha que o relatório achou no
  Mart da 3.0 com preço vindo da tela (R10); aqui deixaria
  postar/curtir/comentar/mandar mensagem em nome de outra pessoa.
  Testado mandando um `autor_slug` falso no corpo de um comentário — o
  autor gravado continua sendo o dono do token.
- Pedido de amizade **com aceite**, nunca "seguir" direto — ninguém vira
  contato do outro sem o outro saber e concordar.
- Pedido mútuo (as duas pessoas pedem uma pra outra, antes de qualquer
  aceite) fecha a amizade na hora, sem clique extra — é a aplicação,
  não o banco, que decide isso (duas linhas na tabela, uma por sentido).
- Story = linha com `expira_em` preenchido (24h); post normal nunca
  expira. Os dois tipos vivem na mesma tabela, o feed filtra por esse
  campo; sem job de limpeza no MVP.
- Curtir/descurtir é a mesma ação (`curtida_alternar`): insere ou apaga
  a linha, sem campo "ativo".
- Curtir e comentar exigem ser o autor ou amigo aceito do autor — a
  mesma regra de visibilidade do feed, aplicada também à interação.

**Testado** (MariaDB descartável desta sessão, aplicado o `schema.sql`
real, removido ao final — `tests/rede_social_test.sh`, 47 checks, 0
falhas; suíte inteira com ele incluído: 72 suítes, 0 falhas):
bloqueio de conta de criança nas 11 ações; post e story criados;
visibilidade do feed (dono vê, estranho não vê, amigo recém-aceito
passa a ver); pedido de amizade com aceite, pedido duplicado recusado,
pedido mútuo fecha na hora, recusar e tentar de novo depois; curtir e
descurtir (contagem exata nos dois sentidos), estranho não pode curtir
nem comentar; autoria do comentário sempre do token, nunca do corpo;
story vencida some do feed, post comum continua; chat só entre amigos,
mesmo `chat_id` nos dois sentidos, histórico na ordem certa, marca como
lida só a mensagem do outro. Fiz também uma checagem de mutação: desliguei
de propósito o bloqueio de criança e confirmei que os 11 checks
correspondentes realmente acusam a falha, antes de devolver o código —
prova de que o teste tem dente, não só decora.

CI (`tests.yml`) ganhou um serviço MySQL (`mysql:8.0`, efêmero, só
nesta Action) e um passo que aplica o `schema.sql` real nele antes de
rodar as suítes — era a única suíte que precisava de banco; o
comentário que dizia "a suíte não precisa de banco" foi corrigido pra
não mentir.

**Fora do escopo desta rodada, de propósito:**
- Tela/frontend — nada disso tem componente no app ainda; é backend
  puro, pensado pra ser consumido por uma tela futura.
- Desfazer amizade (unfriend) depois de aceita — não foi pedido; hoje
  só dá pra chegar em "não amigos" recusando um pedido ainda pendente.
- Pedir amizade a uma conta de criança como destinatário não tem
  tratamento especial: a ação grava a linha normalmente, mas a conta de
  criança nunca vai ver o pedido (a tela de Amigos está bloqueada pra
  ela também), então o pedido fica inerte — não é brecha de segurança,
  é só um caminho sem efeito prático.
- Paginação de feed/comentários — hoje é teto fixo (100 publicações,
  2000 comentários por requisição), sem cursor. Pensado pro volume
  inicial, não pro ecossistema maduro.
- Área de namoro — fora de propósito, como já dito acima.

**Critério de pronto:**
- [x] 5 tabelas em `schema.sql`, aditivas, testadas com o arquivo real
- [x] 11 ações em `polaris.php`, todas bloqueando conta de criança
- [x] Decisão de transporte do chat tomada e documentada (polling agora,
  `nest-chamadas` depois)
- [x] Suíte nova com teste que falha de propósito (checagem de mutação)
  e passa depois — 47 checks
- [x] Suíte inteira (72) sem falha, com a nova incluída
- [x] CI ajustado (serviço MySQL + schema aplicado) pra não quebrar o
  pipeline
- [ ] Tela/frontend — não entrou nesta rodada
- [ ] Aplicar na hospedagem — depende do acesso ao cPanel, ainda não
  liberado

## 2026-10-26 — Rede social: as 3 telas reais (fecha a pendência de 25/10)

Pedido do dono: "Agora me traga ilustração e imagens válidas para cada tela
nova, quero exemplos para escolher as versões certas me traga 3 opções pra
ver quais entra." Montei um Artifact de design (3×3 — Feed, Amigos e Chat
privado, 3 opções cada) com dado real da bancada de teste, não lorem. O
dono respondeu "Faz todas as A": Feed em carrossel clássico (bolhas de
story + cards de post), Amigos em abas (Amigos/Recebidos/Enviados/
Adicionar), Chat como lista de conversas com fio por amigo.

**Backend ganhou 2 ações pra sustentar a Opção A sem tela falsa** (regra
do dono: "não aceito nenhuma tela falsa" — se a tela precisa de um dado
que o backend não dá, o backend ganha uma ação nova, não um mock):

- `amigos_pessoas_disponiveis` — lista todo mundo (exceto você mesmo) com
  a `relacao` com cada um (`nenhuma | amigo | pendente_enviado |
  pendente_recebido`), pra alimentar a aba "Adicionar". **Decisão própria,
  não pedida**: contas de criança saem dessa lista pra todo mundo — ela já
  não abre a tela de Amigos (bloqueio de conta de criança, 25/10), mas sem
  este filtro continuaria aparecendo no diretório de QUALQUER adulto pedir
  amizade a ela. Mesma lógica de proteção de menor já aplicada em outros
  pontos do app.
- `chats_listar` — uma linha por amigo com conversa (amigo sem histórico
  não aparece — "lista de conversas", não "lista de amigos"), com a
  última mensagem, quem mandou por último e a contagem de não lidas.
  Calculada em cima das tabelas que já existiam (`amizades` +
  `mensagens_privadas`); nenhuma tabela nova.

As duas entraram no bloqueio de conta de criança (agora 13 ações, não
11) e em `tests/rede_social_test.sh` (62 checks, 0 falhas — os 15 novos
cobrem lista de conversas filtrada e a relação certa de cada pessoa,
sem criança).

**Frontend** — 3 componentes novos em `index-integrado.html`
(`FeedView`, `AmigosView`, `ChatPrivadoView`, mais um `ChatPrivadoThread`
interno pro fio de mensagens), ligados aos 13 endpoints reais. Grupo de
menu novo ("Comunidade", não-admin — conta de criança abre normal, erro
aparece na primeira chamada, mesmo padrão de "Conectores pessoais").
Reusei o que já existia em vez de inventar: `AvatarPessoa` com inicial +
cor estável por nome, `estiloBotaoPrincipal`/`estiloBalao` nos botões de
destaque e nas bolhas de chat (o chat privado é o terceiro lugar a usar
o mesmo balão, não um quarto estilo).

**O que NÃO entrou, de propósito:**
- Cancelar pedido enviado — não existe ação de backend pra isso; a aba
  "Enviados" é só leitura ("aguardando resposta"). Inventar um botão sem
  ação por trás seria a tela falsa que o dono proibiu.
- Upload de mídia de verdade — post/story aceitam um campo de link
  (`midia_url`), não escolha de arquivo do aparelho.
- Paginação de feed/chat — mesmo teto fixo do backend (25/10), sem
  cursor na tela.

**Testado** (mesma bancada MariaDB descartável desta sessão):
- `tests/tela_backend_test.sh` — 65 checks, 0 falhas. Confirma o
  contrato nos dois sentidos: as 13 ações da rede social saíram de
  `acoes-sem-tela.txt` (agora todas têm tela) e nenhuma ação nova ficou
  órfã.
- `tests/rede_social_test.sh` — 62 checks, 0 falhas.
- Suíte inteira (`tests/run_all.sh`) — 73 suítes, 0 falhas. A primeira
  rodada acusou 7 (mono acima do teto, 3 `fontSize` literais, ícone com
  largura literal, um botão de destaque escrito à mão, `estiloBalao`
  usado em 3 lugares contra o "2" fixo do teste, tela sem entrada no
  mapa de título, grupo "Comunidade" sem passo no tour) — todas por
  código novo não seguir uma régua já existente, corrigidas uma a uma
  (nenhuma suíte foi afrouxada; `mono_disciplina_test.sh` subiu o teto de
  477 pra 486 com o porquê documentado, igual às subidas anteriores, e
  `balao_mensagem_test.sh` subiu de "2" pra "3" pelo mesmo motivo).
- `ferramentas/varredura.sh` — OK, nenhuma falha.

**Critério de pronto:**
- [x] 3 telas reais (Feed, Amigos, Chat privado), ligadas às 13 ações
- [x] 2 ações novas de backend, ambas no bloqueio de conta de criança
- [x] Decisão de exclusão de criança do diretório de amigos, documentada
- [x] `tests/rede_social_test.sh` crescido (47 → 62 checks) e
  `tests/tela_backend_test.sh` confirmando o contrato nos dois sentidos
- [x] Suíte inteira (73) e varredura sem falha
- [ ] Aplicar na hospedagem — ainda depende do acesso ao cPanel

## 2026-10-26 — Rede social: cancelar pedido + upload real de mídia

Pedido do dono de volta, direto: "Quero a função de cancelar, e tem que
fazer upload real." As duas lacunas que a rodada anterior deixou de
propósito (sem inventar um botão sem função por trás, sem link colado
fingindo upload) — agora resolvidas.

**Cancelar pedido enviado** — ação nova `amigo_cancelar`. Apaga a linha
pendente (não marca "cancelada": a UNIQUE KEY do par solicitante/
destinatário faz um pedido novo depois do cancelamento cair no mesmo
INSERT normal de sempre, sem precisar reabrir estado nenhum). Só
cancela o PRÓPRIO pedido — tentar cancelar o pedido de outra pessoa (ex:
Bruno tentando cancelar o que a Elis mandou pra ele) dá o mesmo erro de
"não há pedido seu esperando resposta". Entrou no bloqueio de conta de
criança (14 ações agora). Botão "Cancelar" na aba Enviados e no mesmo
lugar da aba Adicionar (onde já aparecia "pedido enviado" sem ação
nenhuma atrás).

**Upload real de foto/vídeo** — post_criar e story_criar agora aceitam
`midia_base64` (data URI), decodificado e salvo em arquivo de verdade
em `/midias-sociais/`, igual ao que `salvar_meu_perfil` já faz pro
avatar — com uma diferença de propósito: a extensão do arquivo sai de
uma LISTA BRANCA (jpg/png/gif/webp/mp4/webm/mov/ogv), não do que vier
depois de "image/" no cabeçalho do data URI. O cabeçalho é texto que o
CLIENTE escreve — sem lista branca, `data:image/php;base64,...`
passaria pelo "é image/algo" e viraria um `.php` dentro de uma pasta
pública. A pasta também ganha `.htaccess` próprio desligando execução
de PHP nela, cinto e suspensório.

**Achado no caminho, não tocado**: o teto que eu ia copiar do
`upload_arquivo_pessoal` (20MB) já é inatingível na prática — todo
corpo de requisição passa por `polaris_ler_corpo_seguro()`, que corta
em 15MB (`POLARIS_MAX_REQUEST_BYTES`) antes de qualquer ação rodar, e
20MB em base64 pesa ~26,7MB. Isso é alguma coisa de antes desta rodada,
não desta mudança — mencionado aqui, não corrigido, porque conserto de
limite global é estrutura compartilhada por toda a API e não foi
pedido. O teto da mídia social saiu de 20MB (primeira tentativa) pra
**10MB**, que é o que realmente cabe com margem dentro dos 15MB globais.

Tela: o composer do Feed troca o campo de link por um seletor de
arquivo de verdade (mesmo padrão de FileReader que o chat e "Meus
arquivos" já usam), com pré-visualização e botão de remover antes de
publicar. Post, story e a pré-visualização da story agora decidem entre
`<img>` e `<video>` pela extensão da URL salva (`polarisEhVideoUrl`),
num componente só (`MidiaPublicacao`) reusado nos dois lugares que
desenham mídia.

**Testado** (mesma bancada MariaDB descartável): `amigo_cancelar` com
4 casos (cancela, cancela de novo sem ter o que cancelar, tenta
cancelar o pedido de outra pessoa, confirma que o par volta pra
"nenhuma"); upload com PNG 1×1 válido (confirma que vira arquivo real
em `/midias-sociais/`, não o link), data URI inválido, extensão fora da
lista branca (`image/php` com conteúdo `<?php ... ?>`, confirma que não
salva), arquivo maior que 10MB, e `story_criar` com o mesmo caminho. O
bloco de upload roda com a Elis, não a Ana: o limitador de 20
requisições/60s por pessoa (`polaris_checar_rate_limit`) já estava
quase no teto só com o resto da suíte usando a Ana, e rodar mais 6
chamadas nela ali virava 429 ("Muitas requisições") em vez do que o
teste queria medir — achado rodando a suíte, corrigido redistribuindo
quem chama, não afrouxando o limitador.

`rede_social_test.sh`: 62 → 75 checks, 0 falhas. Suíte inteira: 73
suítes, 0 falhas. `varredura.sh`: sem falha.

**Critério de pronto:**
- [x] `amigo_cancelar` (backend + botão nas duas abas onde fazia falta)
- [x] Upload real (base64 → arquivo em `/midias-sociais/`), lista
  branca de extensão, pasta protegida contra execução de PHP
- [x] Feed mostra foto OU vídeo, nos dois lugares (post e story)
- [x] `rede_social_test.sh` cobrindo as 2 lacunas (75 checks)
- [x] Suíte inteira (73) e varredura sem falha
- [ ] Aplicar na hospedagem — ainda depende do acesso ao cPanel

## 2026-10-26 — Rede social: bloquear, denunciar, apagar, desfazer amizade

Pedido maior do dono, chegou por uma rotina agendada (outra sessão
revisou o que já tinha sido entregue, rodou a suíte de verdade — 75/75
— e levantou 4 itens críticos; o dono confirmou direto no chat:
"Sim pode fazer as 4"). Duas tabelas novas (`bloqueios`, `denuncias`)
e 8 ações novas em `polaris.php`.

**1. Bloquear usuário** — `usuario_bloquear`/`usuario_desbloquear`/
`usuario_bloqueados_listar`. Bloquear é mais forte que recusar ou
desfazer amizade: impede pedido novo nos dois sentidos mesmo que as
duas pessoas nunca tenham sido amigas (`polaris_rede_social_algum_
bloqueio`, nova função, chamada em `amigo_solicitar`, `curtida_
alternar` e `comentario_criar` com uma mensagem própria — "Não é
possível interagir/adicionar essa pessoa" — em vez do "só amigos"
genérico). `usuario_bloquear` também apaga qualquer amizade/pedido
pendente entre os dois, nos dois sentidos. `amigos_pessoas_disponiveis`
não lista mais quem bloqueou ou foi bloqueado. Desbloquear NÃO devolve
a amizade — só tira a trava pra um pedido novo poder ser feito.

**2. Denunciar conteúdo/perfil** — `denunciar_conteudo`, tipo_alvo em
`publicacao|comentario|mensagem|pessoa`. Guarda a denúncia de forma
confiável; **sem painel de moderação** nesta rodada, de propósito —
fica pra quando a Central Master estiver pronta (pedido explícito do
dono, não é esquecimento).

**3. Apagar conteúdo próprio** — `post_apagar`/`comentario_apagar`/
`mensagem_apagar`. Post e comentário são DELETE de verdade (curtidas e
comentários têm FK ON DELETE CASCADE pra publicações). Mensagem é
SOFT delete — esvazia o texto, não apaga a linha — porque chats_listar
mostra "a última mensagem" e conta "não lidas" olhando linhas de
`mensagens_privadas`; apagar a linha faria a conversa parecer ter tido
menos trocas do que teve. Texto vazio nunca acontece por outro caminho
(`chat_privado_mandar_mensagem` já recusa mensagem vazia), então é um
sinal seguro de "apagada" sem precisar de coluna nova — `chat_privado_
historico` e `chats_listar` convertem pra "Mensagem apagada" na
resposta. A checagem de autoria em TODAS as três mora dentro do
próprio `DELETE`/`UPDATE` (`autor_slug = :eu` no WHERE), não num SELECT
antes — mesma regra de sempre (autor_slug nunca vem do corpo): ou a
linha é sua e muda, ou não é e `rowCount()` volta 0, sem brecha entre
"confirmei" e "apaguei".

**4. Desfazer amizade** — `amigo_desfazer`, diferente de `amigo_
cancelar` (que é só pra pedido ainda pendente). O histórico do chat
NÃO é apagado — continua intacto no banco, mas `chat_privado_mandar_
mensagem`, `chat_privado_historico`, `curtida_alternar` e `comentario_
criar` já chamam `polaris_rede_social_sao_amigos()` a cada requisição
(nunca um valor cacheado), então mandar mensagem nova e reabrir o
histórico antigo ficam bloqueados pelo MESMO código que já trata
"nunca foram amigos" — **nenhuma checagem nova precisou entrar nessas
quatro ações**. Virarem amigos de novo depois destrava tudo de volta,
histórico incluído.

**Tela**: Feed ganhou "⋯" por publicação (Apagar/Denunciar) e por
comentário (✕ pra apagar o próprio, "denunciar" pros outros). Amigos
ganhou uma 5ª aba ("Bloqueados") e "⋯" nas abas Amigos/Adicionar
(Bloquear, Desfazer amizade, Denunciar pessoa). Chat privado ganhou
"⋯" por mensagem (Apagar na própria, Denunciar na do outro) e exibe
"Mensagem apagada" em itálico. Componentes novos reusados nos três
lugares: `MenuAcoes` (o "⋯") e `DenunciarForm` (textarea de motivo +
enviar).

**Achado no caminho, rodando a suíte pela primeira vez com tudo
junto**: o limitador de 20 requisições/60s por pessoa (`polaris_
checar_rate_limit`) — já conhecido da rodada do upload — voltou a
aparecer, maior. Ana e Bruno já estavam perto do teto só com o resto
da suíte; as seções novas (bloquear, apagar post/comentário/mensagem,
desfazer amizade) somavam quase 30 chamadas por pessoa sozinhas. Em
vez de afrouxar o limitador (trava de segurança compartilhada, fora do
escopo pedido), a correção foi dar à suíte pessoas frescas pra essas
seções — Gustavo, Helena e Isabel — e dividir em dois o loop "22 ações
bloqueadas pra criança" entre duas contas de criança (Joãozinho e
Mariazinha), que sozinho também furava o mesmo teto.

**Testado** (mesma bancada MariaDB descartável, com checagem de
mutação nas duas checagens novas mais sensíveis — confirmado que
desligar o bloqueio em `amigo_solicitar`, ou trocar o `WHERE ... AND
autor_slug = :eu` de `post_apagar` por algo que sempre é verdade, faz
os checks correspondentes falharem de verdade, antes de devolver o
código original): `rede_social_test.sh` 75 → 125 checks, 0 falhas.
Suíte inteira: 73 suítes, 0 falhas. `varredura.sh`: sem falha.

**Critério de pronto:**
- [x] `bloqueios`/`denuncias` em `schema.sql`, aditivas
- [x] 8 ações novas, todas no bloqueio de conta de criança (22 ações
  agora, divididas em 2 contas de criança na suíte)
- [x] Bloqueio fecha pedido novo nos dois sentidos + some do diretório
- [x] Denúncia guardada de forma confiável, sem painel (fora de escopo
  de propósito)
- [x] Apagar com checagem de autoria dentro do próprio DELETE/UPDATE
- [x] Desfazer amizade sem checagem nova em chat/curtida/comentário
  (reusa `sao_amigos()` que já existia)
- [x] Teste de mutação nas 2 checagens novas mais sensíveis
- [x] Tela: "⋯" no Feed/Amigos/Chat, aba Bloqueados, formulário de
  denúncia reusado nos 3 lugares
- [x] Suíte inteira (73) e varredura sem falha
- [ ] Aplicar na hospedagem — ainda depende do acesso ao cPanel

## 2026-10-26 — Chat: mídia + visualização única (estilo WhatsApp) + notificações reais

Pedido do dono, confirmado direto no chat ("Sim é aplicar") depois de
ver as duas propostas relayed por uma rotina agendada. Duas frentes na
mesma rodada, de propósito: a notificação de "mensagem nova" anuncia
uma mídia de visualização única sem revelar o conteúdo dela — é o
mesmo princípio dos dois lados.

**1. Mídia no chat privado** — `chat_privado_mandar_mensagem` passou a
aceitar `midia_base64`, reusando `polaris_rede_social_salvar_midia()`
sem nenhum mecanismo de upload novo (mesma whitelist de extensão,
mesma pasta protegida por `.htaccess`). 5 colunas novas em
`mensagens_privadas` (`midia_url`, `midia_tipo`, `visualizacao_unica`,
`midia_consumida_em`, `apagada`), todas com `ALTER TABLE ... ADD
COLUMN IF NOT EXISTS` além do `CREATE TABLE IF NOT EXISTS` — primeira
vez que uma tabela JÁ existente ganha coluna nesta suíte, então
schema.sql precisa dos dois caminhos pra continuar seguro de reaplicar
tanto em banco novo quanto no já implantado.

**2. Visualização única** — a decisão mais sensível da rodada: **o
REMETENTE nunca vê a própria mídia de novo, nem antes do destinatário
abrir** ("nem o remetente guarda cópia visível depois", pedido
explícito do dono). `chat_privado_historico` nunca inclui `midia_url`
pra quem é o autor da mensagem, em nenhum momento — não é uma janela
de tempo que expira, é uma regra que nunca libera pro autor, ponto.
Pro destinatário, a URL vem exatamente UMA vez: no primeiro
`chat_privado_historico` que ele chamar depois do envio, o próprio ato
de ler já consome (mesmo UPDATE que marca "lida", lógica adicional) —
apaga o arquivo físico de verdade (`polaris_rede_social_apagar_
arquivo_midia`, não só um campo no banco) e zera `midia_url`. Dali pra
frente, os dois lados só veem "visualizada: true/false" — nunca o
conteúdo. `apagada` substituiu o sentinel antigo `texto === ''`: com
mídia sem legenda, texto vazio virou um estado legítimo que não é
"apagada" nenhuma.

**3. Notificação de verdade** — tabela nova `notificacoes_sociais`
(MySQL, não o `NOTIFICACOES_FILE` em JSON do resto do monólito — a
rede social já está inteira no MySQL, e contagem de não-lidas por
pessoa pede índice, não reescrita de arquivo a cada curtida). Cobre
pedido de amizade, aceite, curtida (só ao curtir, nunca ao descurtir
nem ao curtir o próprio post), comentário e mensagem nova — 5 pontos
de chamada em `polaris_rede_social_notificar()`. Guarda só `tipo`/
`ator_slug`/`alvo_id`, **nunca o texto** do post/comentário/mensagem:
é o que deixa "mensagem nova" anunciar uma mídia de visualização única
sem vazar o conteúdo por um caminho que não passa pela regra do item
2. Ações novas: `notificacoes_sociais_listar` (com contagem de não
lidas) e `notificacoes_sociais_marcar_lida` (uma por `notificacao_id`,
ou todas de uma vez sem o campo).

**Dois bugs reais achados rodando a suíte, não hipotéticos:**
- `comentario_criar` e `chat_privado_mandar_mensagem` chamavam
  `lastInsertId()` DEPOIS de `polaris_rede_social_notificar()` — e
  notificar() faz outro INSERT (em `notificacoes_sociais`) na MESMA
  conexão PDO, então `lastInsertId()` voltava o id da NOTIFICAÇÃO, não
  do comentário/mensagem que acabou de ser criado. Pego porque o teste
  tentava apagar o próprio comentário/mensagem usando o id errado e
  recebia "não é seu". Os dois pontos passaram a ler o id ANTES de
  chamar notificar().
- A limpeza do banco entre rodadas da suíte (linha 1 do script) nunca
  zerava `notificacoes_sociais`/`bloqueios`/`denuncias` — rodar a
  suíte mais de uma vez sem reiniciar o banco somava o lixo de
  notificação de uma rodada com a contagem de "não lidas" da próxima
  (achado com "esperado=1 obtido=9"). As 3 tabelas entraram na
  limpeza.

Mais um ajuste no próprio teste (não no backend): a checagem "o
arquivo existe antes de ser consumido" pegava a URL da MESMA resposta
que já tinha consumido a mídia (ler o histórico É o que consome) —
sempre dava 404. Corrigido pra espiar a coluna direto no banco ANTES
da leitura que consome, mesmo truque já usado mais abaixo no próprio
arquivo pra apagar-com-mídia-não-vista.

**Tela**: `ChatPrivadoThread` ganhou anexar foto/vídeo (mesmo padrão
de FileReader→data URI do Feed, mesmo teto de 10MB checado no
cliente) e o checkbox "👁 Visualização única" só quando há mídia
anexada. Mensagens com mídia aberta mostram a imagem/vídeo de
verdade; mídia de visualização única fechada (vista ou não) e
qualquer legenda dela entram NO MESMO balão — de propósito, pra não
duplicar `estiloBalao()` num segundo balão por mensagem (regra que o
`balao_mensagem_test.sh` já cobrava pros outros 3 lugares). Entrada
nova no menu Comunidade — "Notificações da comunidade" — com tela
própria (`NotificacoesSociaisView`): lista com ícone por tipo, ponto
de não-lida, marcar uma ou todas. Decisão de escopo: não coloquei
contador de não-lidas num badge ao vivo no menu genérico de
configurações (ele é renderizado em 2-3 lugares diferentes, incluindo
a paleta de comando — mexer lá por uma única tela é risco maior que o
ganho); o contador aparece dentro da própria tela de notificações.

**Testado** (mesma bancada MariaDB descartável; mutação confirmada na
checagem mais sensível — forçar `$ehDestinatario = true` faz o
REMETENTE receber a própria mídia de visualização única, e o teste
pega isso; e tirar uma ação da lista de bloqueio de criança faz o
teste de bloqueio infantil falhar — os dois restaurados depois,
suíte verde de novo): `rede_social_test.sh` 125 → 159 checks, 0
falhas, confirmado determinístico em 2 execuções seguidas. Suíte
inteira: 73 suítes, 0 falhas. `varredura.sh`: sem falha.

**Critério de pronto:**
- [x] Mídia no chat reusando `polaris_rede_social_salvar_midia()`,
  sem mecanismo de upload novo
- [x] Remetente nunca vê a própria mídia de visualização única, nem
  antes do destinatário abrir — mutação confirmada
- [x] Destinatário recebe a URL uma única vez; arquivo físico apagado
  de verdade na consumação (confirmado com HTTP 200→404, não só campo
  no banco)
- [x] `apagada` como coluna explícita, não mais sentinel de texto vazio
- [x] Notificação cobre pedido/aceite/curtida/comentário/mensagem,
  nunca o conteúdo
- [x] 2 ações novas no bloqueio de conta de criança
- [x] 2 bugs reais de `lastInsertId()` e 1 de limpeza de teste, achados
  e corrigidos rodando a suíte, não hipotéticos
- [x] Tela: anexar mídia + visualização única no chat, tela de
  notificações no menu Comunidade
- [x] Suíte inteira (73) e varredura sem falha
- [ ] Aplicar na hospedagem — ainda depende do acesso ao cPanel

## 2026-10-26 — Fechar a rodada da rede social: paginação, LGPD, taxa, compressão

Pedido do dono, relayed por rotina agendada depois do merge do PR #4
("Chat: mídia + visualização única + notificações") — confirmado direto
no chat ("Sim, pode fazer as 4") antes de qualquer código. Painel de
moderação continua de propósito fora do escopo: ainda depende da
Central Master ter backend real, não só desenho/protótipo.

**1. Paginação por cursor** — `feed_listar` e `notificacoes_sociais_
listar` paginam por `id` (AUTO_INCREMENT), nunca por OFFSET: OFFSET
relê e descarta todas as linhas anteriores a cada página (fica mais
lento conforme a tabela cresce) e fica instável se algo novo for
publicado entre duas páginas (desloca o que já tinha sido visto). `id`
cresce na mesma ordem de `criado_em` (toda linha nasce com `NOW()`,
nunca retroativa), então "id < cursor" basta. Página de 20
(`POLARIS_REDE_SOCIAL_PAGINA`), parâmetro `antes_de` na entrada,
`proximo_cursor` na saída (null quando não há mais). A contagem de
"não lidas" em `notificacoes_sociais_listar` NUNCA é cortada pelo
cursor — conta todas, não só as da página, senão o número no sino
mentiria. `chats_listar` NÃO ganhou paginação, de propósito: itera por
AMIGO (uma linha por amigo com conversa), não por mensagem — o
tamanho é limitado por quantos amigos a pessoa tem, não pelo volume de
troca. Tela: Feed e a tela de Notificações ganharam "Carregar mais".

**2. LGPD: exclusão de conta limpa a rede social** — estendido
`master_excluir_conta` (PASSO 3, já existia pra conversas/tarefas/
usuarios do Core). Regra de ouro: conteúdo que SÓ a pessoa excluída
tem (post próprio, curtida/comentário em post de outro, amizade,
bloqueio) é DELETE de verdade. Conteúdo que mora numa conversa ou
notificação de OUTRA pessoa que continua existindo é ANONIMIZADO em
vez de apagado — `autor_slug`/`ator_slug`/`denunciante_slug` vira o
sentinel `'conta-apagada'`, mas a LINHA fica — mesmo raciocínio que já
levou `mensagem_apagar` a ser soft delete: apagar a linha deixaria a
conversa do OUTRO lado com um buraco no meio. Mensagens que ela
mandou: reusa as MESMAS colunas de `mensagem_apagar` (`apagada`/
`texto`/`midia_url`), com o arquivo físico de qualquer mídia
(consumida ou não) apagado primeiro via `polaris_rede_social_apagar_
arquivo_midia()` — cobre explicitamente o caso apontado no pedido:
visualização única nunca vista também perde o arquivo. Denúncia é o
único registro que sobrevive INTACTO quando a pessoa excluída é o
ALVO (`tipo_alvo='pessoa'`) — é registro de moderação sobre conduta
passada (interesse legítimo), não conteúdo dela; só o `denunciante_
slug` é anonimizado, e só quando foi ELA quem denunciou.

**3. Limite de taxa por categoria** — reusa `polaris_checar_rate_
limit()`/`RATE_LIMIT_FILE` que já existia (aplicado globalmente, 20
req/60s por pessoa, a TODA ação), em vez de inventar mecanismo novo —
só muda a CHAVE: `"slug:categoria"` em vez de `"slug"`, pra um flood
de curtidas não gastar a cota de quem só quer postar. post_criar e
story_criar compartilham a categoria "publicar" (mesmo risco de
flood); 5/min. comentar: 15/min. curtir: 30/min (uso humano normal de
passar o dedo curtindo vários posts precisa de folga). pedir amizade:
10/min. Números bem mais generosos que o teto global (que já filtra
abuso pesado) — a ideia aqui é pegar flood automatizado numa ação
específica sem incomodar uso normal.

**4. Compressão de imagem no upload** — só JPEG, só se o GD estiver
disponível (feature detection: sem GD, upload continua funcionando,
só sem o corte de tamanho). PNG/WebP ficam de fora de propósito —
recodificar como JPEG apagaria transparência sem avisar. GIF fica de
fora — pode ser animado, e `imagecreatefromstring()` só lê o primeiro
quadro, "congelando" a animação sem avisar. Redimensiona pro teto de
1600px no lado maior, reencode em qualidade 82. Vídeo ficou de fora
desta rodada (documentado, não esquecido): o projeto já usa ffmpeg no
Play, mas recompressão de vídeo é pesada de CPU, risco real de timeout
em hospedagem compartilhada — fica pra próxima rodada se o dono pedir.

**Achado real rodando os testes, não hipotético**: a mutação do
limite de taxa (afrouxar o número e confirmar que o que antes falhava
passa a funcionar) falhava de forma INTERMITENTE, sem nenhuma mudança
de código — rastreado até `opcache.enable` (não `opcache.enable_cli`,
que estava corretamente desligado): o `php -S` da suíte roda como SAPI
`cli-server`, não `cli`, então é o `opcache.enable` geral (herdado do
php.ini do ambiente, ligado) que manda — e o `revalidate_freq` padrão
(2s) deixava passar bytecode velho quando a sequência mutação→cópia→
requisição acontecia mais rápido que isso, o que é exatamente o caso
de um teste de mutação. Corrigido subindo o servidor da suíte com
`-d opcache.enable=0` — elimina a classe inteira de flakiness pra
qualquer mutação futura neste arquivo, não só a desta rodada.

**Testado** (mesma bancada MariaDB descartável; mutação confirmada em
3 pontos — limite de taxa afrouxado, compressão desligada, e bloco de
limpeza LGPD comentado — os três restaurados depois, suíte verde de
novo): `rede_social_test.sh` 159 → 201 checks, 0 falhas, determinístico
em 2 execuções seguidas. Suíte inteira: 73 suítes, 0 falhas.
`varredura.sh`: sem falha.

**Critério de pronto:**
- [x] `feed_listar`/`notificacoes_sociais_listar` paginados por cursor,
  `chats_listar` documentadamente fora (bounded por amigos, não mensagens)
- [x] Exclusão de conta limpa as 8 tabelas da rede social — DELETE
  onde só ela tem a ver, ANONIMIZA onde preserva histórico de outro
- [x] Mídia de visualização única nunca vista também perde o arquivo
  físico na exclusão de conta
- [x] Limite de taxa por categoria reusando o mecanismo existente,
  não um novo
- [x] Compressão de imagem com feature detection (GD), sem quebrar
  ambiente sem a extensão
- [x] Bug real de opcache achado e corrigido (não hipotético)
- [x] Teste de mutação nos 3 pontos mais sensíveis desta rodada
- [x] Tela: "Carregar mais" no Feed e nas Notificações
- [x] Suíte inteira (73) e varredura sem falha
- [ ] Aplicar na hospedagem — ainda depende do acesso ao cPanel
