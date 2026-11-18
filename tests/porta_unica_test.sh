#!/usr/bin/env bash
# Guarda a porta única de estado — em TODOS os pontos de entrada.
#
# O sistema tem oito programas alcançáveis por URL, não um. Cada um deles
# grava estado nos mesmos arquivos: polaris.php, conectores.php (o webhook
# da MercadoPago), cadastro.php, checkout_self_service.php e api/core/
# (por onde passa todo o tráfego do painel).
#
# Durante um tempo cada um teve a SUA cópia do jeito antigo de ler e
# gravar. O efeito não era teórico: a correção do gasto duplo valia na
# saída do dinheiro e não valia na entrada, porque quem creditava era a
# cópia antiga do webhook. A trava de arquivo do PHP é CONSULTIVA — só
# funciona se todos os escritores pedirem, e um escritor antigo anula a
# proteção de todos os outros.
#
# Este teste existe para que isso não volte. Ele recorta os corpos das
# funções com o tokenizador do PHP e confere que nenhuma abre arquivo por
# conta própria, e que as três portas existem uma vez só.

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
cd "$ROOT_DIR"

echo "=== As três portas existem, uma vez só, e moram em estado.php ==="
for porta in polaris_json_ler polaris_json_escrever polaris_json_transacao; do
  N="$(grep -c "^function ${porta}(" estado.php || true)"
  check "${porta}() declarada em estado.php" "1" "$N"
  # Nenhum outro arquivo pode ter a própria cópia.
  OUTROS="$(grep -l "^function ${porta}(" polaris.php conectores.php cadastro.php \
            checkout_self_service.php api/core/*.php 2>/dev/null | wc -l | tr -d ' ')"
  check "e nenhum outro arquivo redefine ${porta}()" "0" "$OUTROS"
done

echo ""
echo "=== Cada ponto de entrada inclui as portas em vez de copiá-las ==="
for f in polaris.php conectores.php cadastro.php checkout_self_service.php \
         api/core/identidade.php api/core/antifraude.php; do
  N="$(grep -c "require_once.*estado\.php" "$f" || true)"
  # Forma com candidatos (raiz e pasta 3.0): a lista de caminhos termina em
  # estado.php e o require_once usa a variável. Continua sendo inclusão do
  # arquivo compartilhado, não cópia — então conta como uma inclusão.
  if [ "$N" = "0" ] && grep -q "estado\.php'\] as \$candEstado" "$f" && grep -q 'require_once \$candEstado' "$f"; then N=1; fi
  check "$f inclui estado.php" "1" "$N"
done

echo ""
echo "=== Nenhuma função de domínio abre arquivo por conta própria ==="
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
  # --- os que estavam fora e entraram ---
  polaris_atualizar_plano_usuario   polaris_adicionar_saldo_extra
  polaris_conector_ultimo_sucesso   polaris_mp_notificar_admin_revisao
  polaris_ler_precadastros_pub      polaris_autenticar_por_email
  polaris_checkout_ler_precadastros polaris_checkout_salvar_precadastros
  polaris_checkout_ler_planos_usuarios polaris_checkout_registrar_auditoria
  polaris_checkout_detectar_abuso   polaris_core_registrar_falha_login
  polaris_core_ip_bloqueado         polaris_core_ler_admins_extra
  polaris_core_ler_precadastros    polaris_conector_registrar_sucesso
  polaris_conector_ultimo_sucesso  polaris_woo_get
)
php "$ROOT_DIR/tests/extrair_funcoes.php" "$AREA/dominios.php" --sem-dependencias "${DOMINIOS[@]}" > /dev/null || exit 1
for chamada in file_get_contents file_put_contents fopen; do
  ACHADOS="$(grep -c "\b${chamada}(" "$AREA/dominios.php" || true)"
  check "nenhuma chama ${chamada}()" "0" "$ACHADOS"
done

echo ""
echo "=== Placar ==="
echo "    ${#DOMINIOS[@]} funções de domínio cobertas, em 6 arquivos"
check "a lista não encolheu" "1" "$([ "${#DOMINIOS[@]}" -ge 70 ] && echo 1 || echo 0)"

echo ""
if [ "$FAILED" -eq 0 ]; then
  echo "PASS - Porta única de estado (Total: ${CHECKS} checks, 0 failed.)"; exit 0
else
  echo "FAIL - Porta única de estado (Total: ${CHECKS} checks, ${FAILED} failed.)"; exit 1
fi
