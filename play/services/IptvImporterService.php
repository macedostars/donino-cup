<?php
declare(strict_types=1);

namespace Polaris\Play\Services;

use PDO;
use Exception;

/**
 * Serviço de Importação e Agregação Profissional de Listas IPTV / VOD (.m3u / .m3u8)
 * 
 * Permite ao Admin Master colar a URL de uma lista pública/privada (incluindo GitHub / iptv-org)
 * ou o conteúdo de texto bruto M3U. Utiliza cURL com User-Agent de navegador real para evitar
 * bloqueios 403, e expressões regulares robustas com normalização de quebras de linha para
 * capturar os metadados #EXTINF e a URL de streaming correspondente, salvando no MySQL.
 */
class IptvImporterService
{
    private ?PDO $db;

    public function __construct(?PDO $db = null)
    {
        $this->db = $db ?? $this->resolveDb();
    }

    private function resolveDb(): ?PDO
    {
        if (function_exists('polaris_get_db')) {
            $db = polaris_get_db();
            if ($db !== null) {
                return $db;
            }
        }

        $hosts = array_values(array_unique(array_filter([
            getenv('DB_HOST') ?: null,
            '127.0.0.1',
            'localhost',
        ])));
        $user = (string)(getenv('DB_USERNAME') ?: getenv('DB_USER') ?: (defined('DB_USER') ? DB_USER : ''));
        $pass = (string)(getenv('DB_PASSWORD') ?: getenv('DB_PASS') ?: (defined('DB_PASS') ? DB_PASS : ''));
        $name = (string)(getenv('DB_DATABASE') ?: getenv('DB_NAME') ?: (defined('DB_NAME') ? DB_NAME : ''));
        $port = (int)(getenv('DB_PORT') ?: 3306);

        if ($user === '' || $name === '') {
            return null;
        }

        foreach ($hosts as $host) {
            try {
                $dsn = "mysql:host={$host};port={$port};dbname={$name};charset=utf8mb4";
                $pdo = new PDO($dsn, $user, $pass, [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_TIMEOUT => 3,
                ]);
                return $pdo;
            } catch (Exception $e) {
                // Tenta o próximo host
            }
        }
        return null;
    }

    /**
     * Importa uma lista a partir de uma URL externa HTTP/HTTPS usando cURL com User-Agent real
     */
    public function importFromUrl(string $url, ?string $affiliateLink = null): array
    {
        $url = trim($url);
        if ($url === '' || (!str_starts_with($url, 'http://') && !str_starts_with($url, 'https://'))) {
            return ['ok' => false, 'error' => 'URL de lista M3U/M3U8 inválida.'];
        }

        // O servidor busca esta URL. Sem conferir o destino, quem tinha plano
        // com Play fazia o servidor bater em 127.0.0.1 e na rede interna
        // (medido contra o OpenWA da porta 2785) e via o código HTTP que
        // voltou. Cada salto de redirecionamento é conferido de novo, e a
        // conexão vai pro IP conferido (CURLOPT_RESOLVE), sem trocar de DNS
        // no meio. TLS verificado: lista baixada sem verificar certificado
        // pode ser trocada por quem estiver no caminho.
        for ($salto = 0; $salto <= 5; $salto++) {
            $fixo = $this->destinoPublico($url);
            if ($fixo === null) {
                return ['ok' => false, 'error' => 'URL de lista não permitida: o endereço é interno ou não resolve.'];
            }
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_PROTOCOLS      => CURLPROTO_HTTP | CURLPROTO_HTTPS,
                CURLOPT_RESOLVE        => [$fixo],
                CURLOPT_TIMEOUT        => 60,
                CURLOPT_CONNECTTIMEOUT => 15,
                CURLOPT_MAXFILESIZE    => 15 * 1024 * 1024,
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_SSL_VERIFYHOST => 2,
                CURLOPT_ENCODING       => '', // Aceita gzip/deflate automaticamente
                CURLOPT_USERAGENT      => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36',
                CURLOPT_HTTPHEADER     => [
                    'Accept: text/html,application/xhtml+xml,application/xml,text/plain,*/*;q=0.9',
                    'Accept-Language: pt-BR,pt;q=0.9,en-US;q=0.8,en;q=0.7',
                    'Cache-Control: no-cache',
                ],
            ]);

