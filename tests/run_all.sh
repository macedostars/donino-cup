#!/usr/bin/env bash
# Roda a suíte inteira do polaris.php num comando só, com resumo e código
# de saída único — pra CI ou pra conferir antes de subir alguma coisa.
#
# As suítes rodam SEMPRE em sequência, nunca em paralelo: cada uma sobe um
# servidor PHP na sua própria porta e usa a própria pasta descartável, mas
# a de concorrência dispara dezenas de processos e competiria por CPU com
# as outras, deixando o resultado instável.
#
# Quase nada precisa de banco: a maioria das ações cobertas não usa
# polaris_db(), que só conecta sob demanda. A exceção é
# rede_social_test.sh (feed/stories/amigos/chat), que fala com um MySQL
# de teste de verdade — suba um antes (ver o cabeçalho daquele arquivo),
# ou essa suíte sozinha falha e o resto roda normal.
#
# Uso: bash tests/run_all.sh

set -uo pipefail

ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
cd "$ROOT_DIR"

TOTAL=0
FALHARAM=0
declare -a RESULTADOS

rodar() {
  local titulo="$1" script="$2"
  TOTAL=$((TOTAL + 1))
  echo ""
  echo "=== ${titulo} ==="
  if bash "$script"; then
    RESULTADOS+=("PASS  ${titulo}")
  else
    RESULTADOS+=("FALHOU  ${titulo}")
    FALHARAM=$((FALHARAM + 1))
  fi
}

echo "=== Sintaxe: php -l em todo PHP do repositório ==="
ERROS_LINT=0
while IFS= read -r arquivo; do
  if ! php -l "$arquivo" > /dev/null 2>&1; then
    echo "FALHA de sintaxe: $arquivo"
    ERROS_LINT=$((ERROS_LINT + 1))
  fi
done < <(find . -name '*.php' -not -path './vendor/*' -not -path './.git/*')
TOTAL=$((TOTAL + 1))
if [ "$ERROS_LINT" -eq 0 ]; then
  echo "PASS - php -l limpo"
  RESULTADOS+=("PASS  Sintaxe (php -l)")
else
  RESULTADOS+=("FALHOU  Sintaxe (php -l) — ${ERROS_LINT} arquivo(s)")
  FALHARAM=$((FALHARAM + 1))
fi

