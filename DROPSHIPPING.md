# Dropshipping no Polaris Mart (CJdropshipping, só Brasil)

22/11/2026. Fase 6b do Growth: o Mart passa a vender produtos que o **fornecedor envia direto** para o cliente.
Loja única (o catálogo é o seu), e **só produtos com estoque no Brasil** entram: entrega em dias, sem taxa de
importação e sem "Remessa Conforme".

```
CJ (estoque BR) ──cron "catalogo"──▶ hub (filtrado, com preço sugerido) ──"Importar para meu Mart"──▶ rascunho
                                                                                     │ "Publicar" (margem mínima)
cliente compra (com endereço) ─▶ pedido PAGO ─▶ fila ─▶ você aprova ─▶ pedido na CJ ─▶ rastreio ─▶ "Enviado"
```

## 1. O que fazer uma vez

1. **Banco**: aplique `growth/migracoes/001` a `010` (a 010, `010_drop_midia.sql`, é a do selo de vídeo). Só cria tabelas.
2. **Conta na CJ** (cjdropshipping.com, grátis): *Authorization → API* → gere a **API Key**.
3. **config.php** (fora da pasta pública), comece assim:

   ```php
   define('DROP_CJ_API_KEY', 'cole-a-chave-aqui');
   define('DROP_CJ_SANDBOX', true);          // sandbox: nada é cobrado nem enviado
   define('DROP_CJ_PAGAR_COM_SALDO', false); // o pedido é criado e você paga no painel da CJ
   define('DROP_ENVIO_AUTOMATICO', false);   // cada envio espera a sua aprovação
   define('DROP_MARGEM_MINIMA', 2.2);        // preço >= 2,2 × (custo + frete)
   ```

   As outras opções estão em `config-referencia-completo.php` (palavras buscadas, estoque mínimo, nota mínima).
   A chave fica **só** no config.php: o banco guarda o nome da constante, nunca a chave.
4. **Cron** (cPanel → Tarefas Cron). O pacote do site já traz o arquivo em `ferramentas/`:

   ```
   */10 * * * *  php ~/public_html/ferramentas/sincronizar-dropshipping.php fila
   17 */6 * * *  php ~/public_html/ferramentas/sincronizar-dropshipping.php catalogo
   ```

   `fila` envia o que você aprovou, busca rastreio e apaga endereços vencidos. `catalogo` atualiza o hub, os
   custos e o estoque, e tira da venda o que ficou sem estoque ou sem margem.

## 2. O dia a dia (Community → menu **Fornecedores**, só admin)

- **Sincronizar agora**: busca na hora (a tela confere até 8 produtos; o cron confere 40 por rodada).
- **Produtos com estoque no Brasil**: foto, selo *Estoque Brasil*, custo + frete, **preço sugerido**, **lucro
  estimado**, margem, estoque, prazo e nota. Ordene por *Melhores para vender*, *Maior lucro*, *Maior margem*.
- **Importar para meu Mart**: copia título, descrição, até 8 fotos e as variações (com estoque) como **rascunho**,
  fora da venda. A variação mais cara ganha um acréscimo que mantém a mesma margem.
- **Vídeos**: o cartão do hub mostra **🎬 Vídeo** quando a CJ tem vídeo do produto, e **Só com vídeo** filtra a lista.
  Ao importar, o vídeo **gratuito** (ou já comprado) da CJ é baixado e guardado no nosso site, em
  `midias-community/drop/`, com a capa; a tela de compra da Community, a loja do app (Polaris Mart) e a lista do
  portal mostram o vídeo e as fotos. Vídeo pago da CJ não é
  baixado. **🎬 Buscar vídeo** tenta de novo num produto já importado. Precisa da migração `010_drop_midia.sql` e da
  pasta `midias-community/` com permissão de escrita (a mesma das fotos da Community). Limite: `DROP_VIDEO_MAX_MB` (30).
- **Ajustar preço e publicar**: mostra o lucro por unidade enquanto você digita. Abaixo da margem mínima, o sistema
  recusa e diz o menor preço possível.
- **Fila de envio ao fornecedor**: cada pedido pago aparece com destino, valor e estado.
  **Aprovar envio** cria o pedido na CJ na hora. Fornecedor de feed (sem API de pedido): você faz o pedido no
  site dele e clica **Informar pedido e rastreio**.

## 3. Como os melhores produtos são escolhidos

A sincronização pede à CJ só produtos com estoque **no Brasil** (`countryCode=BR`), os mais listados por outras
lojas primeiro, e então:

