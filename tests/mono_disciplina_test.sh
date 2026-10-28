#!/usr/bin/env bash
# Monoespaçada é pra dado, não pra frase.
#
# A regra vem da revisão de interface: número, identificador, carimbo de
# tempo, código e rótulo de moldura (MENU, SAIR, PLANO PRO) ficam em
# monoespaçada — é isso que faz dado parecer dado. Frase que a pessoa LÊ
# fica na fonte de texto, senão a tela inteira parece saída de terminal e
# o que é realmente dado deixa de se destacar.
#
# A dívida era 494 usos de polaris-mono, dos quais 285 vinham de {expressão}
# (dado, corretos) e o resto nunca tinha sido olhado. A varredura achou 28
# frases inteiras e 15 mensagens de estado vazio ("Nenhum X ainda.") em
# monoespaçada — a mesma mensagem, com duas aparências diferentes conforme
# a tela. Restaram 446 usos, e os que sobraram são dado ou moldura.
#
# Este teste guarda o que foi decidido: os casos que voltariam primeiro.
#
# Uso: bash tests/mono_disciplina_test.sh

source "$(dirname "${BASH_SOURCE[0]}")/lib.sh"
RAIZ="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
FONTE="$RAIZ/index-integrado.html"

echo "=== Nenhum estado vazio em monoespaçada ==="
# "Nenhum contato ainda.", "Ninguém usou seu código ainda." e as outras 13
# são a MESMA mensagem, repetida por todo o app. Metade em mono e metade
# não é o defeito visível: a mesma frase muda de cara conforme a tela.
VAZIOS_EM_MONO=$(grep 'polaris-mono' "$FONTE" | grep -cE '>(Nenhum|Nenhuma|Ninguém)[^<]{3,}')
check "estados vazios fora do mono" "0" "$VAZIOS_EM_MONO"

echo ""
echo "=== Nenhuma explicação de segurança em monoespaçada ==="
# A tela de Segurança é onde a pessoa precisa entender o que acontece com
# o token e com o histórico dela. Explicação em monoespaçada afasta quem
# mais precisa ler.
check "texto sobre token legível"     "0" "$(grep 'polaris-mono' "$FONTE" | grep -c 'Cada pessoa entra com um token')"
check "texto sobre histórico legível" "0" "$(grep 'polaris-mono' "$FONTE" | grep -c 'O histórico salvo fica criptografado')"

