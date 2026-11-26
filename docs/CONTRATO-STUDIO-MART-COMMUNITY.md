# Contrato: Polaris ↔ Stars Polaris Visual Studio (vídeo de divulgação de produto)

Status: **lado do Polaris implementado** (`studio-mart.php`, ações em `polaris.php`, testes em `tests/studio_mart_test.php`). Falta: tela do botão no Mart, conexão da Community ao produto (seção 6) e o lado do Studio conferido contra este contrato. Os endpoints do Studio são propostos aqui; o código do
Studio está em `polaris-live-location/growth-network/visual-studio` e precisa ser conferido contra este contrato.

Escopo: um pedido de vídeo nasce num produto do **Mart**, é gerado no **Studio**, é aprovado por um **admin** no Polaris,
e pode ser publicado no **Mart** (ficha do produto) e na **Community** (publicação com botão de compra do mesmo produto).

---

## 1. Princípios

1. **O Polaris decide, o Studio executa.** Nenhuma geração começa sem pedido de um admin no Polaris.
2. **Nada vai ao ar sem aprovação humana.** Vídeo "pronto" não é vídeo publicado.
3. **Sem dado inventado.** Preço, prazo, desconto e resultado vêm só do cadastro do produto. Se não houver, o roteiro não os cita.
4. **Sem segredo em URL.** Credencial vai em cabeçalho. Ficha de usuário nunca sai do Polaris (ver `studio-ficha.php`).
5. **Idempotente.** Repetir um pedido com a mesma `idempotency_key` devolve o mesmo pedido.

---

## 2. Autenticação

| Sentido | Mecanismo |
|---|---|
| Polaris → Studio | `Authorization: Bearer <STUDIO_TOKEN_SERVICO>`. Token de serviço, guardado só no `config.php` do Polaris. Nunca é o token de um usuário. |
| Studio → Polaris (eventos) | `X-Studio-Assinatura: t=<unix>,v1=<hmac_sha256>`. HMAC sobre `t + "." + corpo_bruto`, com `STUDIO_SEGREDO_EVENTOS` (só no servidor). O Polaris recusa assinatura inválida ou com `t` com mais de 300 s. |
| Chaves de fornecedor (Veo, OpenAI, ElevenLabs) | Só no ambiente do Studio. Nunca passam pelo Polaris. |

Constantes novas no `config.php` do Polaris (valores só no servidor):
`STUDIO_URL`, `STUDIO_TOKEN_SERVICO`, `STUDIO_SEGREDO_EVENTOS`, `STUDIO_TETO_MENSAL_USD` (teto de custo de vídeo por mês).

---

## 3. Recursos do Studio (chamados pelo Polaris)

Base: `${STUDIO_URL}/api/integracao/v1`. Todas as respostas são JSON em UTF-8.

### 3.1 Criar pedido de vídeo

`POST /pedidos-video`

Cabeçalhos: `Authorization`, `Idempotency-Key: <uuid>`, `Content-Type: application/json`.

```json
{
  "origem": { "sistema": "polaris", "recurso": "mart", "produto_id": "curso-tatame-01", "pedido_por": "ana" },
  "marca": { "id": "marca-mart", "nome": "Polaris Mart", "tom_de_voz": "direto, sem exagero" },
  "produto": {
    "nome": "Curso de Tatame Básico",
    "descricao": "Curso em vídeo com 12 aulas.",
    "tipo": "interno",
    "preco": { "moeda": "USD", "valor": 97.00 },
    "prazo_entrega": null,
    "imagens": [
      { "url": "https://<polaris>/midias-community/tatame-1.jpg" },
      { "url": "https://<polaris>/midias-community/tatame-2.jpg" }
    ]
  },
  "video": {
    "formato": "9:16",
    "duracao_total_s": 16,
    "cenas": 2,
    "qualidade": "rascunho",
    "idioma": "pt-BR",
    "narracao": true
  },
  "destinos": ["mart", "community"],
  "orcamento": { "teto_usd": 2.00 }
}
```

