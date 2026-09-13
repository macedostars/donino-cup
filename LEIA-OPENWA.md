# OpenWA — Canal de WhatsApp do Stars Polaris

Canal de WhatsApp PRÓPRIO do Stars Polaris (automação/comunicação da
plataforma), via OpenWA rodando como serviço Node separado na porta
2785. DIFERENTE do conector 'whatsapp' de conectores.php (esse é o
WhatsApp Business Cloud API oficial da Meta, por usuário).

Não confundir com o Node de Chamadas (porta 2705) — são dois serviços
distintos, cada um na sua porta. Esta integração só fala com a 2785.

## Arquivos

- `api/openwa.php` — implementação (função `polaris_openwa_enviar_mensagem`)
- `api/polaris.php` — ação `admin_openwa_testar_envio` (admin only), pra testar

## Configurar no config.php do servidor (PHP)

```php
define('OPENWA_API_URL', 'http://localhost:2785/api');
define('OPENWA_API_KEY', 'COLE_A_SUA_AQUI');
```

⚠️ A CHAVE QUE ESTAVA ESCRITA AQUI FOI REMOVIDA — e precisa ser TROCADA.

Ela não estava só "registrada numa conversa": este arquivo ia dentro do
pacote de implantação, que é copiado inteiro pro public_html. O Apache
serve .md igual serve .html, então bastava abrir
`SEU-SITE/LEIA-OPENWA.md` pra qualquer pessoa na internet ler a chave.

O que foi feito (13/09/2026):
1. A chave saiu deste arquivo.
2. Este arquivo saiu do pacote — documentação não sobe pro site.
3. O .htaccess passou a negar .md/.txt/.ts/.log/.sql e a pasta
   nest-chamadas/ (segunda linha de defesa, caso algo escape).
4. O montador agora RECUSA fechar o pacote se qualquer arquivo de texto
   carregar padrão de chave conhecida — testado contra esta mesma chave.

O que falta, e só você pode fazer: **gerar uma chave nova no OpenWA e
revogar a antiga**. Chave que circulou não volta a ser secreta, e as
quatro travas acima não desfazem a exposição que já aconteceu.

Nunca em `.env` do lado PHP — este projeto não usa dotenv; segue o
mesmo padrão de todo o resto (config.php, fora do repositório).

## Confirmado com a instância real

- Base URL: `http://localhost:2785/api`
- Rota de envio de texto: `POST /sendText`
- Autenticação: cabeçalho `X-API-Key`
- Corpo: `{"chatId": "5511999999999@c.us", "text": "mensagem"}`

Integração 100% pronta, sem pontos pendentes de confirmação.

## Teste rápido (depois de configurar)

POST para o polaris.php com um token de admin:
```json
{
  "acao": "admin_openwa_testar_envio",
  "numero": "5511999999999",
  "mensagem": "Teste Stars Polaris via OpenWA"
}
```

A resposta vem exatamente como o OpenWA respondeu (`resposta` no JSON
de retorno).

## Sobre o .env do OpenWA (lado Node, projeto separado)

O .env do próprio projeto OpenWA (porta 2785) é o lugar certo pra
guardar a própria chave/config do OpenWA (sessão, porta, api key que
ele exige de quem chama). Isso é local a esse projeto Node e não faz
parte deste pacote do Stars Polaris.

## Ligado à funcionalidade de Chamadas

A ação `chamada_tocar` (aviso por WhatsApp de que alguém está ligando
via Chamadas) foi religada para usar este canal OpenWA diretamente.

Antes: tentava passar pelo Node de Chamadas (porta 2705, endpoint
`/api/chamadas/iniciar`), que por sua vez dependia de um
`whatsappClient` que nunca era conectado em lugar nenhum do serviço —
ou seja, o toque nunca saía de verdade, falhava calado.

Agora: `chamada_tocar` chama `polaris_openwa_enviar_mensagem()`
diretamente, com a mensagem "📞 <nome> está te chamando agora no Stars
Polaris! Abra o app pra atender." — porta 2705 continua intocada, só
não é mais usada NESTE fluxo específico (a sinalização em tempo real
via WebSocket, quando os dois já estão com o app aberto, continua
sendo feita pelo Node normalmente, sem qualquer mudança).