            $content   = curl_exec($ch);
            $httpCode  = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $curlError = curl_error($ch);
            $proximo   = (string)curl_getinfo($ch, CURLINFO_REDIRECT_URL);
            curl_close($ch);
            if ($httpCode >= 300 && $httpCode < 400 && $proximo !== '') {
                $url = $proximo;
                continue;
            }
            break;
        }

        if ($content === false || $httpCode >= 400 || strlen((string)$content) === 0) {
            return [
                'ok'    => false,
                'error' => "Falha ao baixar lista M3U (HTTP {$httpCode}): " . ($curlError ?: 'Resposta vazia ou bloqueada pelo servidor remoto.'),
            ];
        }

        return $this->importFromContent((string)$content, $affiliateLink);
    }

    /**
     * "host:porta:ip" pro CURLOPT_RESOLVE se a URL é http(s) e TODO endereço do
     * host é público; null se não for. IPv4 apenas: host só com IPv6 é recusado.
     */
    private function destinoPublico(string $url): ?string
    {
        $partes = parse_url($url);
        $esquema = strtolower((string)($partes['scheme'] ?? ''));
        $host = (string)($partes['host'] ?? '');
        if (!in_array($esquema, ['http', 'https'], true) || $host === '') {
            return null;
        }
        $porta = (int)($partes['port'] ?? ($esquema === 'https' ? 443 : 80));
        $ips = filter_var($host, FILTER_VALIDATE_IP) ? [$host] : (gethostbynamel($host) ?: []);
        if ($ips === []) {
            return null;
        }
        foreach ($ips as $ip) {
            if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 | FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
                return null;
            }
        }
        return $host . ':' . $porta . ':' . $ips[0];
    }

    /**
     * Quebra e processa o conteúdo da lista .m3u via Regex e insere no banco MySQL
     */
    public function importFromContent(string $m3uContent, ?string $affiliateLink = null): array
    {
        if (strlen($m3uContent) > 15 * 1024 * 1024) {
            return ['ok' => false, 'error' => 'Conteúdo da lista M3U excede o limite de 15 MB.'];
        }

        $affLink = trim((string)($affiliateLink ?? ''));
        if ($affLink !== '' && !str_starts_with($affLink, 'https://')) {
            $affLink = '';
        }

        // 1. Remove UTF-8 BOM se presente
        $content = preg_replace('/^\xEF\xBB\xBF/', '', trim($m3uContent));

        // 2. Normaliza quebras de linha para \n padrão
        $content = str_replace(["\r\n", "\r"], "\n", (string)$content);

        if (trim($content) === '') {
            return ['ok' => false, 'error' => 'Lista vazia ou formato incompatível.'];
        }

        $items = [];

        // 3. Captura robusta via Regex:
        // Encontra #EXTINF:<atributos/título>, ignora linhas de comentários intermediárias (#EXTVLCOPT, #EXTGRP, etc.)
        // e captura a linha da URL de streaming logo abaixo.
        $pattern = '/#EXTINF:[ \t]*([^\n]+)(?:\n[ \t]*#[^\n]*)*\n[ \t]*(https?:\/\/[^\s\n]+)/i';

        preg_match_all($pattern, $content, $matches, PREG_SET_ORDER);

        if (!empty($matches)) {
            foreach ($matches as $m) {
                $extinfLine = trim($m[1]);
                $streamUrl  = trim($m[2]);

                $info = $this->parseExtInf($extinfLine);
                $info['stream_url'] = $streamUrl;
                $items[] = $info;
            }
        }

        // Fallback 4: Se o regex estrito não encontrou itens, usa o analisador linha a linha com tolerância alta
        if (empty($items)) {
            $lines = explode("\n", $content);
            $currentInfo = null;

            foreach ($lines as $line) {
                $line = trim($line);
                if ($line === '') continue;

                if (str_starts_with($line, '#EXTINF:')) {
                    $raw = substr($line, 8);
                    $currentInfo = $this->parseExtInf($raw);
                } elseif (!str_starts_with($line, '#')) {
                    if ($currentInfo !== null && (
                        str_starts_with($line, 'http://') ||
                        str_starts_with($line, 'https://')
                    )) {
                        $currentInfo['stream_url'] = $line;
                        $items[] = $currentInfo;
                        $currentInfo = null;
                    }
                }
            }
        }

        if (empty($items)) {
            return [
                'ok'    => false,
                'error' => 'Nenhum canal ou stream válido (#EXTINF + URL) foi detectado na lista informada.',
            ];
        }

        $ehDev = function_exists('polaris_ambiente_dev') && polaris_ambiente_dev();
        if (!$ehDev) {
            $httpsItems = array_values(array_filter($items, static fn(array $it): bool => str_starts_with(strtolower((string)($it['stream_url'] ?? '')), 'https://')));
            if (!empty($httpsItems)) {
                $items = $httpsItems;
            }
        }

        if (count($items) > 15000) {
            $items = array_slice($items, 0, 15000);
        }

        if (!$this->db) {
            return [
                'ok'           => false,
                'error'        => 'Banco de dados indisponível para salvar os canais importados.',
                'total_parsed' => count($items),
            ];
        }

        // Garante existência da tabela canônica antes da importação
        if (class_exists('\\Polaris\\Play\\Services\\MovieSeederService')) {
            (new MovieSeederService($this->db))->ensureVideosTable($this->db);
        }

        // 5. Salva os itens no MySQL na tabela canônica polaris_videos (em lotes rápidos de 200 linhas)
        $savedCount = 0;
        $errorCount = 0;
        $lastError = null;
        $categoriesMap = [];
        $affVal = $affLink !== '' ? $affLink : null;
        $affTag = '⚡ Recomendação Master • STARS POLARIS 3.0';
        $affTit = 'Acesso Exclusivo Polaris VIP • Cashback PLC';
        $affCta = 'Garantir Acesso ↗';

        $onDup = " ON DUPLICATE KEY UPDATE
            titulo                   = VALUES(titulo),
            tipo                     = VALUES(tipo),
            categoria                = VALUES(categoria),
            pais                     = VALUES(pais),
            thumbnail                = VALUES(thumbnail),
            manifesto_url            = VALUES(manifesto_url),
            link_afiliado_contextual = VALUES(link_afiliado_contextual),
            status                   = 'ready',
            duracao_segundos         = VALUES(duracao_segundos),
            updated_at               = CURRENT_TIMESTAMP";

        try {
            $this->db->beginTransaction();

            foreach (array_chunk($items, 200) as $chunk) {
                $placeholders = [];
                $bindValues = [];
                foreach ($chunk as $item) {
                    $placeholders[] = "(?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'ready', ?)";
                    $bindValues[] = $item['slug'];
                    $bindValues[] = $this->substrSafe((string)$item['titulo'], 0, 255);
                    $bindValues[] = $item['is_live'] ? 'canal' : 'filme';
                    $bindValues[] = $this->substrSafe((string)$item['categoria'], 0, 80);
                    $bindValues[] = $this->substrSafe((string)($item['pais'] ?? 'Brasil'), 0, 60);
                    $bindValues[] = $this->substrSafe((string)$item['logo'], 0, 255);
                    $bindValues[] = $this->substrSafe((string)$item['stream_url'], 0, 500);
                    $bindValues[] = $affVal;
                    $bindValues[] = $affTag;
                    $bindValues[] = $affTit;
                    $bindValues[] = $affCta;
                    $bindValues[] = $item['is_live'] ? 0 : 7200;
                }
                $batchSql = "INSERT INTO polaris_videos (
                    slug, titulo, tipo, categoria, pais, thumbnail, manifesto_url,
                    link_afiliado_contextual, afiliado_tag, afiliado_titulo, afiliado_cta, status, duracao_segundos
                ) VALUES " . implode(', ', $placeholders) . $onDup;

                try {
                    $stmtBatch = $this->db->prepare($batchSql);
                    $stmtBatch->execute($bindValues);
                    foreach ($chunk as $item) {
                        $savedCount++;
                        $categoriesMap[$item['categoria']] = ($categoriesMap[$item['categoria']] ?? 0) + 1;
                    }
                } catch (Exception $batchEx) {
                    // Fallback linha a linha se algum item do lote falhar
                    $singleSql = "INSERT INTO polaris_videos (
                        slug, titulo, tipo, categoria, pais, thumbnail, manifesto_url,
                        link_afiliado_contextual, afiliado_tag, afiliado_titulo, afiliado_cta, status, duracao_segundos
                    ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'ready', ?)" . $onDup;
                    $stmtSingle = $this->db->prepare($singleSql);
                    foreach ($chunk as $item) {
                        try {
                            $stmtSingle->execute([
                                $item['slug'],
                                $this->substrSafe((string)$item['titulo'], 0, 255),
                                $item['is_live'] ? 'canal' : 'filme',
                                $this->substrSafe((string)$item['categoria'], 0, 80),
                                $this->substrSafe((string)($item['pais'] ?? 'Brasil'), 0, 60),
                                $this->substrSafe((string)$item['logo'], 0, 255),
                                $this->substrSafe((string)$item['stream_url'], 0, 500),
                                $affVal,
                                $affTag,
                                $affTit,
                                $affCta,
                                $item['is_live'] ? 0 : 7200,
                            ]);
                            $savedCount++;
                            $categoriesMap[$item['categoria']] = ($categoriesMap[$item['categoria']] ?? 0) + 1;
                        } catch (Exception $e) {
                            $errorCount++;
                            $lastError = $e->getMessage();
                        }
                    }
                }
            }

            if ($savedCount === 0 && $errorCount > 0) {
                if ($this->db->inTransaction()) {
                    $this->db->rollBack();
                }
                return [
                    'ok'           => false,
                    'error'        => 'Falha ao persistir canais IPTV no banco de dados.',
                    'erros'        => $errorCount,
                    'total_parsed' => count($items),
                ];
            }

            if ($this->db->inTransaction()) {
                $this->db->commit();
            }
        } catch (Exception $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            return [
                'ok'           => false,
                'error'        => 'Erro de banco de dados ao importar lista IPTV.',
                'total_parsed' => count($items),
            ];
        }

        return [
            'ok'              => true,
            'total_parsed'    => count($items),
            'total_imported'  => $savedCount,
            'erros'           => $errorCount,
            'categorias'      => $categoriesMap,
            'slugs_importados'=> array_values(array_map(static fn(array $it): string => (string)$it['slug'], $items)),
            'amostra'         => array_slice($items, 0, 5),
        ];
    }

    /**
     * Realiza o parser de uma linha de atributos #EXTINF do padrão IPTV M3U
     */
    private function parseExtInf(string $raw): array
    {
        // Padrão: #EXTINF:-1 tvg-id="..." tvg-name="..." tvg-logo="..." group-title="..." , Nome do Canal
        $logo  = '';
        $group = '';
        $title = '';

        if (preg_match('/tvg-logo="([^"]*)"/i', $raw, $m)) {
            $logo = trim($m[1]);
        }
        if (preg_match('/group-title="([^"]*)"/i', $raw, $m)) {
            $group = trim($m[1]);
        }

        // Título após a última vírgula
        $commaPos = strrpos($raw, ',');
        if ($commaPos !== false) {
            $title = trim(substr($raw, $commaPos + 1));
        }

        if ($title === '') {
            if (preg_match('/tvg-name="([^"]*)"/i', $raw, $m)) {
                $title = trim($m[1]);
            } else {
                $title = 'Canal ' . substr(md5($raw), 0, 6);
            }
        }

        // Categorização inteligente no ecossistema Polaris
        $normGroup = $this->lowerSafe($group);
        $normTitle = $this->lowerSafe($title);

        $categoria = 'Canais Ao Vivo';
        $isLive    = true;

        // Classifica canais IPTV por grupo editorial sem confundir sufixos 1080p/4K com filmes VOD.
        if (
            str_contains($normGroup, 'anima') || str_contains($normGroup, 'anime') ||
            str_contains($normTitle, 'anime')
        ) {
            $categoria = 'Animação';
        } elseif (
            str_contains($normGroup, 'filme') || str_contains($normGroup, 'movie') ||
            str_contains($normGroup, 'vod') || str_contains($normGroup, 'cinema') ||
            str_contains($normGroup, 'lançamento') || str_contains($normGroup, 'lancamento') ||
            str_contains($normTitle, 'pluto tv cine') || str_contains($normTitle, 'cine terror') ||
            str_contains($normTitle, 'filmes suspense') || str_contains($normTitle, 'adrenalina pura')
        ) {
            $categoria = 'Filmes';
        } elseif (
            str_contains($normGroup, 'série') || str_contains($normGroup, 'serie') ||
            str_contains($normGroup, 'temporada') || str_contains($normGroup, 'season') ||
            preg_match('/\bS\d{1,2}E\d{1,2}\b/i', $title)
        ) {
            $categoria = 'Programas de TV';
        } elseif (str_contains($normGroup, 'sport') || str_contains($normGroup, 'esport')) {
            $categoria = 'Esportes';
        } elseif (str_contains($normGroup, 'news') || str_contains($normGroup, 'notíc') || str_contains($normGroup, 'notic') || str_contains($normGroup, 'weather')) {
            $categoria = 'Notícias';
        } elseif (str_contains($normGroup, 'kids') || str_contains($normGroup, 'infantil')) {
            $categoria = 'Infantil';
        } elseif (str_contains($normGroup, 'music') || str_contains($normGroup, 'músic')) {
            $categoria = 'Música';
        } elseif (str_contains($normGroup, 'docum')) {
            $categoria = 'Documentários';
        } elseif (str_contains($normGroup, 'educa') || str_contains($normGroup, 'cultur') || str_contains($normGroup, 'scien')) {
            $categoria = 'Educação & Cultura';
        } elseif (str_contains($normGroup, 'comed') || str_contains($normGroup, 'humo')) {
            $categoria = 'Comédia';
        } elseif (str_contains($normGroup, 'entertain') || str_contains($normGroup, 'entreten') || str_contains($normGroup, 'relax')) {
            $categoria = 'Entretenimento';
        } elseif (str_contains($normGroup, 'relig')) {
            $categoria = 'Religioso';
        } elseif (str_contains($normGroup, 'legisl') || str_contains($normGroup, 'public')) {
            $categoria = 'Público & Legislativo';
        } elseif (
            $group === '' || $normGroup === 'undefined' ||
            str_contains($normGroup, 'general') || str_contains($normGroup, 'classic') ||
            str_contains($normGroup, 'family') || str_contains($normGroup, 'lifestyle') ||
            str_contains($normGroup, 'shop') || str_contains($normGroup, 'travel') ||
            str_contains($normGroup, 'outdoor') || str_contains($normGroup, 'cooking') ||
            str_contains($normGroup, 'business') || str_contains($normGroup, 'auto')
        ) {
            $categoria = 'Canais Ao Vivo';
        } else {
            $categoria = $group;
        }

        // Só mantém thumbnail segura (https:// ou caminho relativo do próprio domínio)
        if ($logo !== '' && !str_starts_with($logo, 'https://') && !str_starts_with($logo, '/')) {
            $logo = '';
        }
        if ($logo === '') {
            $logo = '/icone-512.png';
        }

        // Detecta país pelo código ISO em tvg-id="Canal.XX@..."
        $pais = 'Brasil';
        if (preg_match('/tvg-id="([^"]*)"/i', $raw, $mId)) {
            $tvgIdCore = explode('@', trim($mId[1]))[0];
            if (preg_match('/\.([a-z]{2})$/i', $tvgIdCore, $mCc)) {
                $cc = strtolower($mCc[1]);
                $mapaPaises = [
                    'br' => 'Brasil',
                    'pt' => 'Portugal',
                    'us' => 'EUA',
                    'es' => 'Espanha',
                    'uk' => 'Reino Unido',
                    'gb' => 'Reino Unido',
                    'ar' => 'Argentina',
                    'mx' => 'México',
                    'fr' => 'França',
                    'it' => 'Itália',
                    'de' => 'Alemanha',
                    'ca' => 'Canadá',
                    'cl' => 'Chile',
                    'co' => 'Colômbia',
                    'pe' => 'Peru',
                    'uy' => 'Uruguai',
                    'py' => 'Paraguai',
                    'jp' => 'Japão',
                    'kr' => 'Coreia do Sul',
                    'au' => 'Austrália',
                    'nl' => 'Holanda',
                ];
                $pais = $mapaPaises[$cc] ?? 'Internacional';
            }
        }

        // Gera slug único e sanitizado
        $cleanTitle = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $title) ?: $title;
        $slugBase   = preg_replace('/[^a-z0-9\-]+/i', '-', $this->lowerSafe((string)$cleanTitle));
        $slug       = 'iptv-' . substr(trim((string)$slugBase, '-'), 0, 50) . '-' . substr(md5($title . $raw), 0, 6);

        return [
            'slug'      => $slug,
            'titulo'    => $title,
            'categoria' => $categoria,
            'pais'      => $pais,
            'logo'      => $logo,
            'is_live'   => $isLive,
        ];
    }

    /**
     * Marca como pendentes canais IPTV antigos que saíram da grade ao atualizar a lista oficial.
     */
    public function deactivateStaleIptv(array $activeSlugs): int
    {
        if (!$this->db || count($activeSlugs) < 20) {
            return 0;
        }

        $cleanSlugs = array_values(array_unique(array_filter(array_map(
            static fn($s): string => substr(trim((string)$s), 0, 120),
            $activeSlugs
        ), static fn(string $s): bool => $s !== '')));

        if (count($cleanSlugs) < 20) {
            return 0;
        }

        $placeholders = implode(', ', array_fill(0, count($cleanSlugs), '?'));
        $sql = "UPDATE polaris_videos SET status = 'pending', updated_at = CURRENT_TIMESTAMP WHERE slug LIKE 'iptv-%' AND status = 'ready' AND slug NOT IN ({$placeholders})";
        try {
            $stmt = $this->db->prepare($sql);
            $stmt->execute($cleanSlugs);
            return (int)$stmt->rowCount();
        } catch (Exception $e) {
            return 0;
        }
    }

    private function lowerSafe(string $texto): string
    {
        return function_exists('mb_strtolower') ? mb_strtolower($texto, 'UTF-8') : strtolower($texto);
    }

    private function substrSafe(string $texto, int $inicio, int $limite): string
    {
        return function_exists('mb_substr') ? mb_substr($texto, $inicio, $limite, 'UTF-8') : substr($texto, $inicio, $limite);
    }
}
