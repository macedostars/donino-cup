#!/usr/bin/env bash
# Guarda a porta única de estado.
#
# O polaris.php guarda todo o seu estado em arquivo JSON. Vinte domínios já
# entram e saem por três funções só — polaris_json_ler(),
# polaris_json_escrever() e polaris_json_transacao(). Isso não é
# arrumação: é o que decide o preço de trocar arquivo por banco um dia.
# Com as portas, a troca é mexer em três funções; sem elas, é caçar cada
# file_put_contents espalhado por 6.500 linhas e torcer pra não esquecer
# nenhum.
#
# O risco não é alguém desfazer a mudança de propósito. É a próxima função
# nova nascer com o padrão antigo copiado da vizinha, e ninguém reparar.
# Este teste repara.
#
# Ele não sobe servidor nem faz requisição: recorta os corpos das funções
# com o tokenizador do PHP (tests/extrair_funcoes.php) e confere que
# nenhuma abre arquivo por conta própria.

set -uo pipefail
FAILED=0
CHECKS=0
check() {
  local label="$1" esperado="$2" obtido="$3"
  CHECKS=$((CHECKS + 1))
  if [ "$esperado" != "$obtido" ]; then
    FAILED=$((FAILED + 1)); echo "FALHA: ${label} (esperado='${esperado}' obtido='${obtido}')"
  else echo "  ok  - ${label}"; fi
}

ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
AREA="$(mktemp -d)"
trap 'rm -rf "$AREA"' EXIT

# Todo domínio que já passou a entrar pelas portas. Quem entrar depois
# entra também nesta lista — é o registro de quanto do estado já está
# pronto pra migração.
DOMINIOS=(
  polaris_ler_admins_extra          polaris_salvar_admins_extra
  polaris_ler_precadastros          polaris_salvar_precadastros
  polaris_ler_planos_usuarios       polaris_salvar_planos_usuarios
  polaris_monitoramento_ler_status  polaris_monitoramento_salvar_status
  polaris_ler_notificacoes          polaris_salvar_notificacoes
  polaris_ler_saldos_extra          polaris_salvar_saldos_extra
  polaris_ler_pontos_usuarios       polaris_salvar_pontos_usuarios
  polaris_ler_codigos_indicacao     polaris_salvar_codigos_indicacao
  polaris_ler_indicacoes            polaris_salvar_indicacoes
  polaris_ler_conectores_pessoais   polaris_salvar_conectores_pessoais
  polaris_ler_dashboard_dados       polaris_salvar_dashboard_dados
  polaris_ler_blog_posts            polaris_salvar_blog_posts
  polaris_ler_ranking               polaris_salvar_ranking
  polaris_ler_contatos_pessoais     polaris_salvar_contatos_pessoais
  polaris_ler_perfis_publicos       polaris_salvar_perfis_publicos
  polaris_ler_sobre_mim_todos       polaris_salvar_sobre_mim_todos
  polaris_ler_livros                polaris_salvar_livros
  polaris_ler_videos                polaris_salvar_videos
  polaris_ler_links_pagamento       polaris_registrar_link_pagamento
  polaris_read_memory_arquivo       polaris_write_memory_arquivo
  polaris_registrar_auditoria       polaris_detectar_ataque_login
  polaris_ip_esta_bloqueado         polaris_checar_rate_limit
  polaris_kill_switch_status        polaris_kill_switch_definir
  polaris_modo_atual                polaris_modo_definir
  polaris_read_memory               polaris_write_memory
  polaris_registrar_custo           polaris_gasto_hoje_provedor
)

echo "=== As funções de domínio não abrem arquivo por conta própria ==="
php "$ROOT_DIR/tests/extrair_funcoes.php" "$AREA/dominios.php" "${DOMINIOS[@]}" > /dev/null || exit 1

for chamada in file_get_contents file_put_contents fopen; do
  # -w casa a palavra inteira: polaris_json_escrever() menciona
  # file_put_contents no comentário dela, mas ela não está nesta lista.
  ACHADOS="$(grep -c "\b${chamada}(" "$AREA/dominios.php" || true)"
  check "nenhuma chama ${chamada}()" "0" "$ACHADOS"
done

echo ""
echo "=== As três portas existem e continuam sendo as três ==="
for porta in polaris_json_ler polaris_json_escrever polaris_json_transacao; do
  N="$(grep -c "^function ${porta}(" "$ROOT_DIR/polaris.php" || true)"
  check "${porta}() declarada exatamente uma vez" "1" "$N"
done

echo ""
echo "=== Quantos domínios já entram pelas portas ==="
# Não é asserção de qualidade, é um contador visível: quando alguém
# converter mais um domínio, este número sobe e o teste pede que suba
# junto na lista acima. Serve de placar da migração.
echo "    ${#DOMINIOS[@]} funções de domínio cobertas"
check "a lista não encolheu" "1" "$([ "${#DOMINIOS[@]}" -ge 52 ] && echo 1 || echo 0)"

echo ""
if [ "$FAILED" -eq 0 ]; then
  echo "PASS - Porta única de estado (Total: ${CHECKS} checks, 0 failed.)"; exit 0
else
  echo "FAIL - Porta única de estado (Total: ${CHECKS} checks, ${FAILED} failed.)"; exit 1
fi
