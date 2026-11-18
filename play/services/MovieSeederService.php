<?php
declare(strict_types=1);

namespace Polaris\Play\Services;

use PDO;
use Exception;

/**
 * Serviço de Alimentação e Catálogo Automático do Polaris Play (Estilo VidBox)
 *
 * Mapeia metadados completos de lançamentos de cinema, séries, programas de TV e animações:
 * capas em alta definição, sinopses, anos de lançamento, categorias e múltiplos espelhos
 * HLS .m3u8 de alta estabilidade e CORS liberado (Akamai, Mux, Cloudflare, Unified Streaming, etc.)
 */
class MovieSeederService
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
                    PDO::ATTR_TIMEOUT => 2,
                ]);
                return $pdo;
            } catch (Exception $e) {
                // próximo host
            }
        }
        return null;
    }

    /**
     * Catálogo base inicial (mídia própria + acervo verificado em domínio público).
     * Títulos adicionais e canais IPTV são cadastrados na tabela canônica `polaris_videos`.
     */
    public function getSeedList(): array
    {
        $base = [
            [
                'slug'                     => 'starspolaris-abertura',
                'titulo'                   => 'STARS POLARIS: Apresentação do Ecossistema',
                'tipo'                     => 'filme',
                'categoria'                => 'Filmes',
                'ano'                      => 2026,
                'pais'                     => 'Brasil',
                'sinopse'                  => 'Apresentação audiovisual oficial do ecossistema Stars Polaris, arquitetura de inteligência e operações integradas.',
                'thumbnail'                => 'icone-512.png',
                'manifesto_url'            => 'videos/starspolaris-abertura.mp4',
                'espelhos'                 => [
                    ['nome' => 'MP4 Polaris Oficial', 'url' => 'videos/starspolaris-abertura.mp4'],
                ],
                'duracao_segundos'         => 10,
                'link_afiliado_contextual' => '',
                'afiliado_tag'             => 'Stars Polaris',
                'afiliado_titulo'          => 'Planos e Recursos Oficiais Polaris',
                'afiliado_cta'             => 'Ver Planos',
            ],
        ];
        return array_merge($base, $this->loadVerifiedAcervoItems());
    }

    /**
     * Carrega filmes clássicos verificados de acervo-publico.json (Internet Archive)
     */
    private function loadVerifiedAcervoItems(): array
    {
        $candidatos = [
            __DIR__ . '/../../acervo-publico.json',
            __DIR__ . '/../acervo-publico.json',
        ];
        foreach ($candidatos as $arq) {
            if (!is_file($arq)) continue;
            $raw = @file_get_contents($arq);
            $arr = $raw ? json_decode($raw, true) : null;
            if (!is_array($arr)) continue;
            $saida = [];
            foreach ($arr as $t) {
                if (!is_array($t) || empty($t['slug']) || empty($t['video'])) continue;
                $videoUrl = (string)$t['video'];
                if (!str_starts_with($videoUrl, 'https://')) continue;
                $saida[] = [
                    'slug'                     => (string)$t['slug'],
                    'titulo'                   => (string)($t['titulo'] ?? $t['slug']),
                    'tipo'                     => 'filme',
                    'categoria'                => 'Filmes',
                    'ano'                      => (int)($t['ano'] ?? 1968),
                    'pais'                     => 'Domínio Público',
                    'sinopse'                  => trim((string)($t['porque'] ?? $t['resumo'] ?? '')),
                    'thumbnail'                => !empty($t['capa']) ? (string)$t['capa'] : 'icone-512.png',
                    'manifesto_url'            => $videoUrl,
                    'espelhos'                 => [
                        ['nome' => 'Internet Archive HD', 'url' => $videoUrl],
                    ],
                    'duracao_segundos'         => (int)($t['total'] ?? 3600),
                    'link_afiliado_contextual' => '',
                    'afiliado_tag'             => 'Acervo em Domínio Público',
                    'afiliado_titulo'          => 'Preservação Internet Archive',
                    'afiliado_cta'             => 'Ver Planos',
                ];
            }
            if (!empty($saida)) return $saida;
        }
        return [];
    }

    public function ensureVideosTable(PDO $db): void
    {
        $db->exec("
            CREATE TABLE IF NOT EXISTS `polaris_videos` (
                `id` INT AUTO_INCREMENT PRIMARY KEY,
                `slug` VARCHAR(120) NOT NULL UNIQUE,
                `titulo` VARCHAR(255) NOT NULL,
                `tipo` VARCHAR(50) DEFAULT 'filme',
                `categoria` VARCHAR(100) DEFAULT 'Filmes',
                `ano` INT DEFAULT 2026,
                `pais` VARCHAR(100) DEFAULT 'Brasil',
                `temporada` INT NULL,
                `episodio` INT NULL,
                `sinopse` TEXT NULL,
                `thumbnail` VARCHAR(255) NULL,
                `manifesto_url` VARCHAR(500) NULL,
                `espelhos_json` LONGTEXT NULL,
                `link_afiliado_contextual` VARCHAR(255) NULL,
                `afiliado_tag` VARCHAR(100) DEFAULT 'Stars Polaris 3.0',
                `afiliado_titulo` VARCHAR(255) DEFAULT 'Planos Oficiais Polaris',
                `afiliado_cta` VARCHAR(100) DEFAULT 'Ver Planos',
                `status` ENUM('pending', 'processing', 'ready', 'error') DEFAULT 'ready',
                `duracao_segundos` INT DEFAULT 0,
                `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
        ");

        $colsExistentes = [];
        foreach ($db->query('SHOW COLUMNS FROM `polaris_videos`')->fetchAll(PDO::FETCH_ASSOC) as $col) {
            if (!empty($col['Field'])) {
                $colsExistentes[(string)$col['Field']] = true;
            }
        }
        $adicionais = [
            'tipo'          => "VARCHAR(50) DEFAULT 'filme'",
            'ano'           => 'INT DEFAULT 2026',
            'pais'          => "VARCHAR(100) DEFAULT 'Brasil'",
            'temporada'     => 'INT NULL',
            'episodio'      => 'INT NULL',
            'sinopse'       => 'TEXT NULL',
            'espelhos_json' => 'LONGTEXT NULL',
        ];
        foreach ($adicionais as $colName => $colDef) {
            if (!isset($colsExistentes[$colName])) {
                $db->exec("ALTER TABLE `polaris_videos` ADD COLUMN `{$colName}` {$colDef}");
            }
        }
    }

    /**
     * Executa a população da tabela canônica polaris_videos
     */
    public function seed(): array
    {
        if (!$this->db) {
            return [
                'ok' => false,
                'erro' => 'Banco de dados indisponível para semear o catálogo Polaris Play.',
            ];
        }

        $lista = $this->getSeedList();
        $inseridos = 0;

        try {
            $this->ensureVideosTable($this->db);

            $stmt = $this->db->prepare("
                INSERT INTO `polaris_videos` (
                    `slug`, `titulo`, `tipo`, `categoria`, `ano`, `pais`,
                    `temporada`, `episodio`, `sinopse`, `thumbnail`,
                    `manifesto_url`, `espelhos_json`, `link_afiliado_contextual`,
                    `afiliado_tag`, `afiliado_titulo`, `afiliado_cta`, `status`, `duracao_segundos`
                ) VALUES (
                    :slug, :titulo, :tipo, :categoria, :ano, :pais,
                    :temporada, :episodio, :sinopse, :thumbnail,
                    :manifesto_url, :espelhos_json, :link_afiliado,
                    :afiliado_tag, :afiliado_titulo, :afiliado_cta, 'ready', :duracao_segundos
                ) ON DUPLICATE KEY UPDATE
                    `titulo` = VALUES(`titulo`),
                    `tipo` = VALUES(`tipo`),
                    `categoria` = VALUES(`categoria`),
                    `sinopse` = VALUES(`sinopse`),
                    `thumbnail` = VALUES(`thumbnail`),
                    `manifesto_url` = VALUES(`manifesto_url`),
                    `espelhos_json` = VALUES(`espelhos_json`),
                    `link_afiliado_contextual` = VALUES(`link_afiliado_contextual`),
                    `duracao_segundos` = VALUES(`duracao_segundos`),
                    `updated_at` = CURRENT_TIMESTAMP
            ");

            foreach ($lista as $item) {
                $stmt->execute([
                    ':slug'             => $item['slug'],
                    ':titulo'           => $item['titulo'],
                    ':tipo'             => $item['tipo'] ?? 'filme',
                    ':categoria'        => $item['categoria'] ?? 'Filmes',
                    ':ano'              => $item['ano'] ?? 2026,
                    ':pais'             => $item['pais'] ?? 'Brasil',
                    ':temporada'        => $item['temporada'] ?? null,
                    ':episodio'         => $item['episodio'] ?? null,
                    ':sinopse'          => $item['sinopse'] ?? '',
                    ':thumbnail'        => $item['thumbnail'] ?? '',
                    ':manifesto_url'    => $item['manifesto_url'],
                    ':espelhos_json'    => json_encode($item['espelhos'] ?? []),
                    ':link_afiliado'    => $item['link_afiliado_contextual'] ?: null,
                    ':afiliado_tag'     => $item['afiliado_tag'] ?? 'Stars Polaris 3.0',
                    ':afiliado_titulo'  => $item['afiliado_titulo'] ?? 'Planos Oficiais Polaris',
                    ':afiliado_cta'     => $item['afiliado_cta'] ?? 'Ver Planos',
                    ':duracao_segundos' => $item['duracao_segundos'] ?? 3600,
                ]);
                $inseridos++;
            }
        } catch (Exception $e) {
            return [
                'ok'   => false,
                'erro' => 'Erro ao semear catálogo no banco de dados.',
            ];
        }

        return [
            'ok'        => true,
            'total'     => count($lista),
            'inseridos' => $inseridos,
            'mensagem'  => 'Catálogo de mídias semeado com sucesso na tabela polaris_videos.',
        ];
    }

    private function lowerSafe(string $texto): string
    {
        return function_exists('mb_strtolower') ? mb_strtolower($texto, 'UTF-8') : strtolower($texto);
    }

    private function filterCatalogList(array $list, ?string $categoria, ?string $busca): array
    {
        if ($categoria && $categoria !== 'Todos' && $categoria !== 'Lar') {
            $ehCanais = ($categoria === 'TV Brasil (IPTV)' || $categoria === 'Canais Ao Vivo');
            $list = array_values(array_filter($list, function ($item) use ($categoria, $ehCanais) {
                $catItem = (string)($item['categoria'] ?? '');
                $tipoItem = (string)($item['tipo'] ?? '');
                if ($ehCanais) {
                    return $tipoItem === 'canal'
                        || strcasecmp($catItem, 'TV Brasil (IPTV)') === 0
                        || strcasecmp($catItem, 'Canais Ao Vivo') === 0
                        || ($tipoItem !== 'filme' && $tipoItem !== 'serie' && strcasecmp($catItem, 'Filmes') !== 0);
                }
                return strcasecmp($catItem, $categoria) === 0 || strcasecmp($tipoItem, $categoria) === 0;
            }));
        }

        if ($busca) {
            $termo = $this->lowerSafe($busca);
            $list = array_values(array_filter($list, function ($item) use ($termo) {
                return str_contains($this->lowerSafe((string)($item['titulo'] ?? '')), $termo) ||
                       str_contains($this->lowerSafe((string)($item['sinopse'] ?? '')), $termo);
            }));
        }

        return $list;
    }

    private function localManifestExists(string $manifestoUrl): bool
    {
        if ($manifestoUrl === '' || str_starts_with($manifestoUrl, 'http://') || str_starts_with($manifestoUrl, 'https://')) {
            return true;
        }
        $rel = ltrim($manifestoUrl, '/');
        return is_file(__DIR__ . '/../../' . $rel);
    }

    /**
     * Retorna o catálogo filtrado por categoria ou termo de busca
     */
    public function getCatalog(?string $categoria = null, ?string $busca = null): array
    {
        $seedValid = $this->filterCatalogList($this->getSeedList(), $categoria, $busca);
        $mergedBySlug = [];

        if ($this->db) {
            try {
                $sql = "SELECT * FROM `polaris_videos` WHERE `status` = 'ready'";
                $params = [];

                if ($categoria && $categoria !== 'Todos' && $categoria !== 'Lar') {
                    if ($categoria === 'TV Brasil (IPTV)' || $categoria === 'Canais Ao Vivo') {
                        $sql .= " AND (`categoria` IN ('TV Brasil (IPTV)', 'Canais Ao Vivo') OR `tipo` = 'canal' OR (`tipo` <> 'filme' AND `tipo` <> 'serie' AND `categoria` <> 'Filmes' AND `categoria` <> 'Programas de TV'))";
                    } else {
                        $sql .= " AND (`categoria` = :cat OR `tipo` = :tipo_cat)";
                        $params[':cat'] = $categoria;
                        $params[':tipo_cat'] = $categoria;
                    }
                }

                if ($busca) {
                    $sql .= " AND (`titulo` LIKE :busca OR `sinopse` LIKE :busca_sin)";
                    $termoLike = '%' . $busca . '%';
                    $params[':busca'] = $termoLike;
                    $params[':busca_sin'] = $termoLike;
                }

                $sql .= " ORDER BY `id` ASC";
                $stmt = $this->db->prepare($sql);
                $stmt->execute($params);
                $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

                foreach ($rows as $r) {
                    $mUrl = trim((string)($r['manifesto_url'] ?? ''));
                    if (!$this->localManifestExists($mUrl)) {
                        continue;
                    }
                    if (!empty($r['espelhos_json'])) {
                        $r['espelhos'] = json_decode((string)$r['espelhos_json'], true) ?: [];
                    } else {
                        $r['espelhos'] = [['nome' => 'Stream Principal']];
                    }
                    $mergedBySlug[(string)$r['slug']] = $r;
                }
            } catch (Exception $e) {
                // Fallback controlado para itens verificados locais / acervo
            }
        }

        foreach ($seedValid as $sv) {
            $slug = (string)($sv['slug'] ?? '');
            if ($slug !== '' && !isset($mergedBySlug[$slug])) {
                $mergedBySlug[$slug] = $sv;
            }
        }

        return array_values($mergedBySlug);
    }

    /**
     * Busca um título por slug com seus espelhos
     */
    public function getVideoBySlug(string $slug): ?array
    {
        if ($this->db) {
            try {
                $stmt = $this->db->prepare("SELECT * FROM `polaris_videos` WHERE `slug` = :slug LIMIT 1");
                $stmt->execute([':slug' => $slug]);
                $row = $stmt->fetch(PDO::FETCH_ASSOC);
                if ($row && $this->localManifestExists((string)($row['manifesto_url'] ?? ''))) {
                    if (!empty($row['espelhos_json'])) {
                        $row['espelhos'] = json_decode((string)$row['espelhos_json'], true) ?: [];
                    }
                    return $row;
                }
            } catch (Exception $e) {}
        }

        foreach ($this->getSeedList() as $item) {
            if ($item['slug'] === $slug) {
                return $item;
            }
        }
        return null;
    }
}
