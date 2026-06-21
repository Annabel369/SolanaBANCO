-- =============================================================
--  BANCO-SOLANA — Schema do Banco de Dados
--  Banco educacional na Solana Devnet (apenas para aprendizado)
--  ⚠️  Sem valor fiscal real. Use SOMENTE na Solana Devnet.
-- =============================================================
--  Uso: mysql -u root -p < install/banco_solana.sql
-- =============================================================

CREATE DATABASE IF NOT EXISTS banco_solana
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE banco_solana;

-- -------------------------------------------------------------
-- Tabela: usuarios
-- -------------------------------------------------------------
CREATE TABLE IF NOT EXISTS usuarios (
    id            INT AUTO_INCREMENT PRIMARY KEY,
    username      VARCHAR(50)  NOT NULL UNIQUE,
    email         VARCHAR(100) NULL UNIQUE,
    senha_hash    VARCHAR(255) NOT NULL,
    -- Carteira Solana gerada automaticamente no cadastro
    solana_address   VARCHAR(100) NULL,
    solana_privkey   TEXT         NULL,
    solana_seedphrase TEXT        NULL,
    -- Saldo interno do banco (para empréstimos fictícios em SOL devnet)
    saldo_banco   DECIMAL(18,9) NOT NULL DEFAULT 0.000000000,
    is_admin      TINYINT(1)   NOT NULL DEFAULT 0,
    ativo         TINYINT(1)   NOT NULL DEFAULT 1,
    criado_em     TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    ultimo_acesso TIMESTAMP    NULL ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Admin padrão (senha: admin123 — troque após instalar!)
INSERT IGNORE INTO usuarios (username, email, senha_hash, is_admin)
VALUES ('admin', 'admin@localhost', '$2y$12$YSFEaWAlF3aWRVXMpQy2QuQp4YlECrToRN6OV5MSg78.G4rdl5IWW', 1);
-- senha: admin123

-- -------------------------------------------------------------
-- Tabela: emprestimos
-- -------------------------------------------------------------
CREATE TABLE IF NOT EXISTS emprestimos (
    id                INT AUTO_INCREMENT PRIMARY KEY,
    usuario_id        INT            NOT NULL,
    valor_solicitado  DECIMAL(18,9)  NOT NULL,
    taxa_juros        DECIMAL(5,2)   NOT NULL DEFAULT 2.00,  -- % ao mês
    data_vencimento   DATE           NOT NULL,
    meses             TINYINT        NOT NULL DEFAULT 1,
    valor_total       DECIMAL(18,9)  NOT NULL,               -- valor + juros calculados
    valor_pago        DECIMAL(18,9)  NOT NULL DEFAULT 0,
    status            ENUM('ativo','pago','vencido') NOT NULL DEFAULT 'ativo',
    observacao        VARCHAR(255)   NULL,
    criado_em         TIMESTAMP      NOT NULL DEFAULT CURRENT_TIMESTAMP,
    pago_em           TIMESTAMP      NULL,
    FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- -------------------------------------------------------------
-- Tabela: transacoes
-- Histórico de todas as movimentações do banco
-- -------------------------------------------------------------
CREATE TABLE IF NOT EXISTS transacoes (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    usuario_id  INT          NOT NULL,
    tipo        ENUM(
                    'emprestimo',   -- recebeu empréstimo
                    'pagamento',    -- pagou empréstimo
                    'deposito',     -- depósito no banco
                    'saque',        -- saque do banco
                    'transferencia',-- transferência entre usuários
                    'juros'         -- cobrança de juros
                ) NOT NULL,
    valor       DECIMAL(18,9) NOT NULL,
    descricao   VARCHAR(255)  NULL,
    referencia  INT           NULL,  -- ID do emprestimo (se aplicável)
    criado_em   TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- -------------------------------------------------------------
-- Tabela: ban_ip
-- (mesma estrutura da consulta.php existente)
-- -------------------------------------------------------------
CREATE TABLE IF NOT EXISTS ban_ip (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    ip          VARCHAR(45)  NOT NULL UNIQUE,
    motivo      VARCHAR(255) NULL,
    usuario     VARCHAR(50)  NULL,
    data        TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Limpeza automática de bans antigos (>24h) via evento
CREATE EVENT IF NOT EXISTS limpar_bans_antigos
  ON SCHEDULE EVERY 1 DAY
  DO DELETE FROM ban_ip WHERE data < NOW() - INTERVAL 24 HOUR;

-- -------------------------------------------------------------
-- Tabela: tentativas_acesso
-- Controle de brute force (igual à consulta.php)
-- -------------------------------------------------------------
CREATE TABLE IF NOT EXISTS tentativas_acesso (
    ip           VARCHAR(45) PRIMARY KEY,
    tentativas   INT         NOT NULL DEFAULT 0,
    ultima_tent  TIMESTAMP   NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- -------------------------------------------------------------
-- View: resumo_usuarios (útil para o admin)
-- -------------------------------------------------------------
CREATE OR REPLACE VIEW resumo_usuarios AS
SELECT
    u.id,
    u.username,
    u.email,
    u.solana_address,
    u.saldo_banco,
    u.is_admin,
    u.ativo,
    u.criado_em,
    COUNT(e.id) AS total_emprestimos,
    COALESCE(SUM(CASE WHEN e.status = 'ativo' THEN e.valor_total - e.valor_pago END), 0) AS divida_total
FROM usuarios u
LEFT JOIN emprestimos e ON e.usuario_id = u.id
GROUP BY u.id;
