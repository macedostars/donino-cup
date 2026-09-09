# deploy-live-location/ — pacote pra subida manual

Ponte de autenticação + item de menu do Live Location no Polaris
(Padrão B: verificação em tempo real, sem token fixo). NÃO inclui
nenhuma alteração no serviço live-location em si (fora deste repo).

## Índice de arquivos

| Arquivo neste pacote | Vai para (no servidor) | Novo ou alterado |
|---|---|---|
| `public_html/api/polaris.php` | `public_html/api/polaris.php` | **Alterado** — arquivo real completo, já com o trecho novo do Live Location E com as 2 correções do painel "quem está online" (corrida de gravação + restrição Master-only, commits `b24eec9`/`699f224`) já incorporadas. Substitui o arquivo atual inteiro. |
| `public_html/api/config.php.example` | *(apenas referência — não sobe com este nome)* | Referência de preenchimento. Não é o `config.php` real. Copie a linha nova (`POLARIS_LIVE_LOCATION_URL`) pro `config.php` real do servidor, no mesmo bloco onde já está `POLARIS_JOGOS_URL`. |
| `public_html/index.html` | `public_html/index.html` | **Alterado — É ESTE que sobe, não o de baixo.** Build de produção (JSX pré-compilado, gerado por `scripts/compilar-producao.js`), já com o item de menu do Live Location E os 2 fixes do painel online juntos. É o arquivo que o servidor realmente serve como página inicial. |
| `public_html/index-integrado.html` | *(NÃO sobe — só referência/fonte)* | Fonte JSX equivalente ao `index.html` acima, útil só se for editar o código de novo. Subir este por engano no lugar do `index.html` já causou um retrabalho real nesta base (ver commit `e4ae1a1`) — o servidor usa `index.html` como documento padrão, este arquivo sozinho no ar não é servido. |
| `diagramas.txt` | *(não sobe — só referência)* | Novo — diagrama em texto de (a) onde o botão aparece no menu e (b) o fluxo de autenticação do Padrão B. |
| `diff-completo/polaris.php.diff` | *(não sobe — só referência, HISTÓRICO)* | Diff original do Live Location contra o polaris.php de 01/09, ANTES das correções do painel online de 03/09 — não reflete mais o estado atual de `public_html/api/polaris.php` deste pacote. Mantido só como registro de como a ponte Live Location foi introduzida. |
| `diff-completo/config-referencia-completo.php.diff` | *(não sobe — só referência)* | Novo — diff exato do que mudou no arquivo de referência de config. |
| `diff-completo/index-integrado.html.diff` | *(não sobe — só referência, HISTÓRICO)* | Mesma ressalva do `polaris.php.diff` acima — diff contra o estado de 01/09, anterior aos fixes do painel online. |

## Passo a passo pra subir

1. **config.php real** (o que já está no servidor, dentro de
   `polaris-secrets/` ou onde ele estiver hoje): abra e adicione, no
   mesmo bloco onde já existe `POLARIS_JOGOS_URL`, a linha:

   ```php
   define('POLARIS_LIVE_LOCATION_URL', 'https://SUA-URL-REAL-DO-LIVE-LOCATION/live-map.html');
   ```

   Troque `SUA-URL-REAL-DO-LIVE-LOCATION` pela URL real do serviço
   live-location já deployado (Railway/Render/etc), terminando em
   `/live-map.html` (mesmo padrão de `POLARIS_JOGOS_URL` terminar em
   `/jogos/`). Use `public_html/api/config.php.example` como
   referência de onde a linha entra — não copie o arquivo inteiro,
   só a linha nova, pra não perder nenhum valor real já configurado.

2. **`public_html/api/polaris.php`**: substitua o arquivo inteiro no
   servidor pelo `public_html/api/polaris.php` deste pacote.

3. **`public_html/index.html`**: substitua o arquivo inteiro no
   servidor pelo `public_html/index.html` deste pacote (o build
   compilado — **não** o `public_html/index-integrado.html`, que é só
   fonte de referência e não é servido pelo servidor sozinho).

4. **Garanta que cada pessoa que deve ver o Live Location tem a área
   `'live-location'`** na lista de áreas dela em `POLARIS_USERS`
   (dentro do config.php real) — sem isso, o item de menu não
   aparece pra ela, mesmo com os arquivos certos no ar (mesma regra
   de hoje para a área `'jogos'`).

5. Depois de subir, teste: entre no Painel Polaris com um usuário que
   tenha a área `live-location`, veja se o item aparece no menu, e
   clique — deve abrir o live-location numa aba nova com o token na
   URL.

## O que este pacote NÃO faz

- Não altera nada dentro do serviço live-location (fora deste repo).
  Ele continua usando `POLARIS_TOKENS_JSON` (cópia estática de token)
  até uma tarefa futura, separada, atualizar `server/index.js` dele
  pra chamar `live_location_verificar_acesso` — ver `diagramas.txt`,
  seção (B), passo 4.
- Não marca nada como "implantado" — isso só acontece quando o Sérgio
  confirmar que subiu e testou no servidor real.
