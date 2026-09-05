# Validation Roadmap

## Concluído nesta entrega

- [x] Schema SQL aplicado sem erro em MySQL/MariaDB real
- [x] `php -l` limpo em 100% dos arquivos
- [x] 13/13 testes de integração de governança (Gateway) passando
- [x] CLI testado via linha de comando
- [x] Imutabilidade do audit log confirmada por tentativa real de alteração

## Antes de ligar `mode=live` em qualquer conector

- [ ] Obter credenciais reais do provedor (ML_ACCESS_TOKEN, PIX_PSP_*,
      WHATSAPP_TOKEN, INSTAGRAM_TOKEN) e testar 1 chamada de baixo risco
      (ex. `check_balance`, `list_orders`) em ambiente sandbox do provedor,
      se ele oferecer.
- [ ] Confirmar rate limits de cada API e ajustar `token_lifetime_minutes`
      se necessário.
- [ ] Implementar rotação de refresh_token do Mercado Livre (token de acesso
      expira em horas; refresh precisa rodar automaticamente).
- [ ] Definir o PSP real de PIX e reescrever `PixConnector` com o SDK/endpoints
      dele (o código atual é um molde do padrão de mercado, não uma
      integração testada).
- [ ] Implementar receptor de webhook do WhatsApp (mensagens recebidas não
      vêm por polling).

## Antes de expandir pra novos conectores (Shopee, Magalu, vídeo, dispositivos)

- [ ] Definir qual provedor concreto em cada categoria pendente
- [ ] Seguir o template em `docs/CONNECTOR_MATRIX.md`
- [ ] Rodar o mesmo ciclo de teste: SQL aplicado + `php -l` + teste de
      integração cobrindo os 13 cenários já validados no Gateway

## Antes de operar em produção com dados sensíveis

- [ ] Trocar conta de banco root de teste por conta com privilégio mínimo
      (replicar o padrão de `sql/05_runtime_account.sql` do projeto de
      câmeras — GRANT só SELECT/INSERT em audit_logs_ge, nunca UPDATE/DELETE)
- [ ] Configurar HTTPS/mTLS de verdade no servidor que expõe o CLI/API
- [ ] Definir processo humano formal de quem é "operador designado" que
      aprova ações de risco alto