echo ""
echo "=== O total não volta a crescer sem alguém decidir ==="
# Teto, não alvo. Uso novo de mono é bem-vindo pra dado novo; o que este
# número impede é a frase voltar a entrar por descuido, aos poucos. Se
# subir de propósito, sobe o teto junto — com o porquê no commit.
#
# 455 -> 460 em 14/09, pelo mapa isométrico das câmeras. São cinco usos
# novos, e os cinco são medida: a barra de escala ("10 m"), os valores de
# altura, direção e abertura no painel da câmera, a posição em metros, e
# a contagem do que mudou entre o mapa previsto e o final.
#
# Teve um sexto candidato, "Abrindo o mapa…", que é frase e não dado.
# Esse saiu do mono ANTES de o teto subir — e é essa a ordem certa:
# primeiro confere se cada uso novo é dado mesmo, depois mexe no número.
# Subir o teto pra caber uma frase seria desmontar a trava por dentro.
#
# 460 -> 466 em 14/09, pelo Polaris Play. Seis usos: o "‹ Voltar pro
# Play" (mesma forma do "‹ Voltar pra lista" que já existia), o rótulo
# "Os N passos deste guia", o número do capítulo, o carimbo de tempo, o
# selo do card ("só escrito", "visto", "continuar", "novo") e a linha de
# "N passos · duração". Rótulo, selo e carimbo é literalmente o que a
# régua documenta como trabalho do mono.
#
# O sétimo candidato era "Mesmo conteúdo em texto ›", que é frase. Saiu
# do mono e subiu pro degrau de texto, de novo antes de o teto mexer.
#
# 466 -> 471 em 15/09, pelo acervo em domínio público. Cinco usos: a
# ficha técnica do título (ano · autor · duração · MB), o rótulo "De onde
# vem", o selo de ano no canto do cartão, a duração no rodapé do cartão,
# e o "‹ Voltar pro acervo".
#
# Esse último merece a nota, porque não é uso novo: é uso que estava
# ERRADO. O "‹ Voltar pro acervo" tinha ficado fora do mono enquanto o
# "‹ Voltar pro Play" — o mesmo controle, na tela irmã, a um clique de
# distância — estava dentro. Duas fontes para o mesmo botão em duas telas
# vizinhas é o tipo de diferença que ninguém sabe nomear e todo mundo
# sente. Entrou no mono por consistência, não por ser dado.
#
# Os outros quatro são ficha, rótulo e selo — literalmente o que a régua
# documenta como trabalho do mono. Nenhum candidato era frase desta vez:
# a frase da tela ("Hospedado pelo Internet Archive…", "A fonte não
# declara licença…") nasceu no degrau de texto e ficou lá.
USOS=$(grep -o 'polaris-mono' "$FONTE" | wc -l | tr -d ' ')
echo "  (usos hoje: ${USOS})"
#
# 471 -> 473 em 15/09, pela tela "Meu plano" passar a mostrar o MÊS.
# Dois usos, os dois número puro: a linha "N% do limite do mês usado —
# vira no dia 1º" (gêmea exata da do dia, que já era mono desde sempre) e
# a do saldo extra, "US$ x,xx (cerca de R$ y,yy)", que é dinheiro em duas
# moedas — o caso mais claro de dado que existe na régua.
#
# Nenhum candidato precisou sair desta vez: o texto explicativo do saldo
# ("continua valendo depois que o limite estoura") entrou como frase
# comum desde a primeira escrita, não como mono.
#
# 473 -> 477 em 15/09, pela compra de saldo extra. Quatro usos, os quatro
# dado puro: o preço de cada pacote (`R$ 49,90`), a linha do crédito
# (`US$ 3.50 de saldo`), o rótulo `copia e cola:` e o próprio código do
# Pix — que é um identificador de 100 e poucos caracteres, o caso mais
# literal de "isto é dado, não é frase" que a régua descreve.
#
# O texto explicativo do bloco ("Saldo extra não reseta...") e o aviso de
# que o QR não confirma nada entraram como frase comum, não como mono.
#
# 477 -> 486 em 25/10/2026, pelas 3 telas reais da rede social (Feed,
# Amigos, Chat privado). Nove usos, todos dado ou moldura: 4 carimbos de
# tempo (story, post, chat e lista de chats), a barra de abas
# Amigos/Recebidos/Enviados/Adicionar (rótulo de moldura), 3 selos de
# status ("aguardando resposta", "já são amigos", "pedido enviado") e o
# campo de link de mídia (mesma família do link de pagamento que já era
# mono). Os botões "+ Publicar algo" e "+ Nova conversa" e a busca de
# "Adicionar" saíram do mono: nenhum botão "+ X" ou busca no app usa
# mono hoje (ConversasView é a régua), e "Com quem você quer falar?" é
# frase que a pessoa lê, não dado.
#
# 486 -> 494 em 28/10/2026, pela aba Governed Executor da Central Master.
# Oito usos, todos dado ou moldura: os dois rótulos de seção (Kill switch,
# Fila de aprovação), o selo de estado (LIGADO — bloqueando / desligado), o
# nome do conector, as linhas do histórico do kill switch (carimbo + escopo
# + quem), a linha de risco/modo do pedido, a linha "Pedido #id · data ·
# agente" e os parâmetros do pedido (JSON — o dado que o Master está
# aprovando). Saíram do mono: o texto explicativo, as mensagens de erro e
# de sucesso, o campo de motivo, os botões e o "Carregando…".
#
# 494 -> 495 em 28/10/2026, pela aba Alertas de segurança. Dois usos, os
# dois dado: o carimbo de hora de cada alerta e o IP de quem tentou entrar
# (identificador, o caso mais literal da régua). O texto explicativo, a
# mensagem do alerta e as etiquetas "força bruta" e "reincidente" ficaram
# na fonte de texto. (493 -> 495: o teto anterior tinha folga de 1.)
#
# 495 -> 496 em 28/10/2026, pela aba Mart · Catálogo. Um uso, e é dado: o id
# do produto, que é o identificador que a pessoa digita e que o servidor usa
# como chave. Preço, estoque, situação, rótulos e mensagens ficaram na fonte
# de texto.
#
# 496 -> 497 em 28/10/2026, pela aba Extrato por pessoa. Um uso, e é dado: o
# carimbo de hora de cada lançamento. Valores, tipo, saldo e selo ficaram na
# fonte de texto, em tabela com números tabulares.
#
# 497 -> 498 em 28/10/2026, pela tela Extrato do app. Um uso, e é dado: o
# carimbo de hora (com a referência do pedido ou da recarga) de cada
# lançamento. Saldo, valores, tipo, filtros e o texto "saldo depois" ficaram
# na fonte de texto, com números tabulares.
#
# 498 -> 499 em 28/10/2026, pela aba Moderação da rede social. Um uso, e é
# dado: o carimbo de hora de cada denúncia. O texto denunciado, o motivo, os
# rótulos, as mensagens e os botões ficaram na fonte de texto.
check "no máximo 499 usos" "sim" "$([ "$USOS" -le 499 ] && echo sim || echo nao)"

echo ""
echo "=== E o que É dado continua em monoespaçada ==="
# O outro lado da regra. Tirar mono de tudo seria tão errado quanto pôr em
# tudo: sem ele, número e nome de perfil se confundem com texto corrido.
for marca in 'className="polaris-mono"'; do
  check "a classe ainda é usada" "sim" "$([ "$USOS" -gt 300 ] && echo sim || echo nao)"
done
check "a regra CSS existe" "1" "$(grep -c "^  .polaris-mono { font-family: 'IBM Plex Mono'" "$FONTE")"
# Casos deliberados que devem PERMANECER em mono — se alguém "limpar" tudo
# de uma vez, estes caem junto e o teste avisa.
check "a coordenada da Polaris"  "1" "$(grep 'polaris-mono' -A1 "$FONTE" | grep -c 'PONTO FIXO')"
check "o banner do kill switch"  "1" "$(grep 'polaris-mono' -A1 "$FONTE" | grep -c 'KILL SWITCH ATIVO')"

resumo "Disciplina do mono"