| Filtro | Regra |
|---|---|
| Estoque | variação sem estoque no Brasil não entra; produto sem nenhuma, fica fora |
| Avaliação | média abaixo de 4,0 com 5+ avaliações fica fora |
| Frete | o mais barato Brasil → Brasil; sem frete disponível, fica fora |
| Preço | sugerido = 2,2 × (custo + frete), terminando em ,90; acima de US$ 200 fica fora |
| Pontuação (0–100) | demanda (listagens nas lojas) 50 · estoque no Brasil 20 · prazo curto 15 · preço abaixo do sugerido pela CJ 15 · +10 se tem vídeo |

Nichos com boa margem e boa saída no Brasil, para começar em `DROP_CJ_PALAVRAS`: acessórios de pet, utensílios de
cozinha, organização da casa, iluminação LED, suportes de celular e carro, massageadores, acessórios fitness e de
beleza. Evite eletrônicos com bateria grande, cosméticos (ANVISA) e réplicas de marca.

## 4. O que protege o dinheiro

- Nada vai ao fornecedor antes de o pedido estar **pago**. A fila entra na **mesma transação** do pagamento.
- Um pedido = uma ordem na CJ: o número enviado é `polaris-<pedido>`. Se a resposta da CJ se perder, a próxima
  rodada **recupera** a ordem que já existe em vez de criar outra.
- **Reembolso**: o que ainda não foi ao fornecedor é cancelado sozinho; o que já foi aparece como *Cancelar no
  fornecedor* e o reembolso avisa você.
- **Custo que sobe**: se o custo novo deixar o preço publicado abaixo da margem mínima, o produto **sai da venda**
  sozinho até você ajustar o preço.
- A compra rápida do Mart (`mart_comprar`) não vende produto de dropshipping: ela não pede endereço.
- Para ir a produção: `DROP_CJ_SANDBOX` → `false` depois de um pedido de teste completo no sandbox. Mantenha
  `DROP_ENVIO_AUTOMATICO` desligado até confiar no fluxo.

## 4b. Pagamento por Pix, em reais

Com `POLARIS_MART_PIX_ATIVO` ligado, a tela do pedido mostra **Pagar R$ … com Pix**: QR e copia e cola do Mercado
Pago, no valor em reais pela `COTACAO_USD_BRL`, congelado na cobrança. A tela confirma sozinha quando o banco aprova
(e o webhook e o cron também). Pedido de fornecedor pago por Pix entra direto na fila de envio. Tudo em reais na
Community; o pedido continua registrado em dólar por dentro, como o resto do Mart.

## 5. Endereço e LGPD

O endereço (nome, CPF, telefone, CEP, rua, número, bairro, cidade, UF) é pedido **só** para produtos do hub, vai
**só** ao fornecedor daquele pedido e fica em `cg_pedido_entrega`. É apagado pelo cron 30 dias depois da entrega
ou do reembolso (no máximo 180 dias), e na hora se o pedido não pago for cancelado. O CPF é exigido porque o
fornecedor emite a nota fiscal. O comprador pode corrigir o endereço até o pedido ir ao fornecedor.

## 6. Ações (para quem integra)

Todas pelo `api/polaris.php`, com `acao`:

| Ação | Quem | O quê |
|---|---|---|
| `cg_drop_status` | admin | fornecedores, travas, contagem da fila |
| `cg_drop_sincronizar` | admin | roda a sincronização agora |
| `cg_drop_hub_listar` | admin | `ordem` (trend, lucro, margem, preco), `busca`, `pagina`, `so_video` |
| `cg_drop_video_buscar` | admin | `produto_id`: baixa de novo o vídeo gratuito da CJ para o produto importado |
| `cg_drop_importar` | admin | `hub_product_id`: importa em 1 clique (o "import-drop-product" do pedido) |
| `cg_drop_publicar` | admin | `produto_id`, `preco_usd`, `publicar` (false tira da venda) |
| `cg_drop_fornecedor_salvar` | admin | feed nacional: `nome`, `url` (https), `tipo` xml_feed/json_feed, `frete_padrao_usd`, `prazo_dias` |
| `cg_drop_fila_listar` / `cg_drop_fila_aprovar` / `cg_drop_fila_marcar_enviado` | admin | fila de envio |
| `cg_pedido_criar` | cliente | agora aceita `entrega` {nome, cpf, telefone, cep, logradouro, numero, complemento, bairro, cidade, uf} |
| `cg_pedido_entrega_salvar` | cliente | corrige o endereço antes do envio |

Feed nacional: XML no padrão Google Merchant (`g:id`, `g:item_group_id`, `g:price` "49.90 BRL",
`g:availability`, `g:image_link`) ou JSON `{"produtos": [...]}`.

## 7. Testes

`bash tests/dropshipping_test.sh`: 100 verificações contra o pacote real, MariaDB e uma CJ de mentira
(`tests/cj_falsa.php`). Cobre só Brasil, filtros, margem, importação, endereço, aprovação, resposta perdida,
rastreio, reembolso, token vencido, custo que sobe e LGPD.
