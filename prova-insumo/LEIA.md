# A prova do caminho do insumo

Em 16/09/2026 a conta da Anthropic zerou durante um deploy. O erro que
apareceu na tela do dono foi este, em inglês, dentro de uma caixa vermelha:

> Your credit balance is too low to access the Anthropic API.
> Please go to Plans & Billing to upgrade or purchase credits.

Esta pasta prova, rodando, o que o produto faz agora com esse mesmo corpo
de resposta — não com um parecido.

## O que ela mede

Com o corpo real do erro e um "OpenAI" de mentira que responde por HTTP
de verdade nesta máquina:

```
classe: cobranca
avisa o dono: sim
permite reserva: sim
avisos no mural: 1
depois de mais duas falhas: 1     <- o freio de 15 minutos
so master: sim
titulo: A IA parou: Anthropic
reserva respondeu: Aqui quem fala e o reserva.
por qual cerebro: gpt
```

A terceira linha é a que importa mais: **1 aviso, não 3**. Conta seca
falha em toda mensagem, e sem freio uma tarde de uso encheria o mural com
o mesmo aviso centenas de vezes — empurrando pra fora tudo o mais, porque
a poda é em 400.

## Como rodar

```bash
php -S 127.0.0.1:8812 prova-insumo/fornecedor-de-mentira.php &
php prova-insumo/prova-do-caminho.php polaris.php
```

O script recorta as funções do `polaris.php` e executa — não relê o
código. Teste que confere o texto do código passa mesmo com a lógica
invertida.

## Duas coisas que a bancada me ensinou

**A primeira versão usou `python3 -m http.server` como fornecedor.** Ele
só responde GET, e a chamada é POST — então a reserva voltava vazia e
parecia defeito do código. Era defeito da bancada.

**E a porta continuou presa** depois que eu achei que tinha derrubado o
servidor. O segundo sintoma era idêntico ao primeiro. Conferir a porta
com `ss -ltnp` antes de culpar o código custou dez segundos.

## O que esta prova NÃO cobre

- **A chamada real ao GPT e ao Gemini.** O fornecedor aqui é de mentira.
  O que está provado é o caminho — classificar, avisar, cair, anunciar —
  não que a OpenAI responda bem. Isso só uma chave real prova.
- **A tela.** O backend devolve `via_reserva` e `aviso_reserva`; que a
  caixa amarela apareça está coberto pelo teste do arquivo do app, não
  aqui.