rodar "Auth e permissões"                tests/auth_permissoes_test.sh
rodar "Caminho de dinheiro (rewards)"    tests/rewards_dinheiro_test.sh
rodar "Governança (kill switch, modo, auditoria)" tests/governanca_test.sh
rodar "Porta única de estado"             tests/porta_unica_test.sh
rodar "Estado em arquivo (cifra e limitador)" tests/estado_test.sh
rodar "Entrada real (router, 2 pastas)"  tests/entrada_real_test.sh
rodar "Cliente WooCommerce"              tests/woocommerce_test.sh
rodar "Contexto das decisões"            tests/contexto_decisoes_test.sh
rodar "Robustez quando o disco falha"    tests/robustez_test.sh
rodar "Profundidade do config"          tests/profundidade_config_test.sh
rodar "Painel de Ações do Master"    tests/painel_acoes_test.sh
rodar "Reclassificar Ações"           tests/niveis_acao_test.sh
rodar "Exclusão de conta"                tests/exclusao_conta_test.sh
rodar "Gestão de Perfis Secretos"       tests/perfis_secretos_test.sh
rodar "Erro engolido em Admins e Perfil Secreto" tests/erro_engolido_test.sh
rodar "Contrato tela <-> backend"      tests/tela_backend_test.sh
rodar "Busca de comando e Guia"        tests/busca_guia_test.sh
rodar "Concorrência no caminho de dinheiro" tests/concorrencia_dinheiro_test.sh
rodar "Presença sob concorrência"       tests/presenca_concorrencia_test.sh
rodar "Extrato do Polaris Bank" tests/extrato_bank_test.sh
rodar "Polaris Bank × Mercado Pago (depósito e saque Pix)" tests/saque_pix_mp_test.sh
rodar "Polaris Mart com saldo" tests/mart_saldo_test.sh
rodar "Polaris Mart com afiliados"        tests/mart_afiliado_test.sh
rodar "Migração JSON para Postgres" tests/migracao_postgres_test.sh
rodar "Conciliação MercadoPago" tests/conciliacao_mp_test.sh
rodar "Astra e contexto real" tests/astra_contexto_test.sh
rodar "Benefícios do Polaris Club" tests/club_beneficios_test.sh
rodar "Entrada no Studio e Revenue Engine; ponte do Bank" tests/entrada_satelites_test.sh
rodar "Cache do .htaccess"               tests/htaccess_cache_test.sh
rodar "Arranque do ecossistema"           tests/arranque_ecossistema_test.sh
rodar "Arranque executado no Wine"       tests/arranque_wine_test.sh
rodar "Pacote de implantação"          tests/pacote_test.sh
rodar "Portas visíveis"                 tests/portas_visiveis_test.sh
rodar "Tour do ecossistema"           tests/tour_test.sh
rodar "Vídeos do núcleo"               tests/nucleo_video_test.sh
rodar "Funil de venda"                 tests/funil_venda_test.sh
rodar "Alvos de toque e cabeçalho"    tests/alvos_toque_test.sh
rodar "Log de webhook"                 tests/webhook_log_test.sh
rodar "Landing do funil"               tests/landing_test.sh
rodar "Preço do plano na tela"        tests/preco_plano_test.sh
rodar "Versão e data de build"        tests/versao_build_test.sh
rodar "Termo LGPD e cookies"          tests/lgpd_termos_test.sh
rodar "Jornada de uma conta nova"      tests/jornada_conta_nova_test.sh
rodar "Disciplina do mono"             tests/mono_disciplina_test.sh
rodar "Online e visto por último"      tests/presenca_test.sh
rodar "Arrastar e soltar"              tests/arrastar_soltar_test.sh
rodar "Conversas: renomear e apagar"    tests/conversas_test.sh
rodar "Link de pagamento MercadoPago" tests/mercadopago_link_test.sh
rodar "Privacidade do histórico"    tests/historico_privacidade_test.sh
rodar "Alerta de segurança"          tests/alerta_seguranca_test.sh
rodar "Alertas de segurança na Central" tests/alertas_seguranca_tela_test.sh
rodar "Mart · Catálogo na Central" tests/mart_catalogo_central_test.sh
rodar "Extrato por pessoa na Central" tests/extrato_pessoa_central_test.sh
rodar "Extrato no app" tests/extrato_app_test.sh
rodar "Polaris Mart no app" tests/mart_app_test.sh
rodar "Ferramentas no app" tests/ferramentas_app_test.sh
rodar "Chamadas e OpenWA"            tests/chamadas_openwa_test.sh
rodar "Diretório de chamadas"        tests/chamadas_diretorio_test.sh
rodar "Senha de pré-cadastro só para o master" tests/precadastros_senha_test.sh
rodar "Login do monólito no VMS" tests/vms_login_test.sh
rodar "Posição de criança só para responsável e master" tests/localizacao_criancas_test.sh
rodar "Ciclo real da ponte OpenWA"   tests/openwa_ciclo_test.sh
rodar "Moderação das contas infantis" tests/moderacao_infantil_test.sh
rodar "Modo contínuo"                tests/modo_continuo_test.sh
rodar "Governed Executor"            tests/governed_executor_test.sh
rodar "Governed Executor: aprovação e kill switch" tests/ge_aprovacao_test.sh
rodar "Planilha: validação do caminho" tests/planilha_seguranca_test.sh
rodar "Config documentado"           tests/config_documentado_test.sh
rodar "Conhecimento do Polaris"      tests/conhecimento_polaris_test.sh
rodar "Hierarquia tipográfica"           tests/tipografia_test.sh
rodar "Título de tela"                   tests/titulo_de_tela_test.sh
rodar "Cartão de pessoa"                 tests/cartao_pessoa_test.sh
rodar "Botão principal"                  tests/botao_principal_test.sh
rodar "Balão de mensagem"                tests/balao_mensagem_test.sh
rodar "Régua de ícone"                   tests/regua_icone_test.sh
rodar "Mapa das câmeras"                 tests/mapa_cameras_test.sh
rodar "Persistência das ações que gravam" tests/persistencia_acoes_test.sh
rodar "Crescimento do estado"            tests/crescimento_estado_test.sh
rodar "Tetos por plano"                 tests/tetos_por_plano_test.sh
rodar "Custo carimbado por plano"      tests/custo_por_plano_test.sh
rodar "Polaris Play"                     tests/play_test.sh
rodar "Acervo em domínio público"      tests/acervo_test.sh
rodar "Menu + e nome do modelo"          tests/menu_mais_e_modelo_test.sh
rodar "Conteúdo dos guias"               tests/guias_conteudo_test.sh
rodar "Recompensas"                      tests/recompensas_test.sh
rodar "Grupos do menu"                    tests/menu_grupos_test.sh
rodar "Rede social: Feed/Stories, Amigos e Chat privado" tests/rede_social_test.sh
rodar "Comércio autônomo: pedidos, prateleira única com o Mart, pagar com saldo" tests/comercio_autonomo_test.sh
rodar "Dropshipping: hub só Brasil, importação em 1 clique, fila de envio à CJ" tests/dropshipping_test.sh
rodar "Moderação da rede social" tests/moderacao_social_test.sh
rodar "Moderação: um cartão por alvo" tests/moderacao_agrupar_test.sh
rodar "Central Master no celular" tests/central_responsiva_test.sh
rodar "Registro de agentes" tests/agentes_registro_test.sh
rodar "Agente de vendas (rascunho): escolha e texto" tests/vendas_rascunho_test.sh
rodar "Agente de vendas (rascunho): fluxo completo" tests/vendas_rascunho_fluxo_test.sh
rodar "Vídeo de divulgação: webhook, teto e entrada" tests/studio_mart_test.sh
rodar "Vitrine do Mart: esgotado sai sozinho" tests/mart_vitrine_test.sh
rodar "Agente de e-mail: triagem" tests/agentes_triagem_email_test.sh
rodar "Agente de WhatsApp: triagem" tests/agentes_triagem_whatsapp_test.sh
rodar "Caixa de triagem na Central" tests/agentes_triagem_tela_test.sh
rodar "Vigia de serviços e Piloto do dia" tests/agentes_piloto_vigia_test.sh
rodar "Piloto do dia com banco" tests/agentes_piloto_db_test.sh
rodar "Piloto e Vigia na Central" tests/agentes_piloto_vigia_tela_test.sh
rodar "Fila de aprovações e permissões" tests/agentes_aprovacao_test.sh
rodar "Aprovações e permissões na Central" tests/agentes_aprovacao_tela_test.sh
rodar "Rascunho no meu estilo" tests/agentes_estilo_test.sh
rodar "Responder no meu estilo na Central" tests/agentes_estilo_tela_test.sh
rodar "Arquivador de comprovantes" tests/agentes_comprovantes_test.sh
rodar "Comprovantes na Central" tests/agentes_comprovantes_tela_test.sh
rodar "Livro de lançamentos e fechamento mensal" tests/agentes_fechamento_test.sh
rodar "Fechamento mensal na Central" tests/agentes_fechamento_tela_test.sh
rodar "Analisador de ganchos e funil" tests/agentes_funil_test.sh
rodar "Ganchos e funil na Central" tests/agentes_funil_tela_test.sh
rodar "Radar de concorrentes" tests/agentes_radar_test.sh
rodar "Radar de concorrentes na Central" tests/agentes_radar_tela_test.sh
rodar "Briefing de agenda" tests/agentes_agenda_test.sh
rodar "Briefing de agenda na Central" tests/agentes_agenda_tela_test.sh
rodar "Pós-reunião/ligação" tests/agentes_posreuniao_test.sh
rodar "Pós-reunião na Central" tests/agentes_posreuniao_tela_test.sh
rodar "Painel em vidro na Central" tests/painel_glass_test.sh
rodar "Gateway de chamadas" tests/chamada_gateway_test.sh
rodar "Contraste dos temas" tests/contraste_temas_test.sh
rodar "Insumo de IA e reserva" tests/insumo_ia_test.sh
rodar "Nome do dono fora das telas" tests/nome_do_dono_test.sh
rodar "Nome no prompt da IA" tests/nome_no_prompt_test.sh
rodar "Saldo extra em USD" tests/saldo_extra_test.sh
rodar "Token do Agora (satélite)" tests/token_agora_test.sh

echo ""
echo "================= RESUMO ================="
for linha in "${RESULTADOS[@]}"; do echo "$linha"; done
echo "=========================================="
echo "${TOTAL} suítes rodadas, ${FALHARAM} falharam."
exit $((FALHARAM > 0))
