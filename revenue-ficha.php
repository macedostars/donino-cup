<?php
declare(strict_types=1);
/**
 * Stars Polaris → Polaris Revenue Engine: ficha de entrada (aplicada no Polaris em 18/11/2026: ação revenue_ficha no polaris.php).
 *
 * Por que existe: a ficha de acesso do Polaris (X-Polaris-Token) é, para quem veio do pré-cadastro, a própria senha da
 * pessoa e não vence. Ela nunca deve sair do Polaris. Em vez disso, o Polaris assina uma ficha curta (2 minutos), de uso
 * único, só para o Revenue Engine, com Ed25519 (libsodium, embutida no PHP 7.2+). O Revenue Engine guarda só a chave pública.
 *
 * Formato: "rvf1.<base64url(json)>.<base64url(assinatura)>", assinatura sobre "rvf1.<base64url(json)>".
 * json: iss=stars-polaris, aud=polaris-revenue-engine, sub=slug, nome, email (se houver), iat, exp, jti.
 */

function polaris_revenue_b64url(string $b): string { return rtrim(strtr(base64_encode($b), '+/', '-_'), '='); }

/** @param array $usuario o $currentUser já autenticado pelo polaris.php (slug, nome, email opcional) */
function polaris_revenue_emitir_ficha(array $usuario, string $chavePrivadaB64, int $validadeS = 120, ?int $agora = null): string {
    $chave = base64_decode($chavePrivadaB64, true);
    if ($chave === false || strlen($chave) !== SODIUM_CRYPTO_SIGN_SECRETKEYBYTES) {
        throw new RuntimeException('chave privada do Revenue Engine inválida');
    }
    if (empty($usuario['slug'])) throw new RuntimeException('usuário sem slug');
    $agora = $agora ?? time();
    $corpo = [
        'iss' => 'stars-polaris',
        'aud' => 'polaris-revenue-engine',
        'sub' => (string) $usuario['slug'],
        'nome' => (string) ($usuario['nome'] ?? $usuario['slug']),
        'iat' => $agora,
        'exp' => $agora + max(30, min($validadeS, 300)),
        'jti' => bin2hex(random_bytes(16)),
    ];
    if (!empty($usuario['email'])) $corpo['email'] = (string) $usuario['email'];
    $base = 'rvf1.' . polaris_revenue_b64url(json_encode($corpo, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    return $base . '.' . polaris_revenue_b64url(sodium_crypto_sign_detached($base, $chave));
}

/** Gera o par de chaves (rodar uma vez, na máquina do dono): php revenue-ficha.php gerar-chaves */
if (PHP_SAPI === 'cli' && realpath($argv[0] ?? '') === __FILE__) {
    $cmd = $argv[1] ?? '';
    if ($cmd === 'gerar-chaves') {
        $par = sodium_crypto_sign_keypair();
        fwrite(STDOUT, "No Polaris (polaris-secrets/config.php), NUNCA no repositório:\n");
        fwrite(STDOUT, "  define('RV_REVENUE_CHAVE_PRIVADA', '" . base64_encode(sodium_crypto_sign_secretkey($par)) . "');\n\n");
        fwrite(STDOUT, "No Revenue Engine (variável de ambiente; é pública, pode ficar no painel do provedor):\n");
        fwrite(STDOUT, "  RV_POLARIS_CHAVE_PUBLICA=" . base64_encode(sodium_crypto_sign_publickey($par)) . "\n");
        exit(0);
    }
    if ($cmd === 'emitir') { // só para testes: php revenue-ficha.php emitir <chave_privada_b64> <slug> <nome> [validade_s] [agora]
        echo polaris_revenue_emitir_ficha(['slug' => $argv[3] ?? '', 'nome' => $argv[4] ?? ''], $argv[2] ?? '', (int) ($argv[5] ?? 120), isset($argv[6]) ? (int) $argv[6] : null);
        exit(0);
    }
    fwrite(STDERR, "uso: php revenue-ficha.php gerar-chaves | emitir <chave> <slug> <nome> [validade] [agora]\n");
    exit(1);
}
