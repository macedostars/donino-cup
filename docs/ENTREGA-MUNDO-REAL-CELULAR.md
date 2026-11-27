# Entrega para o executor: Mundo Real no celular

Arquivo alterado: `jogos/mundo-real/index.html` (só CSS novo, dentro de `@media (max-width: 640px)`).

## O que corrige (testado em 390 px, com localização simulada)
- Painéis e barra de coordenadas passavam da borda direita; agora ficam dentro da tela.
- O painel "Pessoas no mapa" cobria quase todo o mapa; agora ocupa uma faixa menor, e o mapa aparece com a posição.
- O título do topo e os botões de camada ficam em faixas que quebram linha.
- Os botões de zoom e de centralizar não encostam mais no cartão de coordenadas.

## Atenção: o site publicado pode ter outro arquivo
A tela que o usuário enviou (com o painel "Aparelhos no ecossistema" e o botão "Enquadrar todos no mapa") **não existe** neste
repositório nem nas branches lidas. Por isso, este arquivo pode não ser o que está no ar.

## Passos para o executor
1. Confirmar qual arquivo é servido em `https://starspolaris.com/jogos/mundo-real/` (o código-fonte que gerou a tela publicada).
2. Se for este arquivo, publicar a versão deste repositório (`jogos/mundo-real/index.html`).
3. Se for outro arquivo, aplicar o mesmo bloco `@media (max-width: 640px)` no arquivo publicado. O bloco está logo antes de `</style></head>`.
4. Conferir no celular (Chrome, 390 px): sem rolagem lateral, mapa visível, painel de pessoas recolhível ou menor que metade da tela.

## Pendências conhecidas
- Letras muito pequenas (9 a 11 px) em outras partes da área de jogos, ainda não ajustadas.
- O modo TV não foi ajustado nesta página.

## Mundo Simulado (jogos/mundo-simulado/index.html), mesmo cuidado
- Celular: a escolha de carro rola até o botão "Entrar na cidade" (antes ficava escondida).
- Celular: some a descrição longa de cada carro (fica nome, destaque e ficha técnica), e o subtítulo do topo fica menor.
- A tela enviada pelo usuário ("SELECIONE SEU VEÍCULO DE CONDUÇÃO 3D", "STARS POLARIS · MUNDO SIMULADO 3D") tem textos diferentes deste arquivo.
  Antes de publicar, confirmar o arquivo que está no ar, como acima.
