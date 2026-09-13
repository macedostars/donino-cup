#!/usr/bin/env bash
# Modo contínuo — as travas que a chamada longa revelou.
#
# O comportamento em si é de navegador (SpeechRecognition), então quem
# exercita de verdade é ferramentas/chamada-longa-e2e.js, num Chromium
# com microfone falso. Esta suíte fixa no código o que aquele teste
# provou, pra não voltar em silêncio.
#
# O BUG QUE ELE ACHOU: um erro transitório de rede dispara
# onerror -> restartIfContinuous(), que chamava start() com a sessão de
# reconhecimento AINDA ATIVA. Isso lança InvalidStateError, e o erro caía
# num `catch (e) {}` vazio: sumia. Em navegador que aborta a sessão boa
# nesse caso, o modo contínuo simplesmente para de ouvir, sem mensagem
# nenhuma — que é exatamente a cara de "o contínuo tem bug".
#
# Medido antes: 1 start duplo em 10 frases. Depois: 0, com as 10 frases
# chegando ao backend.
#
# Uso: bash tests/modo_continuo_test.sh

source "$(dirname "${BASH_SOURCE[0]}")/lib.sh"
RAIZ="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
FONTE="$RAIZ/index-integrado.html"

echo "=== O código sabe se a sessão está de pé ==="
check "existe o ref de sessão viva"     "1" "$(grep -c 'const sessaoVozAtivaRef = useRef(false);' "$FONTE")"
check "onstart marca viva"              "1" "$(grep -c 'recognition.onstart = () => { sessaoVozAtivaRef.current = true; };' "$FONTE")"
check "os 4 pontos marcam sessão morta" "4" "$(grep -c 'sessaoVozAtivaRef.current = false;' "$FONTE")"

echo ""
echo "=== Não religa o que já está ligado ==="
check "restart desiste se a sessão vive" "1" "$(grep -c 'if (sessaoVozAtivaRef.current) return;' "$FONTE")"
# A trava principal: nenhum catch vazio no caminho do reconhecimento. Um
# erro engolido aqui é o modo contínuo morrendo sem avisar.
check "nenhum catch vazio no restart"    "0" "$(grep -A14 'const restartIfContinuous' "$FONTE" | grep -c 'catch (e) {}')"
check "erro inesperado vira aviso"       "1" "$(grep -c 'O modo contínuo parou de ouvir' "$FONTE")"
check "e InvalidStateError é tratado à parte" "1" "$(grep -c 'e.name !== "InvalidStateError"' "$FONTE")"

echo ""
echo "=== O que já funcionava continua ==="
check "contínuo de verdade (continuous=true)" "1" "$(grep -c 'recognitionRef.current.continuous = continuousModeRef.current;' "$FONTE")"
check "watchdog de sessão presa"              "4" "$(grep -c 'LIMITE_SEM_FRASE_FECHADA_MS' "$FONTE")"
check "só processa frase fechada (isFinal)"   "1" "$(grep -c 'if (!resultado.isFinal) continue;' "$FONTE")"
check "exige a palavra de ativação"           "1" "$(grep -c 'if (!lower.includes(WAKE_WORD)) continue;' "$FONTE")"

echo ""
echo "=== O teste de ponta a ponta ficou guardado ==="
check "o harness existe"            "sim" "$([ -f "$RAIZ/ferramentas/chamada-longa-e2e.js" ] && echo sim || echo nao)"
check "e diz o que mede"            "1"   "$(grep -c 'nenhuma perdida, nenhuma dobrada' "$RAIZ/ferramentas/chamada-longa-e2e.js")"
check "com sintaxe válida"          "0"   "$(node --check "$RAIZ/ferramentas/chamada-longa-e2e.js" 2>/dev/null; echo $?)"

resumo "Modo contínuo"
