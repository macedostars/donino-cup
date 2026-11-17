<?php
declare(strict_types=1);

/**
 * STARS POLARIS — PROTEÇÃO INFANTIL (regra única, usada pelo gateway e pelo backend original)
 *
 * Decisão do dono (03/11/2026): conta de criança NÃO acessa os módulos bloqueados. O Master escolhe só como o menu
 * se comporta para a criança:
 *   'restrito' (padrão) → a criança vê apenas o que é para ela; os módulos bloqueados nem aparecem;
 *   'visivel'           → todo mundo vê todos os módulos, mas para a criança os bloqueados aparecem com cadeado.
 * Nos dois modos o SERVIDOR recusa as ações dos módulos bloqueados para conta de criança (a tela é só a vitrine
 * da regra; a regra mora aqui).
 *
 * O que NÃO é bloqueado de propósito: o chat com o Polaris, jogos, radar/simulador e
 * comunidade (já moderada para criança). Localização ao vivo, Bank, Mart, Play e Chamadas
 * permanecem protegidos no servidor para contas de criança.
 */

if (!function_exists('polaris_pi_modulos')) {

    /** Calcula a idade em anos completos a partir de YYYY-MM-DD (America/Sao_Paulo). */
    function polaris_pi_calcular_idade(?string $nascimento): ?int
    {
        if (!is_string($nascimento)) return null;
        $nascimento = trim($nascimento);
        if ($nascimento === '') return null;
        $tz = new DateTimeZone('America/Sao_Paulo');
        $data = DateTimeImmutable::createFromFormat('!Y-m-d', $nascimento, $tz);
        if (!$data || $data->format('Y-m-d') !== $nascimento) return null;
        if ((int)$data->format('Y') < 1900) return null;
        $hoje = new DateTimeImmutable('today', $tz);
        if ($data > $hoje->modify('+1 day')) return null;
        if ($data > $hoje) return 0;
        return (int)$data->diff($hoje)->y;
    }

    /** Faixa oficial da Classificação Indicativa Brasileira (Ministério da Justiça / ECA). */
    function polaris_pi_faixa_etaria(?int $idade): string
    {
        if ($idade === null) return 'Livre';
        if ($idade < 10) return 'Livre';
        if ($idade < 12) return '10 anos';
        if ($idade < 14) return '12 anos';
        if ($idade < 16) return '14 anos';
        if ($idade < 18) return '16 anos';
        return '18 anos';
    }

    /** Deriva idade, faixa etária e trava legal ('crianca' < 18 anos) a partir do cadastro. */
    function polaris_pi_aplicar_idade(array $usuario): array
    {
        $idade = isset($usuario['nascimento']) && is_string($usuario['nascimento'])
            ? polaris_pi_calcular_idade($usuario['nascimento'])
            : null;
        if ($idade === null && isset($usuario['idade']) && is_numeric($usuario['idade'])) {
            $idade = max(0, (int)$usuario['idade']);
        }
        if ($idade === null && isset($usuario['cg_idade_declarada']) && is_numeric($usuario['cg_idade_declarada'])) {
            $idade = max(0, (int)$usuario['cg_idade_declarada']);
        }
        $ehCrianca = !empty($usuario['crianca']) || ($idade !== null && $idade < 18);
        if ($idade !== null) {
            $usuario['idade'] = $idade;
            $usuario['cg_idade_declarada'] = $idade;
            $usuario['faixa_etaria'] = polaris_pi_faixa_etaria($idade);
        } elseif ($ehCrianca) {
            $usuario['faixa_etaria'] = $usuario['faixa_etaria'] ?? 'Livre';
        }
        $usuario['crianca'] = $ehCrianca;
        return $usuario;
    }

    /** módulo => ações do servidor que pertencem a ele (só o que um adulto usa e uma criança não deve usar) */
    function polaris_pi_modulos(): array
    {
        return [
            'bank' => [
                'carteira', 'wallet', 'pix_deposito', 'depositar_pix', 'pix_saque', 'sacar_pix', 'pix_liquidar',
                'transferir', 'transfer', 'meu_extrato', 'comprovantes_listar', 'comprovante_baixar',
            ],
            'mart' => [
                'mart_catalogo', 'mart_comprar', 'comprar_servico', 'comprar_saldo_extra', 'checkout_self_service',
                'mp_criar_link_pagamento', 'mp_criar_pagamento_pix', 'mp_criar_pagamento_cartao', 'mp_criar_checkout_unico',
            ],
            'play' => [
                'play_verificar_acesso', 'obter_stream', 'get_stream_url', 'status_transcode', 'play_catalogo',
                'listar_videos', 'play_listar', 'play_marcar', 'play_seeder', 'seeder_executar',
                'importar_iptv', 'play_importar_m3u', 'play_importar_lista', 'acervo_listar', 'acervo_marcar',
            ],
            'live-location' => [
                'ver_localizacoes', 'live_location_disponivel', 'maps_chave_publica',
                'live_location_verificar_acesso', 'atualizar_localizacao',
            ],
            'chamadas' => [
                'chamada_verificar_acesso', 'verificar_acesso', 'chamada_listar_pessoas', 'listar_pessoas',
                'chamadas_disponivel', 'chamada_tocar', 'chamada_token_agora',
                'notificar_whatsapp_chamada', 'disparar_template_pos_chamada',
            ],
        ];
    }

    function polaris_pi_padrao(): array
    {
        return ['modo' => 'restrito', 'bloqueados' => array_keys(polaris_pi_modulos()), 'atualizado_em' => null, 'atualizado_por' => null];
    }

    function polaris_pi_arquivo(): ?string
    {
        return defined('POLARIS_SECRETS_DIR') ? POLARIS_SECRETS_DIR . '/protecao-infantil.json' : null;
    }

    /** configuração atual; arquivo ausente ou inválido = padrão (o mais protetor) */
    function polaris_pi_config(): array
    {
        $cfg = polaris_pi_padrao();
        $arq = polaris_pi_arquivo();
        if ($arq && is_file($arq)) {
            $lido = json_decode((string)@file_get_contents($arq), true);
            if (is_array($lido)) {
                if (in_array($lido['modo'] ?? '', ['restrito', 'visivel'], true)) $cfg['modo'] = $lido['modo'];
                if (isset($lido['bloqueados']) && is_array($lido['bloqueados'])) {
                    $cfg['bloqueados'] = array_values(array_intersect(array_keys(polaris_pi_modulos()), $lido['bloqueados']));
                }
                $cfg['atualizado_em'] = $lido['atualizado_em'] ?? null;
                $cfg['atualizado_por'] = $lido['atualizado_por'] ?? null;
            }
        }
        return $cfg;
    }

    function polaris_pi_salvar(string $modo, array $bloqueados, string $quem): array
    {
        if (!in_array($modo, ['restrito', 'visivel'], true)) throw new InvalidArgumentException('modo inválido');
        $validos = array_keys(polaris_pi_modulos());
        $cfg = [
            'modo' => $modo,
            'bloqueados' => array_values(array_intersect($validos, array_map('strval', $bloqueados))),
            'atualizado_em' => date('c'),
            'atualizado_por' => $quem,
        ];
        $arq = polaris_pi_arquivo();
        if (!$arq || @file_put_contents($arq, json_encode($cfg, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT), LOCK_EX) === false) {
            throw new RuntimeException('não consegui gravar a configuração');
        }
        return $cfg;
    }

    /** módulo bloqueado ao qual a ação pertence, ou null se a ação é livre para criança */
    function polaris_pi_modulo_bloqueado(string $acao): ?string
    {
        $cfg = polaris_pi_config();
        foreach (polaris_pi_modulos() as $mod => $acoes) {
            if (in_array($mod, $cfg['bloqueados'], true) && in_array($acao, $acoes, true)) return $mod;
        }
        return null;
    }

    /** responde 403 e encerra se for criança tentando uma ação de módulo bloqueado */
    function polaris_pi_barrar(bool $ehCrianca, string $acao): void
    {
        if (!$ehCrianca || $acao === '') return;
        $mod = polaris_pi_modulo_bloqueado($acao);
        if ($mod === null) return;
        if (!headers_sent()) {
            http_response_code(403);
            header('Content-Type: application/json; charset=utf-8');
        }
        echo json_encode([
            'ok' => false,
            'error' => 'Este módulo não está disponível para contas de criança.',
            'bloqueado_para_crianca' => true,
            'modulo' => $mod,
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }
}
