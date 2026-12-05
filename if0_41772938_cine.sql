CREATE TABLE IF NOT EXISTS `sessao_filme` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `nome_evento` varchar(100) NOT NULL,
  `data` date NOT NULL,
  `horario_inicio` time NOT NULL,
  `horario_termino` time NOT NULL,
  `local` varchar(100) DEFAULT NULL,
  `filme` varchar(150) NOT NULL,
  `genero` varchar(50) DEFAULT NULL,
  `classificacao` varchar(10) DEFAULT NULL,
  `duracao` varchar(20) DEFAULT NULL,
  `responsavel` varchar(100) DEFAULT NULL,
  `equipamentos` text DEFAULT NULL,
  `capacidade` int(11) NOT NULL DEFAULT 40,
  `preco` decimal(10,2) NOT NULL DEFAULT 0.00,
  `pix_chave` varchar(140) DEFAULT NULL,
  `pix_titular` varchar(120) DEFAULT NULL,
  `descricao` text DEFAULT NULL,
  `cartaz_url` varchar(255) DEFAULT NULL,
  `ativo` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `usuarios` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `email` varchar(160) NOT NULL,
  `senha_hash` varchar(255) NOT NULL,
  `curso` enum('info','adm','quimica','alimentos','enfermagem') NOT NULL,
  `ano` tinyint unsigned NOT NULL DEFAULT 1,
  `tipo` enum('usuario','admin') NOT NULL DEFAULT 'usuario',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `usuarios_email_unique` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `pedidos_ingresso` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `usuario_id` int(11) DEFAULT NULL,
  `sessao_id` int(11) NOT NULL,
  `comprador_nome` varchar(120) DEFAULT NULL,
  `comprador_curso` enum('info','adm','quimica','alimentos','enfermagem') DEFAULT NULL,
  `comprador_ano` tinyint unsigned DEFAULT NULL,
  `quantidade` int(11) NOT NULL,
  `valor_total` decimal(10,2) NOT NULL DEFAULT 0.00,
  `pix_codigo` varchar(180) NOT NULL,
  `codigo_acesso` varchar(32) DEFAULT NULL,
  `pix_txid` varchar(35) DEFAULT NULL,
  `status` enum('pendente','pago','cancelado') NOT NULL DEFAULT 'pendente',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT NULL ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `pedidos_usuario_idx` (`usuario_id`),
  KEY `pedidos_sessao_idx` (`sessao_id`),
  UNIQUE KEY `pedidos_codigo_acesso_unique` (`codigo_acesso`),
  CONSTRAINT `pedidos_usuario_fk` FOREIGN KEY (`usuario_id`) REFERENCES `usuarios` (`id`) ON DELETE SET NULL,
  CONSTRAINT `pedidos_sessao_fk` FOREIGN KEY (`sessao_id`) REFERENCES `sessao_filme` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `login_tentativas` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `email` varchar(160) NOT NULL,
  `ip` varchar(45) NOT NULL,
  `sucesso` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `login_tentativas_busca_idx` (`email`, `ip`, `created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `pedido_assentos` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `pedido_id` int(11) NOT NULL,
  `sessao_id` int(11) NOT NULL,
  `assento_numero` int(11) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `pedido_assentos_pedido_idx` (`pedido_id`),
  KEY `pedido_assentos_sessao_idx` (`sessao_id`, `assento_numero`),
  CONSTRAINT `pedido_assentos_pedido_fk` FOREIGN KEY (`pedido_id`) REFERENCES `pedidos_ingresso` (`id`) ON DELETE CASCADE,
  CONSTRAINT `pedido_assentos_sessao_fk` FOREIGN KEY (`sessao_id`) REFERENCES `sessao_filme` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

INSERT INTO `sessao_filme`
  (`nome_evento`, `data`, `horario_inicio`, `horario_termino`, `local`, `filme`, `genero`, `classificacao`, `duracao`, `responsavel`, `equipamentos`, `capacidade`, `preco`, `pix_chave`, `pix_titular`, `descricao`, `ativo`)
SELECT
  'CineEtec',
  DATE_ADD(CURDATE(), INTERVAL 7 DAY),
  '14:00:00',
  '16:00:00',
  'Auditorio',
  'Sessao de estreia',
  'Drama',
  'Livre',
  '120 min',
  'Coordenacao',
  'Projetor, som e telao',
  225,
  5.00,
  'emanuellopesproo@gmail.com',
  'CineEtec',
  'Filme de exemplo para testar a venda de ingressos.',
  1
WHERE NOT EXISTS (SELECT 1 FROM `sessao_filme` LIMIT 1);
