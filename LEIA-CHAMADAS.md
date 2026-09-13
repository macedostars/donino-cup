# Stars Polaris — Chamadas v28 FINAL

Pacote corrigido para integrar Chamadas ao Stars Polaris sem substituir o sistema principal.

## Correções aplicadas

1. **Origem por slug/nome separada**: o toque WhatsApp não confunde mais o nome da pessoa com o slug.
2. **Sala vinculada ao HMAC**: o token curto agora contém `sala`; o Gateway rejeita token usado em outra sala.
3. **Atendimento pelo link WhatsApp**: não existe mais `paraSlug` inventado pela URL. O Gateway valida o token e atende a chamada pendente automaticamente.
4. **Convites Socket.IO protegidos**: `aceitar`, `recusar`, `oferta`, `resposta`, `ice-candidate` e `desligar` só funcionam para a sala da chamada autenticada.
5. **Endpoint `/api/chamadas/iniciar` protegido** por `X-Polaris-Internal-Secret` e validação do token HMAC.
6. **HMAC com comparação segura** (`timingSafeEqual`).
7. **Número WhatsApp normalizado** antes do sufixo `@c.us`.

## Arquivos

- `polaris.php` — versão que deve substituir a versão de Chamadas integrada no `public_html/api/polaris.php`.
- `index.html` — tela do serviço de Chamadas.
- `nest-chamadas/src/*` — arquivos do módulo NestJS.
- `nest-chamadas/public/index.html` — tela servida pelo Node.
- `nest-chamadas/main-ts-snippet.txt` — ajustes no `main.ts` existente.
- `nest-chamadas/DEPENDENCIAS.txt` — dependências necessárias.

## Variáveis obrigatórias

No `config.php` do PHP:

```php
define('POLARIS_CHAMADAS_URL', 'https://...');
define('POLARIS_CHAMADAS_HMAC_SECRET', 'SEGREDO-FORTE-E-IGUAL-AO-NODE');
define('POLARIS_CHAMADAS_INTERNAL_SECRET', 'OUTRO-SEGREDO-FORTE-E-IGUAL-AO-NODE');
```

No `.env` do Node:

```env
POLARIS_PHP_URL=https://starspolaris.com/api/polaris.php
POLARIS_CHAMADAS_HMAC_SECRET=SEGREDO-FORTE-E-IGUAL-AO-PHP
POLARIS_CHAMADAS_INTERNAL_SECRET=OUTRO-SEGREDO-FORTE-E-IGUAL-AO-PHP
POLARIS_CORS_ORIGINS=https://starspolaris.com
POLARIS_CHAMADAS_URL_PUBLICA=https://SEU-ENDERECO-PUBLICO-DE-CHAMADAS
```

**Não coloque esses segredos dentro do ZIP nem no frontend.**

## Importante sobre a URL pública

O navegador precisa alcançar o serviço Node por HTTPS/WSS. Se a porta 2705 não estiver exposta publicamente com TLS, use um proxy reverso (por exemplo Nginx/Apache/Cloudflare) e configure `POLARIS_CHAMADAS_URL_PUBLICA` para a URL HTTPS pública.

## Teste mínimo após instalar

1. Pessoa A entra no Polaris e abre Chamadas.
2. Pessoa B entra no Polaris e abre Chamadas.
3. A chama B.
4. B aceita.
5. Deve ocorrer oferta SDP → resposta SDP → ICE → áudio/vídeo.
6. Teste também o toque via WhatsApp.
7. Abra um link antigo alterando `sala=`: o Gateway deve rejeitar se a sala não corresponder ao HMAC.

## TURN

O WebRTC continua usando STUN público. Para redes com CGNAT/firewall que não permitem conexão P2P, configure um servidor TURN no `RTC_CONFIG` do `public/index.html`.
