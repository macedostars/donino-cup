# A prova do token do Agora, em modo satélite

Roda a ação `chamada_token_agora` do `polaris.php` contra a Polaris API
**de verdade**, por HTTP, nesta máquina. Sem mock de curl.

## Como rodar

```bash
# 1. a API, em modo satélite
cd ../../Polaris-live-location/polaris-api
POLARIS_MODO=satelite bash bancada/subir-bancada.sh &

# 2. um caso por processo
php prova-satelite/um-caso.php polaris.php sergio chamadas daniela
```

Os argumentos são `<arquivo> <slug> <áreas> <com-quem> [admin]`.

## O que ela mostra

```
tem a área, chama quem tem   {"ok":true,"appId":"...","canal":"p-2b4c04ce..."}
NÃO tem a área               {"ok":false,"erro":"Você não tem permissão..."}
chama quem não usa           {"ok":false,"erro":"Essa pessoa não usa Chamadas."}
chama o admin                {"ok":true,...}   admin aparece pra todos
chama a si mesmo             {"ok":false,"erro":"Diga com quem é a chamada."}

canal do sergio    p-2b4c04ce589794f9d2b44015
canal da daniela   p-2b4c04ce589794f9d2b44015   <- iguais, sem combinarem nada
tokens             diferentes                   <- cada um amarrado ao seu uid
```

## O defeito que ela achou antes de existir teste

Na primeira versão o `uid` era **0**. O Agora entende 0 como "qualquer
uid", e o resultado medido foi: sergio e daniela receberam a **mesma
string de token**. Funciona — e um token vazado entraria no canal como
qualquer pessoa. Agora o uid vem do `crc32` do slug, e cada um recebe o
seu.

## Três coisas que a bancada me ensinou

**`eval('?>' . $bloco)`** imprime o fonte como texto em vez de executar:
a tag de fechamento tira o PHP do modo de código.

**E o PHP fecha nessa tag mesmo dentro de um comentário `//`.** O
primeiro `caso.php` tinha a tag escrita dentro de um comentário
explicando esse mesmo problema, e por isso não rodava.

**A ação termina com `exit`.** Rodar dois casos no mesmo processo faz o
primeiro matar os outros — por isso é um processo por caso.

## O que esta prova NÃO cobre

- **A chamada em si.** Ela prova que o token sai certo, com o canal e o
  uid certos. Que o Agora conecte duas pessoas de redes diferentes só uma
  conta real do Agora prova.
- **A tela.** Nenhuma tela usa esta ação ainda — ligar o front no Agora é
  decisão à parte, porque hoje as Chamadas usam o WebRTC próprio do
  `nest-chamadas`.