Regras de validação (o Studio recusa com `validacao`):

| Campo | Regra |
|---|---|
| `origem.produto_id` | obrigatório, `^[a-zA-Z0-9_-]{1,64}$` |
| `produto.tipo` | `interno` ou `dropshipping`. `afiliado` é recusado |
| `produto.imagens` | de 1 a 3. Só `https://` ou o caminho `midias-community/` do Polaris |
| `video.formato` | `9:16` ou `16:9` |
| `video.duracao_total_s` | de 4 a 24. Cada cena vira um clipe de 4, 6 ou 8 s |
| `video.cenas` | de 1 a 3 |
| `video.qualidade` | `rascunho` ou `final` |
| `preco` | em dólar (USD), como no cadastro do Mart. Só aparece no roteiro se vier preenchido |
| `orcamento.teto_usd` | obrigatório. O Studio para antes de passar do teto |

Resposta `202 Accepted`:

```json
{
  "pedido_id": "vp_01J8Z...",
  "estado": "na_fila",
  "estimativa_usd": { "minima": 0.20, "provavel": 0.80, "maxima": 1.60 },
  "url_status": "/api/integracao/v1/pedidos-video/vp_01J8Z..."
}
```

Mesma `Idempotency-Key` com corpo diferente → `409 idempotencia_conflito`.

### 3.2 Consultar pedido

`GET /pedidos-video/{pedido_id}`

Estados:

| Estado | Significado |
|---|---|
| `na_fila` | aguardando o trabalhador |
| `roteiro` | o Roteirista está escrevendo |
| `bloqueado_regra` | a checagem de regras recusou (ex.: pessoa real identificável, número fora do cadastro). Campo `motivo` explica |
| `previa` | prévia com imagens gerada, aguardando decisão antes do vídeo caro |
| `gerando_video` | clipes em produção |
| `aguardando_aprovacao` | vídeo pronto, esperando o admin no Polaris |
| `aprovado` | admin aprovou (publicação ainda não feita) |
| `reprovado` | admin reprovou. Não gera de novo sem novo pedido |
| `erro` | falha. Campo `erro` com código |
| `cancelado` | cancelado pelo Polaris antes de gastar mais |

Resposta com vídeo:

```json
{
  "pedido_id": "vp_01J8Z...",
  "estado": "aguardando_aprovacao",
  "roteiro": { "titulo": "...", "cenas": [ { "n": 1, "texto_na_tela": "...", "narracao": "..." } ] },
  "direitos": { "status": "ok", "motivo": null },
  "versoes": [
    {
      "versao_id": "v1",
      "video_url": "https://studio.../v/vp_01J8Z.../v1.mp4",
      "miniatura_url": "https://studio.../v/vp_01J8Z.../v1.jpg",
      "duracao_s": 16,
      "formato": "9:16",
      "gerado_em": "2026-11-26T19:10:00Z",
      "custo_usd": 0.82,
      "fornecedor": { "video": "Veo 3.1", "narracao": "ElevenLabs" },
      "marca_dagua_ia": true
    }
  ],
  "atualizado_em": "2026-11-26T19:10:00Z"
}
```

`direitos.status` pode ser `ok`, `pendente` ou `bloqueado`. Só `ok` deixa o admin aprovar.

### 3.3 Decidir

`POST /pedidos-video/{pedido_id}/decisao`

```json
{ "decisao": "aprovar", "versao_id": "v1", "decidido_por": "ana" }
```

ou `{ "decisao": "reprovar", "motivo": "texto ilegível" }`, ou `{ "decisao": "nova_versao", "instrucao": "trocar a cena 2" }`.

- `aprovar` exige `direitos.status = ok` e `versao_id`.
- `nova_versao` consome o orçamento de novo; o Polaris confere o teto antes.

### 3.4 Cancelar

`POST /pedidos-video/{pedido_id}/cancelar`. Só funciona antes de `gerando_video` terminar; depois disso, o custo já está feito e o Studio informa.

### 3.5 Erros

Formato único:

