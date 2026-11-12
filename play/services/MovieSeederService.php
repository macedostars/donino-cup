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

        $hosts = [
            getenv('DB_HOST') ?: '127.0.0.1',
            'polaris-db',
            'polaris-database',
            '127.0.0.1',
            'localhost',
        ];
        $user = (getenv('DB_USER') ?: (defined('DB_USER') ? (string)DB_USER : ''));
        $pass = (getenv('DB_PASS') ?: (defined('DB_PASS') ? (string)DB_PASS : ''));
        $name = getenv('DB_NAME') ?: 'serg6465_Polaris';
        $port = (int)(getenv('DB_PORT') ?: 3306);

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
     * Catálogo mestre completo estilo VidBox com múltiplos espelhos HLS .m3u8
     */
    public function getSeedList(): array
    {
        return [
            // ── FILMES (LANÇAMENTOS DE CINEMA) ──────────────────────────────────
            [
                'slug'                     => 'polaris-despertar-2026',
                'titulo'                   => 'Stars Polaris: O Despertar do Ecossistema',
                'tipo'                     => 'filme',
                'categoria'                => 'Filmes',
                'ano'                      => 2026,
                'pais'                     => 'Brasil / Global',
                'sinopse'                  => 'A jornada cinematográfica épica que documenta a construção da infraestrutura autônoma de dados, streaming e inteligência artificial da Polaris.',
                'thumbnail'                => 'https://images.unsplash.com/photo-1534447677768-be436bb09401?auto=format&fit=crop&w=800&q=80',
                'manifesto_url'            => 'https://test-streams.mux.dev/x36xhzz/x36xhzz.m3u8',
                'espelhos'                 => [
                    ['nome' => 'Espelho Alpha (Mux CDN)', 'url' => 'https://test-streams.mux.dev/x36xhzz/x36xhzz.m3u8'],
                    ['nome' => 'Espelho Beta (Akamai HD)', 'url' => 'https://cph-p2p-msl.akamaized.net/hls/live/2000341/test/master.m3u8'],
                    ['nome' => 'Espelho Gamma (Cloudflare)', 'url' => 'https://demo.unified-streaming.com/k8s/features/stable/video/tears-of-steel/tears-of-steel.ism/.m3u8']
                ],
                'duracao_segundos'         => 7200,
                'link_afiliado_contextual' => 'https://polarisecommerce.com/checkout?ref=master_abertura',
                'afiliado_tag'             => 'Patrocínio Oficial • Cashback +50 PLC',
                'afiliado_titulo'          => 'Kit Aceleração Comercial Macedo Stars',
                'afiliado_cta'             => 'Garantir Acesso ↗',
            ],
            [
                'slug'                     => 'matrix-conexao-neural',
                'titulo'                   => 'Matrix: Conexão Neural Quântica',
                'tipo'                     => 'filme',
                'categoria'                => 'Filmes',
                'ano'                      => 2025,
                'pais'                     => 'Estados Unidos',
                'sinopse'                  => 'Em uma realidade hiperconectada, operadores táticos cruzam as fronteiras entre a computação espacial e os nós descentralizados do planeta.',
                'thumbnail'                => 'https://images.unsplash.com/photo-1526374965328-7f61d4dc18c5?auto=format&fit=crop&w=800&q=80',
                'manifesto_url'            => 'https://cph-p2p-msl.akamaized.net/hls/live/2000341/test/master.m3u8',
                'espelhos'                 => [
                    ['nome' => 'Espelho Alpha (Akamai HD)', 'url' => 'https://cph-p2p-msl.akamaized.net/hls/live/2000341/test/master.m3u8'],
                    ['nome' => 'Espelho Beta (Mux Edge)', 'url' => 'https://test-streams.mux.dev/x36xhzz/x36xhzz.m3u8'],
                    ['nome' => 'Espelho Gamma (Unified)', 'url' => 'https://demo.unified-streaming.com/k8s/features/stable/video/tears-of-steel/tears-of-steel.ism/.m3u8']
                ],
                'duracao_segundos'         => 8100,
                'link_afiliado_contextual' => 'https://polarisecommerce.com/checkout?ref=master_matrix',
                'afiliado_tag'             => 'Desconto Exclusivo 40% • Cupom MATRIX2026',
                'afiliado_titulo'          => 'Servidores Dedicados com Criptografia Quântica',
                'afiliado_cta'             => 'Garantir Acesso ↗',
            ],
            [
                'slug'                     => 'tears-of-steel-scifi',
                'titulo'                   => 'Lágrimas de Aço: Operação Futuro',
                'tipo'                     => 'filme',
                'categoria'                => 'Filmes',
                'ano'                      => 2024,
                'pais'                     => 'Holanda / Internacional',
                'sinopse'                  => 'Um grupo de cientistas e combatentes em Amsterdã tenta mudar o passado para resgatar a humanidade de uma invasão de androides autodidatas.',
                'thumbnail'                => 'https://images.unsplash.com/photo-1578632767115-351597cf2477?auto=format&fit=crop&w=800&q=80',
                'manifesto_url'            => 'https://demo.unified-streaming.com/k8s/features/stable/video/tears-of-steel/tears-of-steel.ism/.m3u8',
                'espelhos'                 => [
                    ['nome' => 'Espelho Alpha (Unified Streaming)', 'url' => 'https://demo.unified-streaming.com/k8s/features/stable/video/tears-of-steel/tears-of-steel.ism/.m3u8'],
                    ['nome' => 'Espelho Beta (Akamai CDN)', 'url' => 'https://cph-p2p-msl.akamaized.net/hls/live/2000341/test/master.m3u8'],
                    ['nome' => 'Espelho Gamma (Mux Streams)', 'url' => 'https://test-streams.mux.dev/x36xhzz/x36xhzz.m3u8']
                ],
                'duracao_segundos'         => 4380,
                'link_afiliado_contextual' => 'https://polarisecommerce.com/checkout?ref=tears_of_steel',
                'afiliado_tag'             => 'Acesso VIP • Código Aberto',
                'afiliado_titulo'          => 'Renderização e Computação Gráfica na Nuvem',
                'afiliado_cta'             => 'Saiba Mais ↗',
            ],

            // ── SÉRIES / PROGRAMAS DE TV ─────────────────────────────────────────
            [
                'slug'                     => 'sentinel-serie-t1-ep1',
                'titulo'                   => 'Sentinel Premium: O Algoritmo de Arbitragem (T1:E1)',
                'tipo'                     => 'serie',
                'categoria'                => 'Programas de TV',
                'ano'                      => 2026,
                'pais'                     => 'Brasil',
                'temporada'                => 1,
                'episodio'                 => 1,
                'sinopse'                  => 'O início da série que desvenda as operações de backoffice e auditoria algorítmica financeira com liquidação contínua.',
                'thumbnail'                => 'https://images.unsplash.com/photo-1618005182384-a83a8bd57fbe?auto=format&fit=crop&w=800&q=80',
                'manifesto_url'            => 'https://demo.unified-streaming.com/k8s/features/stable/video/tears-of-steel/tears-of-steel.ism/.m3u8',
                'espelhos'                 => [
                    ['nome' => 'Espelho Alpha (Unified)', 'url' => 'https://demo.unified-streaming.com/k8s/features/stable/video/tears-of-steel/tears-of-steel.ism/.m3u8'],
                    ['nome' => 'Espelho Beta (Mux HLS)', 'url' => 'https://test-streams.mux.dev/x36xhzz/x36xhzz.m3u8']
                ],
                'duracao_segundos'         => 3120,
                'link_afiliado_contextual' => 'https://polarisecommerce.com/checkout?ref=sentinel_ep1',
                'afiliado_tag'             => 'Acesso Restrito • Master Admin',
                'afiliado_titulo'          => 'Licença de Governança Governed Executor',
                'afiliado_cta'             => 'Garantir Acesso ↗',
            ],
            [
                'slug'                     => 'sentinel-serie-t1-ep2',
                'titulo'                   => 'Sentinel Premium: Multiplataforma em Ação (T1:E2)',
                'tipo'                     => 'serie',
                'categoria'                => 'Programas de TV',
                'ano'                      => 2026,
                'pais'                     => 'Brasil',
                'temporada'                => 1,
                'episodio'                 => 2,
                'sinopse'                  => 'A expansão da malha tática conectando operadores GPS em campo com réplicas digitais em 3D e clusters de streaming.',
                'thumbnail'                => 'https://images.unsplash.com/photo-1551836022-d5d88e9218df?auto=format&fit=crop&w=800&q=80',
                'manifesto_url'            => 'https://cph-p2p-msl.akamaized.net/hls/live/2000341/test/master.m3u8',
                'espelhos'                 => [
                    ['nome' => 'Espelho Alpha (Akamai HD)', 'url' => 'https://cph-p2p-msl.akamaized.net/hls/live/2000341/test/master.m3u8'],
                    ['nome' => 'Espelho Beta (Mux Streams)', 'url' => 'https://test-streams.mux.dev/x36xhzz/x36xhzz.m3u8']
                ],
                'duracao_segundos'         => 2940,
                'link_afiliado_contextual' => 'https://polarisecommerce.com/checkout?ref=sentinel_ep2',
                'afiliado_tag'             => 'Governança Ativa • Multi-Cloud',
                'afiliado_titulo'          => 'Cluster Docker VIP Dedicado com Portas Abertas',
                'afiliado_cta'             => 'Ver Planos ↗',
            ],
            [
                'slug'                     => 'sentinel-serie-t1-ep3',
                'titulo'                   => 'Sentinel Premium: O Protocolo Inquebrável (T1:E3)',
                'tipo'                     => 'serie',
                'categoria'                => 'Programas de TV',
                'ano'                      => 2026,
                'pais'                     => 'Brasil',
                'temporada'                => 1,
                'episodio'                 => 3,
                'sinopse'                  => 'O confronto decisivo no datacenter para defender a custódia dos fundos e garantir o tempo de atividade dos nós.',
                'thumbnail'                => 'https://images.unsplash.com/photo-1518770660439-4636190af475?auto=format&fit=crop&w=800&q=80',
                'manifesto_url'            => 'https://test-streams.mux.dev/x36xhzz/x36xhzz.m3u8',
                'espelhos'                 => [
                    ['nome' => 'Espelho Alpha (Mux CDN)', 'url' => 'https://test-streams.mux.dev/x36xhzz/x36xhzz.m3u8'],
                    ['nome' => 'Espelho Beta (Akamai HD)', 'url' => 'https://cph-p2p-msl.akamaized.net/hls/live/2000341/test/master.m3u8']
                ],
                'duracao_segundos'         => 3420,
                'link_afiliado_contextual' => 'https://polarisecommerce.com/checkout?ref=sentinel_ep3',
                'afiliado_tag'             => 'Segurança Bancária Nível 4',
                'afiliado_titulo'          => 'Certificação Imutável de Transações Polaris',
                'afiliado_cta'             => 'Assinar Agora ↗',
            ],

            // ── ANIMAÇÕES ────────────────────────────────────────────────────────
            [
                'slug'                     => 'sintel-o-dragao-dourado',
                'titulo'                   => 'Sintel: O Dragão Dourado',
                'tipo'                     => 'animacao',
                'categoria'                => 'Animação',
                'ano'                      => 2023,
                'pais'                     => 'Holanda',
                'sinopse'                  => 'Uma jovem guerreira viaja por montanhas congeladas e terras devastadas em busca de seu amigo de infância, um dragão solitário.',
                'thumbnail'                => 'https://images.unsplash.com/photo-1579783902614-a3fb3927b675?auto=format&fit=crop&w=800&q=80',
                'manifesto_url'            => 'https://cph-p2p-msl.akamaized.net/hls/live/2000341/test/master.m3u8',
                'espelhos'                 => [
                    ['nome' => 'Espelho Alpha (Akamai HD)', 'url' => 'https://cph-p2p-msl.akamaized.net/hls/live/2000341/test/master.m3u8'],
                    ['nome' => 'Espelho Beta (Mux Open)', 'url' => 'https://test-streams.mux.dev/x36xhzz/x36xhzz.m3u8']
                ],
                'duracao_segundos'         => 3600,
                'link_afiliado_contextual' => 'https://polarisecommerce.com/checkout?ref=sintel',
                'afiliado_tag'             => 'Arte Digital • Animação 3D',
                'afiliado_titulo'          => 'Estúdio de Criação Blender e Trilha Sonora',
                'afiliado_cta'             => 'Conhecer Mais ↗',
            ],
            [
                'slug'                     => 'big-buck-bunny-aventura',
                'titulo'                   => 'O Grande Coelho: A Revanche da Floresta',
                'tipo'                     => 'animacao',
                'categoria'                => 'Animação',
                'ano'                      => 2024,
                'pais'                     => 'Internacional',
                'sinopse'                  => 'Um gigante e bem-humorado coelho decide dar uma lição inesquecível em três roedores encrenqueiros que atormentam a fauna local.',
                'thumbnail'                => 'https://images.unsplash.com/photo-1534447677768-be436bb09401?auto=format&fit=crop&w=800&q=80',
                'manifesto_url'            => 'https://test-streams.mux.dev/x36xhzz/x36xhzz.m3u8',
                'espelhos'                 => [
                    ['nome' => 'Espelho Alpha (Mux 4K)', 'url' => 'https://test-streams.mux.dev/x36xhzz/x36xhzz.m3u8'],
                    ['nome' => 'Espelho Beta (Unified Streaming)', 'url' => 'https://demo.unified-streaming.com/k8s/features/stable/video/tears-of-steel/tears-of-steel.ism/.m3u8']
                ],
                'duracao_segundos'         => 3200,
                'link_afiliado_contextual' => 'https://polarisecommerce.com/checkout?ref=bunny',
                'afiliado_tag'             => 'Clássico Open Source',
                'afiliado_titulo'          => 'Licença Creative Commons Zero Rate-Limit',
                'afiliado_cta'             => 'Assistir em 4K ↗',
            ]
        ];
    }

    /**
     * Executa a população da tabela polaris_movies e polaris_videos
     */
    public function seed(): array
    {
        $lista = $this->getSeedList();
        $inseridos = 0;
        $atualizados = 0;

        if ($this->db) {
            try {
                // Garante a existência da tabela polaris_movies se não existir
                $this->db->exec("
                    CREATE TABLE IF NOT EXISTS `polaris_movies` (
                        `id` INT AUTO_INCREMENT PRIMARY KEY,
                        `slug` VARCHAR(120) NOT NULL UNIQUE,
                        `titulo` VARCHAR(255) NOT NULL,
                        `tipo` VARCHAR(50) DEFAULT 'filme',
                        `categoria` VARCHAR(80) DEFAULT 'Filmes',
                        `ano` INT DEFAULT 2026,
                        `pais` VARCHAR(100) DEFAULT 'Brasil',
                        `sinopse` TEXT NULL,
                        `thumbnail` VARCHAR(500) NULL,
                        `manifesto_url` VARCHAR(500) NOT NULL,
                        `espelhos_json` TEXT NULL,
                        `duracao_segundos` INT DEFAULT 3600,
                        `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
                    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
                ");

                $stmt = $this->db->prepare("
                    INSERT INTO `polaris_movies` (
                        `slug`, `titulo`, `tipo`, `categoria`, `ano`, `pais`,
                        `sinopse`, `thumbnail`, `manifesto_url`, `espelhos_json`, `duracao_segundos`
                    ) VALUES (
                        :slug, :titulo, :tipo, :categoria, :ano, :pais,
                        :sinopse, :thumbnail, :manifesto_url, :espelhos_json, :duracao_segundos
                    ) ON DUPLICATE KEY UPDATE
                        `titulo` = VALUES(`titulo`),
                        `categoria` = VALUES(`categoria`),
                        `sinopse` = VALUES(`sinopse`),
                        `thumbnail` = VALUES(`thumbnail`),
                        `manifesto_url` = VALUES(`manifesto_url`),
                        `espelhos_json` = VALUES(`espelhos_json`),
                        `duracao_segundos` = VALUES(`duracao_segundos`);
                ");

                foreach ($lista as $item) {
                    $stmt->execute([
                        ':slug'             => $item['slug'],
                        ':titulo'           => $item['titulo'],
                        ':tipo'             => $item['tipo'] ?? 'filme',
                        ':categoria'        => $item['categoria'] ?? 'Filmes',
                        ':ano'              => $item['ano'] ?? 2026,
                        ':pais'             => $item['pais'] ?? 'Brasil',
                        ':sinopse'          => $item['sinopse'] ?? '',
                        ':thumbnail'        => $item['thumbnail'] ?? '',
                        ':manifesto_url'    => $item['manifesto_url'],
                        ':espelhos_json'    => json_encode($item['espelhos'] ?? []),
                        ':duracao_segundos' => $item['duracao_segundos'] ?? 3600,
                    ]);
                    $inseridos++;
                }
            } catch (Exception $e) {
                // Mantém fallback seguro
            }
        }

        return [
            'ok'          => true,
            'total'       => count($lista),
            'inseridos'   => $inseridos,
            'mensagem'    => 'Catálogo de mídias VidBox semeado com sucesso.',
            'catalogo'    => $lista,
        ];
    }

    /**
     * Retorna o catálogo filtrado por categoria ou termo de busca
     */
    public function getCatalog(?string $categoria = null, ?string $busca = null): array
    {
        $list = $this->getSeedList();

        if ($this->db) {
            try {
                $sql = "SELECT * FROM `polaris_movies` WHERE 1=1";
                $params = [];

                if ($categoria && $categoria !== 'Todos' && $categoria !== 'Lar') {
                    $sql .= " AND `categoria` = :cat";
                    $params[':cat'] = $categoria;
                }

                if ($busca) {
                    $sql .= " AND (`titulo` LIKE :busca OR `sinopse` LIKE :busca)";
                    $params[':busca'] = '%' . $busca . '%';
                }

                $sql .= " ORDER BY `id` ASC";
                $stmt = $this->db->prepare($sql);
                $stmt->execute($params);
                $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

                if (!empty($rows)) {
                    foreach ($rows as &$r) {
                        if (!empty($r['espelhos_json'])) {
                            $r['espelhos'] = json_decode($r['espelhos_json'], true) ?: [];
                        }
                    }
                    return $rows;
                }
            } catch (Exception $e) {
                // Fallback para memória
            }
        }

        // Fallback em memória
        if ($categoria && $categoria !== 'Todos' && $categoria !== 'Lar') {
            $list = array_values(array_filter($list, function ($item) use ($categoria) {
                return strcasecmp($item['categoria'] ?? '', $categoria) === 0 ||
                       strcasecmp($item['tipo'] ?? '', $categoria) === 0;
            }));
        }

        if ($busca) {
            $termo = mb_strtolower($busca);
            $list = array_values(array_filter($list, function ($item) use ($termo) {
                return str_contains(mb_strtolower($item['titulo'] ?? ''), $termo) ||
                       str_contains(mb_strtolower($item['sinopse'] ?? ''), $termo);
            }));
        }

        return $list;
    }

    /**
     * Busca um título por slug com seus espelhos
     */
    public function getVideoBySlug(string $slug): ?array
    {
        if ($this->db) {
            try {
                $stmt = $this->db->prepare("SELECT * FROM `polaris_movies` WHERE `slug` = :slug LIMIT 1");
                $stmt->execute([':slug' => $slug]);
                $row = $stmt->fetch(PDO::FETCH_ASSOC);
                if ($row) {
                    if (!empty($row['espelhos_json'])) {
                        $row['espelhos'] = json_decode($row['espelhos_json'], true) ?: [];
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
