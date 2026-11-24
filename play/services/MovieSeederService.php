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
                'titulo'                   => 'Stars Polaris: O Começo da Jornada',
                'tipo'                     => 'filme',
                'categoria'                => 'Filmes',
                'ano'                      => 2026,
                'pais'                     => 'Brasil',
                'sinopse'                  => 'Curta-metragem oficial de abertura da plataforma Stars Polaris em alta definição.',
                'thumbnail'                => 'polaris-portal/polaris-play.webp',
                'manifesto_url'            => 'videos/starspolaris-abertura.mp4',
                'espelhos'                 => [
                    ['nome' => 'Sinal Principal HD', 'url' => 'videos/starspolaris-abertura.mp4'],
                ],
                'duracao_segundos'         => 10,
                'link_afiliado_contextual' => '',
                'afiliado_tag'             => 'Stars Polaris',
                'afiliado_titulo'          => 'Planos e Recursos Oficiais Polaris',
                'afiliado_cta'             => 'Ver Planos',
            ],
            [
                'slug'                     => 'matrix-reloaded-2026',
                'titulo'                   => 'Conexão Neural: Além do Horizonte',
                'tipo'                     => 'filme',
                'categoria'                => 'Filmes',
                'ano'                      => 2026,
                'pais'                     => 'Brasil',
                'sinopse'                  => 'Ficção científica sobre redes neurais e o despertar de uma nova fronteira digital.',
                'thumbnail'                => 'polaris-portal/nucleo.webp',
                'manifesto_url'            => 'https://test-streams.mux.dev/pts_shift/master.m3u8',
                'espelhos'                 => [
                    ['nome' => 'Sinal Principal HD', 'url' => 'https://test-streams.mux.dev/pts_shift/master.m3u8'],
                    ['nome' => 'Sinal Alternativo', 'url' => 'https://test-streams.mux.dev/x36xhzz/x36xhzz.m3u8'],
                    ['nome' => 'Sinal Cinema', 'url' => 'https://demo.unified-streaming.com/k8s/features/stable/video/tears-of-steel/tears-of-steel.ism/.m3u8'],
                ],
                'duracao_segundos'         => 8100,
                'link_afiliado_contextual' => '',
                'afiliado_tag'             => 'Stars Polaris 3.0',
                'afiliado_titulo'          => 'Arquitetura Multiplataforma',
                'afiliado_cta'             => 'Ver Planos',
            ],
            [
                'slug'                     => 'tears-of-steel-scifi',
                'titulo'                   => 'Lágrimas de Aço (Tears of Steel)',
                'tipo'                     => 'filme',
                'categoria'                => 'Filmes',
                'ano'                      => 2024,
                'pais'                     => 'Holanda',
                'sinopse'                  => 'Em uma Amsterdã futurista, um grupo de cientistas e guerreiros tenta alterar o passado para salvar a humanidade.',
                'thumbnail'                => 'polaris-portal/area-de-jogos.webp',
                'manifesto_url'            => 'https://demo.unified-streaming.com/k8s/features/stable/video/tears-of-steel/tears-of-steel.ism/.m3u8',
                'espelhos'                 => [
                    ['nome' => 'Sinal Principal HD', 'url' => 'https://demo.unified-streaming.com/k8s/features/stable/video/tears-of-steel/tears-of-steel.ism/.m3u8'],
                    ['nome' => 'Sinal Alternativo', 'url' => 'https://test-streams.mux.dev/x36xhzz/x36xhzz.m3u8'],
                ],
                'duracao_segundos'         => 734,
                'link_afiliado_contextual' => '',
                'afiliado_tag'             => 'Creative Commons · Blender',
                'afiliado_titulo'          => 'Cinema Aberto em Alta Definição',
                'afiliado_cta'             => 'Ver Planos',
            ],
            [
                'slug'                     => 'masterclass-osiris-global',
                'titulo'                   => 'Operação Horizonte: Olhos no Céu',
                'tipo'                     => 'filme',
                'categoria'                => 'Filmes',
                'ano'                      => 2026,
                'pais'                     => 'Brasil',
                'sinopse'                  => 'Documentário especial sobre monitoramento orbital, defesa climática e resposta rápida a eventos extremos.',
                'thumbnail'                => 'polaris-portal/radar-stars-polaris.webp',
                'manifesto_url'            => 'videos/starspolaris-abertura.mp4',
                'espelhos'                 => [
                    ['nome' => 'Sinal Principal HD', 'url' => 'videos/starspolaris-abertura.mp4'],
                ],
                'duracao_segundos'         => 5400,
                'link_afiliado_contextual' => '',
                'afiliado_tag'             => 'OSIRIS Global',
                'afiliado_titulo'          => 'Monitoramento e Telemetria',
                'afiliado_cta'             => 'Ver Planos',
            ],
            [
                'slug'                     => 'sentinel-serie-ep1',
                'titulo'                   => 'Sentinel — Episódio 1: O Despertar',
                'tipo'                     => 'serie',
                'categoria'                => 'Programas de TV',
                'ano'                      => 2026,
                'pais'                     => 'Brasil',
                'temporada'                => 1,
                'episodio'                 => 1,
                'sinopse'                  => 'Primeiro episódio da série Sentinel: a descoberta de uma anomalia global dá início a uma corrida contra o tempo.',
                'thumbnail'                => 'polaris-portal/guias.webp',
                'manifesto_url'            => 'https://demo.unified-streaming.com/k8s/features/stable/video/tears-of-steel/tears-of-steel.ism/.m3u8',
                'espelhos'                 => [
                    ['nome' => 'Sinal Principal HD', 'url' => 'https://demo.unified-streaming.com/k8s/features/stable/video/tears-of-steel/tears-of-steel.ism/.m3u8'],
                    ['nome' => 'Sinal Alternativo', 'url' => 'https://test-streams.mux.dev/x36xhzz/x36xhzz.m3u8'],
                ],
                'duracao_segundos'         => 3120,
                'link_afiliado_contextual' => '',
                'afiliado_tag'             => 'Governed Executor',
                'afiliado_titulo'          => 'Operação Auditável Polaris',
                'afiliado_cta'             => 'Ver Planos',
            ],
            [
                'slug'                     => 'sentinel-serie-ep2',
                'titulo'                   => 'Sentinel — Episódio 2: Linha de Fronteira',
                'tipo'                     => 'serie',
                'categoria'                => 'Programas de TV',
                'ano'                      => 2026,
                'pais'                     => 'Brasil',
                'temporada'                => 1,
                'episodio'                 => 2,
                'sinopse'                  => 'Segundo episódio da série Sentinel: a equipe atravessa a zona de silêncio em busca da estação perdida.',
                'thumbnail'                => 'polaris-portal/live-location.webp',
                'manifesto_url'            => 'https://test-streams.mux.dev/pts_shift/master.m3u8',
                'espelhos'                 => [
                    ['nome' => 'Sinal Principal HD', 'url' => 'https://test-streams.mux.dev/pts_shift/master.m3u8'],
                    ['nome' => 'Sinal Alternativo', 'url' => 'https://test-streams.mux.dev/x36xhzz/x36xhzz.m3u8'],
                ],
                'duracao_segundos'         => 2940,
                'link_afiliado_contextual' => '',
                'afiliado_tag'             => 'Conectores Oficiais',
                'afiliado_titulo'          => 'Integrações de Produção',
                'afiliado_cta'             => 'Ver Planos',
            ],
            [
                'slug'                     => 'sentinel-serie-t1-ep3',
                'titulo'                   => 'Sentinel — Episódio 3: Protocolo Final',
                'tipo'                     => 'serie',
                'categoria'                => 'Programas de TV',
                'ano'                      => 2026,
                'pais'                     => 'Brasil',
                'temporada'                => 1,
                'episodio'                 => 3,
                'sinopse'                  => 'Episódio decisivo da primeira temporada de Sentinel: o confronto final para restaurar a rede global.',
                'thumbnail'                => 'polaris-portal/operacao.webp',
                'manifesto_url'            => 'https://test-streams.mux.dev/x36xhzz/x36xhzz.m3u8',
                'espelhos'                 => [
                    ['nome' => 'Sinal Principal HD', 'url' => 'https://test-streams.mux.dev/x36xhzz/x36xhzz.m3u8'],
                    ['nome' => 'Sinal Alternativo', 'url' => 'https://demo.unified-streaming.com/k8s/features/stable/video/tears-of-steel/tears-of-steel.ism/.m3u8'],
                ],
                'duracao_segundos'         => 3420,
                'link_afiliado_contextual' => '',
                'afiliado_tag'             => 'Segurança Bancária Nível 4',
                'afiliado_titulo'          => 'Certificação Contínua Polaris',
                'afiliado_cta'             => 'Ver Planos',
            ],
            [
                'slug'                     => 'sintel-o-dragao-dourado',
                'titulo'                   => 'Sintel: O Dragão Dourado',
                'tipo'                     => 'animacao',
                'categoria'                => 'Animação',
                'ano'                      => 2023,
                'pais'                     => 'Holanda',
                'sinopse'                  => 'Uma jovem guerreira viaja por montanhas congeladas em busca de seu amigo dragão nesta premiada animação em 3D.',
                'thumbnail'                => 'polaris-portal/chamadas.webp',
                'manifesto_url'            => 'https://test-streams.mux.dev/pts_shift/master.m3u8',
                'espelhos'                 => [
                    ['nome' => 'Sinal Principal HD', 'url' => 'https://test-streams.mux.dev/pts_shift/master.m3u8'],
                    ['nome' => 'Sinal Alternativo', 'url' => 'https://test-streams.mux.dev/x36xhzz/x36xhzz.m3u8'],
                ],
                'duracao_segundos'         => 888,
                'link_afiliado_contextual' => '',
                'afiliado_tag'             => 'Arte Digital · Animação 3D',
                'afiliado_titulo'          => 'Estúdio de Animação Aberta',
                'afiliado_cta'             => 'Ver Planos',
            ],
            [
                'slug'                     => 'big-buck-bunny-aventura',
                'titulo'                   => 'Big Buck Bunny: A Revanche da Floresta',
                'tipo'                     => 'animacao',
                'categoria'                => 'Animação',
                'ano'                      => 2024,
                'pais'                     => 'Internacional',
                'sinopse'                  => 'Clássico premiado em Creative Commons da Blender Foundation sobre um coelho gigante que defende a floresta.',
                'thumbnail'                => 'polaris-portal/polaris-community.webp',
                'manifesto_url'            => 'https://test-streams.mux.dev/x36xhzz/x36xhzz.m3u8',
                'espelhos'                 => [
                    ['nome' => 'Mux 4K HLS', 'url' => 'https://test-streams.mux.dev/x36xhzz/x36xhzz.m3u8'],
                    ['nome' => 'Unified Streaming', 'url' => 'https://demo.unified-streaming.com/k8s/features/stable/video/tears-of-steel/tears-of-steel.ism/.m3u8'],
                ],
                'duracao_segundos'         => 596,
                'link_afiliado_contextual' => '',
                'afiliado_tag'             => 'Clássico Open Source',
                'afiliado_titulo'          => 'Creative Commons em Ultra HD',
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
            $capasLocais = [
                'polaris-portal/live-location.webp',
                'polaris-portal/guias.webp',
                'polaris-portal/chamadas.webp',
                'polaris-portal/polaris-community.webp',
                'polaris-portal/operacao.webp',
            ];
            $saida = [];
            $idxCapa = 0;
            foreach ($arr as $t) {
                if (!is_array($t) || empty($t['slug']) || empty($t['video'])) continue;
                $videoUrl = (string)$t['video'];
                if (!str_starts_with($videoUrl, 'https://')) continue;
                $capaLocal = $capasLocais[$idxCapa % count($capasLocais)];
                $idxCapa++;
                $saida[] = [
                    'slug'                     => (string)$t['slug'],
                    'titulo'                   => (string)($t['titulo'] ?? $t['slug']),
                    'tipo'                     => 'filme',
                    'categoria'                => 'Filmes',
                    'ano'                      => (int)($t['ano'] ?? 1968),
                    'pais'                     => 'Clássicos do Cinema',
                    'sinopse'                  => trim((string)($t['porque'] ?? $t['resumo'] ?? '')),
                    'thumbnail'                => $capaLocal,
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
                    `temporada` = VALUES(`temporada`),
                    `episodio` = VALUES(`episodio`),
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
        if ($categoria && !in_array($categoria, ['Todos', 'Lar', 'Início', 'Inicio'], true)) {
            $normFiltro = $this->lowerSafe(trim($categoria));
            $ehTvBrasil = ($normFiltro === 'tv brasil');
            $ehCanais = in_array($normFiltro, ['tv ao vivo', 'tv mundial', 'tv brasil (iptv)', 'canais ao vivo', 'canais'], true);
            $ehFilmes = ($normFiltro === 'filmes');
            $ehSeries = in_array($normFiltro, ['programas de tv', 'séries', 'series', 'séries & tv', 'series & tv'], true);
            $ehAnimacao = ($normFiltro === 'animação' || $normFiltro === 'animacao');

            $list = array_values(array_filter($list, function ($item) use ($categoria, $ehTvBrasil, $ehCanais, $ehFilmes, $ehSeries, $ehAnimacao) {
                $catItem = (string)($item['categoria'] ?? '');
                $tipoItem = (string)($item['tipo'] ?? '');
                $paisItem = (string)($item['pais'] ?? 'Brasil');
                $normCat = $this->lowerSafe($catItem);
                $normTipo = $this->lowerSafe($tipoItem);

                if ($ehTvBrasil) {
                    return ($normTipo === 'canal' || str_starts_with((string)($item['slug'] ?? ''), 'iptv-'))
                        && (strcasecmp($paisItem, 'Brasil') === 0 || $paisItem === '');
                }
                if ($ehCanais) {
                    return $normTipo === 'canal'
                        || strcasecmp($catItem, 'TV Brasil (IPTV)') === 0
                        || strcasecmp($catItem, 'Canais Ao Vivo') === 0;
                }
                if ($ehFilmes) {
                    return $normTipo === 'filme'
                        || str_contains($normCat, 'filme')
                        || str_contains($normCat, 'movie')
                        || strcasecmp($catItem, 'Masterclasses') === 0;
                }
                if ($ehSeries) {
                    return $normTipo === 'serie'
                        || str_contains($normCat, 'programas de tv')
                        || str_contains($normCat, 'série')
                        || str_contains($normCat, 'serie');
                }
                if ($ehAnimacao) {
                    return $normTipo === 'animacao'
                        || str_contains($normCat, 'anima')
                        || str_contains($normCat, 'cartoon');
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
        $allSeed = $this->getSeedList();
        $seedBySlug = [];
        foreach ($allSeed as $sItem) {
            if (!empty($sItem['slug'])) {
                $seedBySlug[(string)$sItem['slug']] = $sItem;
            }
        }
        $seedValid = $this->filterCatalogList($allSeed, $categoria, $busca);
        $mergedBySlug = [];

        if ($this->db) {
            try {
                if (!$categoria && !$busca) {
                    $stmtChk = $this->db->prepare(
                        "SELECT
                            SUM(CASE WHEN `slug` NOT LIKE 'iptv-%' AND (`thumbnail` IS NULL OR `thumbnail` = '' OR `thumbnail` = 'icone-512.png') THEN 1 ELSE 0 END) AS old_vod,
                            COUNT(DISTINCT CASE WHEN `slug` LIKE 'iptv-%' THEN `pais` END) AS distinct_paises,
                            SUM(CASE WHEN `slug` LIKE 'iptv-%' THEN 1 ELSE 0 END) AS total_iptv
                         FROM `polaris_videos` WHERE `status` = 'ready'"
                    );
                    if ($stmtChk && $stmtChk->execute()) {
                        $chkRow = $stmtChk->fetch(PDO::FETCH_ASSOC);
                        if (is_array($chkRow)) {
                            if ((int)($chkRow['old_vod'] ?? 0) > 0) {
                                $this->seed();
                            }
                            if (((int)($chkRow['total_iptv'] ?? 0) < 8000 || (int)($chkRow['distinct_paises'] ?? 0) <= 2) && class_exists(\Polaris\Play\Services\IptvImporterService::class)) {
                                @set_time_limit(120);
                                $imp = new \Polaris\Play\Services\IptvImporterService($this->db);
                                $imp->importFromUrl('https://iptv-org.github.io/iptv/index.m3u');
                                $imp->importFromUrl('https://iptv-org.github.io/iptv/countries/br.m3u');
                            }
                        }
                    }
                }
            } catch (\Throwable $e) {
                // Ignora se tabela ainda não existir ou conexão estiver offline nos testes locais
            }

            try {
                $sql = "SELECT * FROM `polaris_videos` WHERE `status` = 'ready'";
                $params = [];

                if ($categoria && !in_array($categoria, ['Todos', 'Lar', 'Início', 'Inicio'], true)) {
                    $normFiltro = $this->lowerSafe(trim($categoria));
                    if ($normFiltro === 'tv brasil') {
                        $sql .= " AND (`tipo` = 'canal' OR `slug` LIKE 'iptv-%') AND (`pais` = 'Brasil' OR `pais` IS NULL OR `pais` = '')";
                    } elseif (in_array($normFiltro, ['tv ao vivo', 'tv mundial', 'tv brasil (iptv)', 'canais ao vivo', 'canais'], true)) {
                        $sql .= " AND (`categoria` IN ('TV Brasil (IPTV)', 'Canais Ao Vivo') OR `tipo` = 'canal' OR (`tipo` <> 'filme' AND `tipo` <> 'serie' AND `tipo` <> 'animacao' AND `categoria` NOT IN ('Filmes', 'Programas de TV', 'Animação')))";
                    } elseif ($normFiltro === 'filmes') {
                        $sql .= " AND (`tipo` = 'filme' OR `categoria` IN ('Filmes', 'Filmes Lançamentos', 'Masterclasses', 'Movies') OR LOWER(`categoria`) LIKE '%filme%' OR LOWER(`categoria`) LIKE '%movie%')";
                    } elseif (in_array($normFiltro, ['programas de tv', 'séries', 'series', 'séries & tv', 'series & tv'], true)) {
                        $sql .= " AND (`tipo` = 'serie' OR `categoria` IN ('Programas de TV', 'Séries', 'Series') OR LOWER(`categoria`) LIKE '%serie%' OR LOWER(`categoria`) LIKE '%série%')";
                    } elseif ($normFiltro === 'animação' || $normFiltro === 'animacao') {
                        $sql .= " AND (`tipo` = 'animacao' OR `categoria` IN ('Animação', 'Animacao', 'Animation') OR LOWER(`categoria`) LIKE '%anima%')";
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

                $sql .= " ORDER BY CASE WHEN `slug` NOT LIKE 'iptv-%' THEN 0 WHEN `pais` = 'Brasil' AND `thumbnail` LIKE 'https://%' THEN 1 WHEN `pais` = 'Brasil' THEN 2 WHEN `thumbnail` LIKE 'https://%' THEN 3 ELSE 4 END, `id` ASC";
                $stmt = $this->db->prepare($sql);
                $stmt->execute($params);
                $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

                foreach ($rows as $r) {
                    $mUrl = trim((string)($r['manifesto_url'] ?? ''));
                    if (!$this->localManifestExists($mUrl)) {
                        continue;
                    }
                    $rSlug = (string)($r['slug'] ?? '');
                    if (isset($seedBySlug[$rSlug])) {
                        $r['thumbnail'] = $seedBySlug[$rSlug]['thumbnail'];
                        $r['titulo'] = $seedBySlug[$rSlug]['titulo'];
                        $r['sinopse'] = $seedBySlug[$rSlug]['sinopse'];
                    }
                    if (!empty($r['espelhos_json'])) {
                        $r['espelhos'] = json_decode((string)$r['espelhos_json'], true) ?: [];
                    } else {
                        $isExternalHls = str_starts_with($mUrl, 'http') && !preg_match('/\.(mp4|webm|ogg)(?:\?|$)/i', $mUrl);
                        $r['espelhos'] = $isExternalHls
                            ? [['nome' => 'Stream Principal'], ['nome' => 'Relay Polaris (Anti-CORS)']]
                            : [['nome' => 'Stream Principal']];
                    }
                    $mergedBySlug[$rSlug] = $r;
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