```json
{ "erro": { "codigo": "validacao", "mensagem": "video.duracao_total_s deve estar entre 4 e 24", "campo": "video.duracao_total_s" } }
```

| Código | HTTP | Quando |
|---|---|---|
| `validacao` | 422 | campo fora da regra |
| `nao_autorizado` | 401 | token de serviço errado |
| `idempotencia_conflito` | 409 | mesma chave, corpo diferente |
| `teto_orcamento` | 402 | estimativa passa de `orcamento.teto_usd` |
| `sem_credencial_fornecedor` | 503 | fornecedor (Veo, ElevenLabs etc.) sem chave configurada |
| `bloqueado_regra` | 422 | recusado pela checagem de regras |
| `indisponivel` | 503 | Studio fora do ar; o Polaris tenta de novo com espera |

---

## 4. Eventos do Studio para o Polaris (webhook)

`POST https://<polaris>/api/polaris.php?acao=studio_video_evento`

Cabeçalhos: `X-Studio-Assinatura`, `Content-Type: application/json`.

```json
{
  "evento": "pedido.estado_mudou",
  "pedido_id": "vp_01J8Z...",
  "origem": { "recurso": "mart", "produto_id": "curso-tatame-01" },
  "estado": "aguardando_aprovacao",
  "versao_id": "v1",
  "emitido_em": "2026-11-26T19:10:00Z"
}
```

Eventos: `pedido.estado_mudou`, `pedido.custo_registrado`, `pedido.erro`.

O Polaris responde `200` com `{ "ok": true }` quando grava. Se não gravar, responde `5xx` e o Studio tenta de novo
(até 6 vezes, com espera crescente). Evento repetido não duplica nada: o Polaris guarda `pedido_id` + `estado`.

O Polaris **não confia só no webhook**: quando o admin abre a tela, ele consulta `GET /pedidos-video/{id}`.

---

## 5. Ações novas no Polaris

| Ação | Quem | O que faz |
|---|---|---|
| `mart_pedir_video` | admin | cria o pedido no Studio para um produto (`produto_id`), guarda o `pedido_id` no produto |
| `mart_video_status` | admin | lê o estado do pedido no Studio e devolve ao painel |
| `mart_video_decidir` | admin | aprovar, reprovar ou pedir nova versão. Só aprovação grava o vídeo no produto |
| `studio_video_evento` | Studio (assinado) | recebe os eventos da seção 4 |

### 5.1 Dados no produto do Mart

Campo novo em `produtos.json` (e no `growth-mart-extensao.json` para a parte de vídeos):

```json
"video_divulgacao": {
  "pedido_id": "vp_01J8Z...",
  "estado": "aprovado",
  "versao_id": "v1",
  "video_url": "https://studio.../v1.mp4",
  "miniatura_url": "https://studio.../v1.jpg",
  "duracao_s": 16,
  "formato": "9:16",
  "aprovado_por": "ana",
  "aprovado_em": "2026-11-26T19:40:00Z",
  "custo_usd": 0.82
}
```

Só aparece na vitrine se `estado = aprovado`. Os vídeos do fornecedor (CJ) continuam em `videos`, separados.

### 5.2 Orçamento

- Antes de pedir, o Polaris soma os custos do mês (`custo_usd` de todos os pedidos do mês) e compara com `STUDIO_TETO_MENSAL_USD`.
- Passou do teto: `mart_pedir_video` recusa com mensagem clara. Nada é enviado ao Studio.
- Cada custo registrado entra na auditoria, como as outras ações do Mart.

---

## 6. Community

A Community já recebe mídia por referência com origem `mart` ou `visual_studio`, desde que o URL seja `midias-community/`
ou `https://` (`growth/core.php`, por volta da linha 466). O vídeo aprovado entra por aí, sem reenvio.

### 6.1 Publicação de vídeo de produto

Usa o contrato de publicação que já existe, com um campo a mais:

