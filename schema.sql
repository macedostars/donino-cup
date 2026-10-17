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
