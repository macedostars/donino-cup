-- schema.sql — StarsPolaris (banco: serg6465_Polaris)
-- Executar via phpMyAdmin ou linha de comando

CREATE TABLE IF NOT EXISTS conversas (
    id INT AUTO_INCREMENT PRIMARY KEY,
    conversa_id VARCHAR(64) NOT NULL UNIQUE,
    usuario_slug VARCHAR(64) NOT NULL,
    titulo VARCHAR(255) DEFAULT NULL,
    criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    atualizado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_usuario (usuario_slug)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS mensagens (
    id INT AUTO_INCREMENT PRIMARY KEY,
    conversa_id VARCHAR(64) NOT NULL,
    papel ENUM('user','assistant') NOT NULL,
    conteudo MEDIUMTEXT NOT NULL,
    criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (conversa_id) REFERENCES conversas(conversa_id) ON DELETE CASCADE,
    INDEX idx_conversa (conversa_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS task_tracking (
    id INT AUTO_INCREMENT PRIMARY KEY,
    usuario_slug VARCHAR(64) NOT NULL,
    tarefa VARCHAR(255) NOT NULL,
    status ENUM('iniciada','pausada','concluida') NOT NULL DEFAULT 'iniciada',
    iniciado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    pausado_em DATETIME DEFAULT NULL,
    concluido_em DATETIME DEFAULT NULL,
    tempo_total_segundos INT DEFAULT 0,
    INDEX idx_usuario (usuario_slug)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ============================================================
-- STARS POLARIS 3.0 — CORE (api/core/router.php), Fase 1
-- ============================================================
-- Migração aditiva: nenhuma tabela acima foi alterada. 'usuarios' é um
-- ESPELHO de identidade pro Core (permissao/auditoria/FK) — nunca guarda
-- token nem substitui POLARIS_USERS/pré-cadastro/admins-extra, que
-- continuam sendo a única fonte de autenticação real. Tokens atuais
-- (Sérgio/Daniela/Luiz/Bruno/Nilton) continuam válidos sem re-cadastro:
-- a linha em 'usuarios' é criada/atualizada sozinha na primeira
-- requisição de cada pessoa pelo router, não exige ação manual.

CREATE TABLE IF NOT EXISTS usuarios (
    id INT AUTO_INCREMENT PRIMARY KEY,
    usuario_slug VARCHAR(64) NOT NULL UNIQUE,
    nome VARCHAR(255) DEFAULT NULL,
    admin TINYINT(1) NOT NULL DEFAULT 0,
    master_admin TINYINT(1) NOT NULL DEFAULT 0,
    origem ENUM('polaris_users','admin_extra','pre_cadastro') NOT NULL DEFAULT 'polaris_users',
    criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    atualizado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    ultimo_acesso_em DATETIME DEFAULT NULL,
    INDEX idx_admin (admin),
    INDEX idx_master (master_admin)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS modulos (
    id INT AUTO_INCREMENT PRIMARY KEY,
    modulo_slug VARCHAR(32) NOT NULL UNIQUE,
    nome VARCHAR(100) NOT NULL,
    ativo TINYINT(1) NOT NULL DEFAULT 1,
    risco_padrao ENUM('normal','alto') NOT NULL DEFAULT 'normal',
    criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- nenhum/leitura/execucao/admin, por pessoa e por módulo. Sem linha aqui
-- = cai no padrão do módulo (ver POLARIS_CORE_MODULOS em
-- api/core/modulos.php): 'ai' libera execucao pra não quebrar quem já
-- usa hoje; módulos novos ficam em 'nenhum' até o admin atribuir.
CREATE TABLE IF NOT EXISTS permissoes (
    id INT AUTO_INCREMENT PRIMARY KEY,
    usuario_id INT NOT NULL,
    modulo_slug VARCHAR(32) NOT NULL,
    nivel ENUM('nenhum','leitura','execucao','admin') NOT NULL DEFAULT 'nenhum',
    definido_por VARCHAR(64) DEFAULT NULL,
    atualizado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uniq_usuario_modulo (usuario_id, modulo_slug),
    FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE CASCADE,
    INDEX idx_modulo (modulo_slug)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Log do próprio Core (roteamento/permissão) — separado do
-- polaris-secrets/auditoria.json que polaris.php já mantém pras ações
-- administrativas internas dele; este cobre toda requisição que passa
-- pelo router, aprovada ou não.
CREATE TABLE IF NOT EXISTS log_auditoria_core (
    id INT AUTO_INCREMENT PRIMARY KEY,
    usuario_slug VARCHAR(64) NOT NULL,
    modulo_slug VARCHAR(32) NOT NULL,
    acao VARCHAR(100) NOT NULL,
    nivel_permissao VARCHAR(16) DEFAULT NULL,
    confirmacao_exigida TINYINT(1) NOT NULL DEFAULT 0,
    confirmado TINYINT(1) NOT NULL DEFAULT 0,
    status VARCHAR(32) NOT NULL DEFAULT 'permitido',
    ip VARCHAR(45) DEFAULT NULL,
    criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_usuario (usuario_slug),
    INDEX idx_modulo (modulo_slug),
    INDEX idx_criado (criado_em)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ============================================================
-- POLARIS CLUB — os benefícios, SEPARADOS do teto de gasto de IA
-- ============================================================
-- POR QUE UMA TABELA NOVA E NÃO UMA COLUNA EM $PLANOS_DEFINICAO
-- $PLANOS_DEFINICAO (polaris.php:379) governa DINHEIRO DE API: quanto cada
-- plano pode gastar por chamada, por voz e por mês. É o freio que impede o
-- custo do fornecedor de estourar.
--
-- Frete grátis e cashback em dobro são outra regra de negócio inteiramente:
-- falam de logística e de recompensa, não de teto de consumo. Pendurar as
-- duas no mesmo lugar faria um número governar duas coisas sem relação — e
-- aí mexer no frete do Premium passa a arriscar o teto de gasto dele.
--
-- Aqui elas ficam ligadas ao plano pelo NOME, e nada mais. O teto continua
-- onde está, intocado, e quem lê uma coisa não precisa carregar a outra.
--
-- POR QUE MySQL E NÃO O POSTGRES DA RAILWAY
-- Esta tabela é lida no checkout, na mesma requisição que trava o estoque e
-- debita a carteira. Ler do outro lado da rede dentro de uma transação de
-- dinheiro acrescenta um ponto de falha exatamente onde ele custa mais. O
-- MySQL está na mesma máquina do PHP.
--
-- COMO DESFAZER (é reversível de propósito):
--   DROP TABLE IF EXISTS polaris_club_beneficios;
-- Nada mais depende dela: sem a tabela, polaris_club_beneficios_de()
-- devolve o padrão sem benefício e o checkout segue funcionando. Um
-- benefício que, ausente, derruba a loja não é benefício — é dependência.
CREATE TABLE IF NOT EXISTS polaris_club_beneficios (
    id INT AUTO_INCREMENT PRIMARY KEY,

    -- O nome do plano como o polaris.php o conhece: 'free', 'pro', 'plus',
    -- 'premium'. VARCHAR e não ENUM de propósito: criar um plano novo não
    -- pode exigir ALTER TABLE num banco de produção.
    plano VARCHAR(32) NOT NULL,

    -- Frete grátis a partir de que valor de pedido. NULL = nunca tem frete
    -- grátis. 0 = sempre tem. Um número = tem acima dele.
    --
    -- Os três estados são diferentes e todos acontecem: o Free nunca tem, o
    -- Premium sempre tem, e o Plus tem acima de um valor. Um booleano não
    -- daria conta, e a gambiarra para contorná-lo seria 'frete_gratis = 1'
    -- mais 'minimo = 999' para dizer "nunca" — que lê como "sempre".
    frete_gratis_acima_usd DECIMAL(18,4) DEFAULT NULL,

    -- Multiplicador do cashback. 1.00 = normal, 2.00 = em dobro.
    -- DECIMAL e não FLOAT: é fator de dinheiro, e 2.0 em float multiplicado
    -- por um preço devolve centavos que ninguém consegue explicar.
    cashback_multiplicador DECIMAL(5,2) NOT NULL DEFAULT 1.00,

    -- Texto curto para a tela mostrar. Fica aqui, e não no código, para o
    -- dono poder mudar a frase sem subir arquivo.
    rotulo VARCHAR(120) DEFAULT NULL,

    ativo TINYINT(1) NOT NULL DEFAULT 1,

    atualizado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

    -- Um plano, uma linha. Sem isto, duas linhas para 'premium' fariam o
    -- benefício depender da ordem em que o banco devolve as linhas — e essa
    -- ordem não é garantida sem ORDER BY.
    UNIQUE KEY uniq_plano (plano)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Os quatro planos que existem hoje, com os benefícios do Club.
--
-- INSERT IGNORE e não INSERT: rodar o schema.sql duas vezes é normal (é
-- assim que ele é usado), e um INSERT comum quebraria na segunda vez por
-- causa do UNIQUE KEY — fazendo parecer que o schema está errado.
--
-- Os valores aqui são o PADRÃO inicial, não a verdade final: o dono muda
-- pelo painel, e a tabela passa a mandar.
INSERT IGNORE INTO polaris_club_beneficios
    (plano, frete_gratis_acima_usd, cashback_multiplicador, rotulo) VALUES
    ('free',    NULL,  1.00, 'Sem frete grátis. Cashback normal.'),
    ('pro',     50.00, 1.00, 'Frete grátis acima de US$ 50. Cashback normal.'),
    ('plus',    25.00, 1.50, 'Frete grátis acima de US$ 25. Cashback 1,5x.'),
    ('premium',  0.00, 2.00, 'Frete grátis sempre. Cashback em dobro.');

-- ============================================================
-- REDE SOCIAL — Feed/Stories, Amigos e Chat privado
-- ============================================================
-- Pedido do dono, 25/10/2026: feed com fotos/status/stories, pedido de
-- amizade com aceite, e chat privado entre amigos. A área de namoro
-- (tipo Tinder) fica de fora desta rodada de propósito — pede parecer
-- jurídico antes, porque o MESMO login já tem conta de criança
-- ($currentUserIsCrianca em polaris.php), e misturar isso com namoro é
-- risco que vira processo.
--
-- POR QUE TABELA NOVA E NÃO polaris-secrets/*.json
-- Feed, curtida, comentário, amizade e mensagem CRESCEM sem teto natural
-- e pedem busca/paginação — exatamente o que um arquivo JSON inteiro
-- lido e regravado a cada escrita não aguenta. É o mesmo raciocínio que
-- já pôs conversas/mensagens no MySQL em vez de arquivo.
--
-- Sem FK pra 'usuarios' (a tabela logo acima): ela é um ESPELHO que só
-- ganha linha quando a pessoa passa pelo Core router, não a fonte de
-- identidade. Uma FK contra ela quebraria pra qualquer pessoa que nunca
-- bateu no router — mesmo motivo por que conversas/mensagens/
-- task_tracking também guardam usuario_slug solto, sem FK.
--
-- *_slug NUNCA vem do corpo da requisição em nenhuma ação de escrita —
-- sempre de $currentUser['slug'] no token. É o mesmo erro que o
-- relatório achou no Mart da 3.0 com preço vindo da tela (R10); aqui a
-- mesma falha deixaria alguém postar, curtir ou comentar em nome de
-- outra pessoa.

CREATE TABLE IF NOT EXISTS publicacoes (
    id INT AUTO_INCREMENT PRIMARY KEY,
    publicacao_id VARCHAR(64) NOT NULL UNIQUE,
    autor_slug VARCHAR(64) NOT NULL,
    tipo ENUM('post','story') NOT NULL,
    texto TEXT DEFAULT NULL,
    midia_url VARCHAR(500) DEFAULT NULL,
    criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,

    -- NULL = post normal, fica. Preenchido = story, some do feed depois
    -- desse horário (criado_em + 24h). Os dois tipos vivem na mesma
    -- tabela e o feed filtra por este campo — não há job de limpeza no
    -- MVP: a story expirada só para de aparecer, a linha continua no
    -- banco até uma faxina futura decidir apagar de verdade.
    expira_em DATETIME DEFAULT NULL,

    INDEX idx_autor (autor_slug), INDEX idx_criado (criado_em)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS curtidas (
    id INT AUTO_INCREMENT PRIMARY KEY,
    publicacao_id VARCHAR(64) NOT NULL,
    autor_slug VARCHAR(64) NOT NULL,
    criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    -- Uma curtida por pessoa por publicação — é o que faz "alternar"
    -- (curtir/descurtir) ser só inserir ou apagar esta linha, sem
    -- precisar de um campo "ativo" pra marcar/desmarcar.
    UNIQUE KEY unica_curtida (publicacao_id, autor_slug),
    FOREIGN KEY (publicacao_id) REFERENCES publicacoes(publicacao_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS comentarios (
    id INT AUTO_INCREMENT PRIMARY KEY,
    publicacao_id VARCHAR(64) NOT NULL,
    autor_slug VARCHAR(64) NOT NULL,
    texto TEXT NOT NULL,
    criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (publicacao_id) REFERENCES publicacoes(publicacao_id) ON DELETE CASCADE,
    INDEX idx_publicacao (publicacao_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS amizades (
    id INT AUTO_INCREMENT PRIMARY KEY,
    solicitante_slug VARCHAR(64) NOT NULL,
    destinatario_slug VARCHAR(64) NOT NULL,
    status ENUM('pendente','aceita','recusada') NOT NULL DEFAULT 'pendente',
    criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    respondido_em DATETIME DEFAULT NULL,

    -- Só trava o PAR NESTA ORDEM (quem pediu, pra quem). Pedido mútuo —
    -- as duas pessoas pedem uma pra outra ao mesmo tempo — é permitido
    -- como DUAS linhas (A->B e B->A); quem chega por último na ação
    -- amigo_solicitar encontra a linha pendente do outro sentido e a
    -- amizade vira aceita na hora, sem precisar de clique extra. É a
    -- aplicação (polaris.php), não o banco, que decide isso.
    UNIQUE KEY unico_par (solicitante_slug, destinatario_slug)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS mensagens_privadas (
    id INT AUTO_INCREMENT PRIMARY KEY,

    -- Não existe uma tabela "chats" à parte — o par de amigos É a
    -- conversa. O id é determinístico pelos dois slugs em ordem
    -- alfabética (polaris_chat_privado_id em polaris.php), então não
    -- importa quem manda a primeira mensagem: as duas pessoas chegam no
    -- mesmo chat_id e o histórico nunca se divide em dois fios.
    chat_id VARCHAR(64) NOT NULL,
    autor_slug VARCHAR(64) NOT NULL,
    texto TEXT NOT NULL,
    criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    lida_em DATETIME DEFAULT NULL,

    -- Pedido do dono, 26/10/2026 (mídia no chat + visualização única,
    -- estilo WhatsApp). midia_tipo sobrevive mesmo depois que
    -- midia_url é zerada na consumação — é só pra "Foto visualizada"
    -- continuar dizendo "Foto" e não um genérico "Mídia".
    midia_url VARCHAR(500) DEFAULT NULL,
    midia_tipo ENUM('foto','video') DEFAULT NULL,
    visualizacao_unica BOOLEAN NOT NULL DEFAULT FALSE,
    midia_consumida_em DATETIME DEFAULT NULL,

    -- 'apagada' troca o sentinel antigo de "texto = ''" (da rodada de
    -- mensagem_apagar em 26/10/2026): aquele sentinel parava de ser
    -- seguro no dia em que uma mensagem passou a poder ter mídia SEM
    -- legenda — texto vazio virou um estado legítimo e não mais sinal
    -- exclusivo de "apagada". Ver polaris.php.
    apagada BOOLEAN NOT NULL DEFAULT FALSE,

    INDEX idx_chat (chat_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- mensagens_privadas já existia (rede social, 25/10/2026) ANTES das 5
-- colunas acima — CREATE TABLE IF NOT EXISTS não adiciona coluna a
-- tabela que já existe, só cria a tabela inteira quando ela não existe.
-- Os ALTER abaixo são o que de fato aplica as colunas novas num banco
-- que já tinha a tabela (produção incluída); em banco novo, viram
-- no-op porque o CREATE já criou tudo com elas.
-- 'ADD COLUMN IF NOT EXISTS' só existe no MariaDB; o MySQL 8 (usado no CI)
-- recusa a sintaxe e derrubava o schema inteiro. A checagem abaixo faz a
-- mesma coisa nos dois bancos: só altera se a coluna ainda não existe.
SET @sql = (SELECT IF(COUNT(*) = 0,
    'ALTER TABLE mensagens_privadas ADD COLUMN midia_url VARCHAR(500) DEFAULT NULL',
    'DO 0')
  FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'mensagens_privadas' AND COLUMN_NAME = 'midia_url');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SET @sql = (SELECT IF(COUNT(*) = 0,
    'ALTER TABLE mensagens_privadas ADD COLUMN midia_tipo ENUM(''foto'',''video'') DEFAULT NULL',
    'DO 0')
  FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'mensagens_privadas' AND COLUMN_NAME = 'midia_tipo');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SET @sql = (SELECT IF(COUNT(*) = 0,
    'ALTER TABLE mensagens_privadas ADD COLUMN visualizacao_unica BOOLEAN NOT NULL DEFAULT FALSE',
    'DO 0')
  FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'mensagens_privadas' AND COLUMN_NAME = 'visualizacao_unica');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SET @sql = (SELECT IF(COUNT(*) = 0,
    'ALTER TABLE mensagens_privadas ADD COLUMN midia_consumida_em DATETIME DEFAULT NULL',
    'DO 0')
  FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'mensagens_privadas' AND COLUMN_NAME = 'midia_consumida_em');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SET @sql = (SELECT IF(COUNT(*) = 0,
    'ALTER TABLE mensagens_privadas ADD COLUMN apagada BOOLEAN NOT NULL DEFAULT FALSE',
    'DO 0')
  FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'mensagens_privadas' AND COLUMN_NAME = 'apagada');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- Notificações de verdade pra rede social — pedido do dono, 26/10/2026.
-- Tabela própria, não o NOTIFICACOES_FILE (JSON) que o resto do
-- monólito usa: a rede social inteira já mora no MySQL (mesma decisão
-- de bloqueios/denuncias), e aqui precisa de contagem de não lidas por
-- pessoa toda hora que o Feed/Amigos/Chat abre — índice de banco é
-- barato pra isso, abrir e reescrever um arquivo JSON a cada
-- curtida/comentário/mensagem não seria.
CREATE TABLE IF NOT EXISTS notificacoes_sociais (
    id INT AUTO_INCREMENT PRIMARY KEY,
    destinatario_slug VARCHAR(64) NOT NULL,
    tipo ENUM('pedido_amizade','pedido_aceito','curtida','comentario','mensagem') NOT NULL,
    ator_slug VARCHAR(64) NOT NULL,

    -- alvo_id muda de formato com o tipo (publicacao_id pra curtida/
    -- comentario, chat_id pra mensagem, NULL pra pedido_amizade/
    -- pedido_aceito — a pessoa já é o ator) — mesma razão de
    -- denuncias.alvo_id ser VARCHAR.
    alvo_id VARCHAR(64) DEFAULT NULL,
    criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    lida_em DATETIME DEFAULT NULL,
    INDEX idx_destinatario (destinatario_slug, lida_em)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Pedido do dono, 26/10/2026 (via rotina agendada, confirmado por ele
-- direto no chat): bloquear, denunciar, apagar conteúdo próprio e
-- desfazer amizade. As duas tabelas novas são estas duas abaixo —
-- apagar e desfazer amizade não precisam de tabela nova, só de ação
-- nova em polaris.php (ver os comentários de post_apagar/
-- comentario_apagar/mensagem_apagar/amigo_desfazer lá).
CREATE TABLE IF NOT EXISTS bloqueios (
    id INT AUTO_INCREMENT PRIMARY KEY,
    bloqueador_slug VARCHAR(64) NOT NULL,
    bloqueado_slug VARCHAR(64) NOT NULL,
    criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,

    -- Bloqueio é por SENTIDO (A bloqueou B não é o mesmo que B bloqueou
    -- A), mas as checagens de interação (polaris_rede_social_algum_bloqueio
    -- em polaris.php) olham os dois sentidos — bloqueio de QUALQUER lado
    -- já impede a interação dos dois lados. É a aplicação que decide
    -- isso, igual amizades.
    UNIQUE KEY unico_bloqueio (bloqueador_slug, bloqueado_slug)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS denuncias (
    id INT AUTO_INCREMENT PRIMARY KEY,
    denunciante_slug VARCHAR(64) NOT NULL,
    tipo_alvo ENUM('publicacao','comentario','mensagem','pessoa') NOT NULL,

    -- alvo_id é o publicacao_id (string), o id numérico do comentário/
    -- mensagem, ou o slug da pessoa — o formato muda com tipo_alvo, por
    -- isso é VARCHAR e não INT: guardar a denúncia de forma confiável é
    -- o pedido desta rodada, não construir o painel de moderação pra
    -- olhar isso (fica pra quando a Central Master estiver pronta).
    alvo_id VARCHAR(64) NOT NULL,
    motivo TEXT NOT NULL,
    criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    status ENUM('pendente','analisada') NOT NULL DEFAULT 'pendente',
    INDEX idx_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS polaris_videos (
    id INT AUTO_INCREMENT PRIMARY KEY,
    slug VARCHAR(120) NOT NULL UNIQUE,
    titulo VARCHAR(255) NOT NULL,
    tipo VARCHAR(50) DEFAULT 'filme',
    categoria VARCHAR(100) DEFAULT 'Filmes',
    ano INT DEFAULT 2026,
    pais VARCHAR(100) DEFAULT 'Brasil',
    temporada INT NULL,
    episodio INT NULL,
    sinopse TEXT NULL,
    thumbnail VARCHAR(255) NULL,
    manifesto_url VARCHAR(500) NULL,
    espelhos_json LONGTEXT NULL,
    link_afiliado_contextual VARCHAR(255) NULL,
    afiliado_tag VARCHAR(100) DEFAULT 'Stars Polaris 3.0',
    afiliado_titulo VARCHAR(255) DEFAULT 'Planos Oficiais Polaris',
    afiliado_cta VARCHAR(100) DEFAULT 'Ver Planos',
    status ENUM('pending', 'processing', 'ready', 'error') DEFAULT 'ready',
    duracao_segundos INT DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_polaris_videos_slug (slug),
    INDEX idx_polaris_videos_status (status),
    INDEX idx_polaris_videos_categoria (categoria)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