```json
{
  "tipo": "video",
  "texto": "Curso de Tatame Básico. 12 aulas em vídeo.",
  "midias": [
    { "url": "https://studio.../v1.mp4", "tipo": "video", "origem": "visual_studio" }
  ],
  "produto": { "produto_id": "curso-tatame-01" },
  "visibilidade": "publico"
}
```

- `produto` é **proposto**: hoje a publicação não liga a um produto do Mart. Antes de implementar, é preciso confirmar
  como o botão "Comprar" da Community chega ao pedido (`cg_pedidos`) e se já existe esse vínculo.
- O texto da publicação passa pela mesma checagem de regras (preço só do cadastro).
- Publicar um vídeo gera a publicação; o admin precisa aprovar antes (mesma decisão da seção 3.3).

### 6.2 Venda pela Community

- O botão de compra usa o fluxo que já existe (`cg_pedidos`, reserva de estoque na mesma trava do Mart).
- Preço e estoque vêm sempre do produto, nunca do texto da publicação.

---

## 7. Fluxo completo

1. Admin abre o produto no Mart e toca em **Criar vídeo de divulgação**.
2. Polaris confere teto mensal e envia `POST /pedidos-video`.
3. Studio escreve o roteiro e checa regras. Se bloquear, mostra o motivo; nada é gerado.
4. Studio gera a prévia. Admin pode seguir ou cancelar.
5. Studio gera o vídeo. Webhook avisa `aguardando_aprovacao`.
6. Admin vê o vídeo no painel, aprova ou pede nova versão.
7. Aprovado: vídeo entra na ficha do produto (Mart).
8. Admin escolhe **publicar na Community**: cria a publicação com `origem: visual_studio`.

---

## 8. Testes que a implementação precisa passar

- Pedido sem admin → 403 no Polaris, sem chamada ao Studio.
- Assinatura do webhook errada ou `t` antigo → recusado.
- Idempotência: mesma chave, corpo igual → mesmo pedido; corpo diferente → 409.
- Produto `afiliado` → recusado antes de gerar qualquer coisa.
- Vídeo não aprovado → não aparece na vitrine nem na Community.
- Teto mensal atingido → nada é enviado ao Studio.
- Preço no roteiro diferente do cadastro → `bloqueado_regra`.
- Pedido pago na Community para produto com vídeo: estoque reservado na mesma trava do Mart.

---

## 9. Decisões (padrão mais simples e barato; quem administra muda quando quiser)

Regra geral: **quem administra o Polaris decide**. Abaixo está o padrão adotado. Cada item pode ser trocado por uma
configuração ou por um clique do administrador, sem mudar código.

| # | Decisão | Padrão adotado (mais simples e barato) | Quem muda e como |
|---|---|---|---|
| 1 | Quem pede vídeo | Só o administrador do Mart | Lista de papéis em configuração |
| 2 | Dropshipping na Community | Mesma aprovação de qualquer vídeo (admin aprova). Sem regra extra | Chave `exigir_aprovacao_extra_dropship` (desligada) |
| 3 | Onde fica o vídeo aprovado | Link para o arquivo no Studio (sem custo de armazenamento no Polaris) | Chave `copiar_video_aprovado` (desligada) |
| 4 | Teto mensal de custo de vídeo | US$ 10 por mês, valor inicial sugerido | Constante `STUDIO_TETO_MENSAL_USD` no `config.php` |
| 5 | Narração | Voz de catálogo gratuita (Edge TTS), sem clonagem e sem custo | Escolha na tela do pedido: gratuita ou paga (ElevenLabs) |
| 6 | Qualidade do vídeo | Rascunho por padrão (clipe de 8 s no Veo Lite, o mais barato). Final só se o administrador escolher | Campo `qualidade` no pedido |
| 7 | Prévia antes do vídeo | Sempre gera prévia com imagem (custo bem menor) antes de gastar com vídeo | Chave `previa_antes_do_video` (ligada) |

**Único ponto que só você sabe:** a chave do Veo (Gemini) está configurada no servidor de produção? Sem ela, o vídeo
não é gerado; a narração gratuita e a prévia funcionam mesmo assim.
