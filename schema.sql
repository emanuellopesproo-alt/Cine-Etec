-- ============================================
-- BANCO: if0_43344971_caelis
-- HOSPEDAGEM: InfinityFree
-- LOCAL/XAMPP: caeli_pars
-- ============================================
-- 
-- COMO USAR:
-- 1. Acesse o cPanel da InfinityFree
-- 2. Vá em MySQL Databases > phpMyAdmin
-- 3. Clique no banco "if0_43344971_caelis"
-- 4. Clique na aba "SQL"
-- 5. Cole o comando abaixo e execute
-- ============================================

CREATE TABLE IF NOT EXISTS reservas (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    codigo VARCHAR(32) NOT NULL UNIQUE,
    status ENUM('nova', 'em atendimento', 'confirmada', 'cancelada') NOT NULL DEFAULT 'nova',
    nome VARCHAR(120) NOT NULL,
    telefone VARCHAR(40) NOT NULL,
    email VARCHAR(160) DEFAULT NULL,
    cpf VARCHAR(14) DEFAULT NULL,
    checkin DATE NOT NULL,
    checkout DATE NOT NULL,
    diarias INT UNSIGNED NOT NULL DEFAULT 0,
    hospedes_qtd INT UNSIGNED NOT NULL DEFAULT 1,
    hospedes VARCHAR(50) NOT NULL,
    tipo VARCHAR(50) NOT NULL,
    interesses TEXT,
    observacoes TEXT,
    valor_orcamento DECIMAL(10,2) DEFAULT NULL,
    valor_diarias DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    valor_atividades DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    valor_total DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    atividades_qtd INT UNSIGNED NOT NULL DEFAULT 0,
    orcamento_observacoes TEXT,
    orcamento_enviado TINYINT(1) NOT NULL DEFAULT 0,
    orcamento_enviado_em DATETIME DEFAULT NULL,
    pagamento_provedor VARCHAR(40) DEFAULT NULL,
    pagamento_id VARCHAR(80) DEFAULT NULL,
    pagamento_status VARCHAR(40) DEFAULT NULL,
    pagamento_qr_code TEXT,
    pagamento_qr_code_base64 LONGTEXT,
    pagamento_url TEXT,
    pagamento_erro TEXT,
    pagamento_criado_em DATETIME DEFAULT NULL,
    email_hotel_enviado TINYINT(1) NOT NULL DEFAULT 0,
    email_cliente_enviado TINYINT(1) NOT NULL DEFAULT 0,
    email_enviado_em DATETIME DEFAULT NULL,
    email_erro TEXT,
    criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    atualizado_em DATETIME DEFAULT NULL,
    INDEX idx_status (status),
    INDEX idx_orcamento_enviado (orcamento_enviado),
    INDEX idx_pagamento_status (pagamento_status),
    INDEX idx_criado_em (criado_em),
    INDEX idx_periodo (checkin, checkout)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS reservas_restaurante (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    codigo VARCHAR(32) NOT NULL UNIQUE,
    status ENUM('nova', 'em atendimento', 'confirmada', 'cancelada') NOT NULL DEFAULT 'nova',
    nome VARCHAR(120) NOT NULL,
    telefone VARCHAR(40) NOT NULL,
    data_reserva DATE NOT NULL,
    servico VARCHAR(40) NOT NULL,
    pessoas_qtd INT UNSIGNED NOT NULL DEFAULT 1,
    valor_por_pessoa DECIMAL(10,2) DEFAULT NULL,
    valor_total DECIMAL(10,2) DEFAULT NULL,
    observacoes TEXT,
    criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    atualizado_em DATETIME DEFAULT NULL,
    INDEX idx_rest_status (status),
    INDEX idx_rest_servico (servico),
    INDEX idx_rest_data (data_reserva),
    INDEX idx_rest_criado_em (criado_em)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
