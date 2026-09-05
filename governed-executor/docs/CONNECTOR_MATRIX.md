# Connector Matrix

## Conectores do STACK REAL em uso (Macedo Stars / Stars Polaris)

| Conector | Categoria | Ações permitidas | Ações proibidas | Auth | TTL token | Aprovação |
|---|---|---|---|---|---|---|
| `bling_erp` | finance (fiscal/ERP) | consultar_pedido, consultar_estoque, listar_nfe, emitir_nfe, baixar_pedido, ajustar_estoque, cancelar_nfe | excluir_produto, alterar_dados_cadastrais_empresa | OAuth2 refresh_token | 60 min | required (cancelar_nfe também `blocked`) |
| `mercado_pago` | finance | consultar_pagamento, listar_pagamentos, criar_preferencia, estornar_pagamento | alterar_conta_bancaria_recebimento, alterar_dados_conta | Bearer access_token | 30 min | required |
| `zapi_whatsapp` | social | ler_conversa, enviar_mensagem, enviar_mensagem_template | desconectar_instancia, alterar_configuracao_instancia | Client-Token (Z-API) | 60 min | required |
| `woocommerce` | commerce | listar_pedidos, consultar_pedido, atualizar_estoque, atualizar_preco, criar_cupom | excluir_produto, alterar_metodo_pagamento_loja | Consumer key/secret | 60 min | required |

Testados em `mode=test` via `Gateway::execute()` real (não só `php -l`) —
ver `docs/GO_LIVE_CHECKLIST.md`. Chamada HTTP real contra a API de produção
de cada provedor **não foi testada** — mesma ressalva de honestidade de
escopo do `ARCHITECTURE.md` para os conectores-molde.

## Conectores-molde originais (não testados ao vivo, mantidos como referência)

## Implementados e testados (governança) / não testados ao vivo (chamada HTTP real)

| Conector | Categoria | Ações permitidas | Ações proibidas | Auth | TTL token | Aprovação |
|---|---|---|---|---|---|---|
| `mercadolivre` | commerce | list_orders, get_order, update_price, answer_question | delete_listing, change_bank_account | OAuth2 refresh_token | 60 min | required |
| `pix_transfer` | finance | check_balance, get_transaction, create_pix_charge, send_pix | change_pix_keys, close_account | OAuth2 client_credentials + mTLS | 15 min | required |
| `whatsapp_business` | social | send_template_message, send_session_message, read_conversation | broadcast_unsolicited, change_business_profile | Bearer system user token | 60 min | required |
| `instagram_graph` | social | publish_post, read_insights, reply_comment | delete_post, change_account_settings | Bearer long-lived token | 60 min | required |

## Template para novo conector (contrato obrigatório)

```json
{
  "name": "",
  "category": "commerce|finance|social|media|device|analytics",
  "owner": "",
  "purpose": "",
  "allowed_actions": [],
  "forbidden_actions": [],
  "auth_method": "",
  "token_lifetime_minutes": 0,
  "approval_level": "none|required",
  "logging_requirements": "full",
  "revocation_method": "",
  "mode_supported": "test|live|both"
}
```

Implementação: criar classe em `php/connectors/` implementando
`ConnectorInterface`, adicionar entrada em `Gateway::classFor()`, inserir
linha em `connectors` e as `policy_rules` correspondentes via SQL.

## Pendentes de implementação real (fora do escopo desta entrega)

- Shopee (marketplace) — mesmo padrão do `MarketplaceConnector`, endpoints
  da Shopee Open Platform.
- Magalu (marketplace) — idem, API do Magalu Marketplace.
- Vídeo/filme/rádio — sem provedor definido pelo usuário ainda; contrato
  acima serve de molde assim que houver um provedor concreto (YouTube API,
  Vimeo, etc.).
- Dispositivos inteligentes — sem provedor definido; depende de qual
  protocolo/fabricante (MQTT, Zigbee, API proprietária).
