-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Tempo de geração: 23/05/2026 às 06:47
-- Versão do servidor: 10.4.32-MariaDB
-- Versão do PHP: 8.2.12

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Banco de dados: `cine`
--

-- --------------------------------------------------------

--
-- Estrutura para tabela `login_tentativas`
--

CREATE TABLE `login_tentativas` (
  `id` int(11) NOT NULL,
  `email` varchar(160) NOT NULL,
  `ip` varchar(45) NOT NULL,
  `sucesso` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Estrutura para tabela `pedidos_ingresso`
--

CREATE TABLE `pedidos_ingresso` (
  `id` int(11) NOT NULL,
  `usuario_id` int(11) DEFAULT NULL,
  `sessao_id` int(11) NOT NULL,
  `comprador_nome` varchar(120) DEFAULT NULL,
  `comprador_curso` enum('info','adm','quimica','alimentos','enfermagem') DEFAULT NULL,
  `comprador_ano` tinyint(3) UNSIGNED DEFAULT NULL,
  `quantidade` int(11) NOT NULL,
  `valor_total` decimal(10,2) NOT NULL DEFAULT 0.00,
  `pix_codigo` varchar(180) NOT NULL,
  `codigo_acesso` varchar(32) DEFAULT NULL,
  `pix_txid` varchar(35) DEFAULT NULL,
  `status` enum('pendente','pago','cancelado') NOT NULL DEFAULT 'pendente',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT NULL ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Despejando dados para a tabela `pedidos_ingresso`
--

INSERT INTO `pedidos_ingresso` (`id`, `usuario_id`, `sessao_id`, `comprador_nome`, `comprador_curso`, `comprador_ano`, `quantidade`, `valor_total`, `pix_codigo`, `codigo_acesso`, `pix_txid`, `status`, `created_at`, `updated_at`) VALUES
(3, 3, 2, NULL, NULL, NULL, 1, 5.00, 'Emanuel lopes da Silva Comprovante', NULL, NULL, 'cancelado', '2026-04-28 01:01:37', '2026-05-23 04:29:39'),
(4, NULL, 2, 'EMANUEL LOPES DA SILVA', 'info', 3, 1, 5.00, 'Emanuel lopes da Silva Comprovante', 'CE02744837', 'CE02744837', 'cancelado', '2026-05-23 04:14:56', '2026-05-23 04:29:44');

-- --------------------------------------------------------

--
-- Estrutura para tabela `pedido_assentos`
--

CREATE TABLE `pedido_assentos` (
  `id` int(11) NOT NULL,
  `pedido_id` int(11) NOT NULL,
  `sessao_id` int(11) NOT NULL,
  `assento_numero` int(11) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Despejando dados para a tabela `pedido_assentos`
--

INSERT INTO `pedido_assentos` (`id`, `pedido_id`, `sessao_id`, `assento_numero`, `created_at`) VALUES
(1, 4, 2, 93, '2026-05-23 04:14:56');

-- --------------------------------------------------------

--
-- Estrutura para tabela `sessao_filme`
--

CREATE TABLE `sessao_filme` (
  `id` int(11) NOT NULL,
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
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `capacidade` int(11) NOT NULL DEFAULT 40,
  `preco` decimal(10,2) NOT NULL DEFAULT 0.00,
  `pix_chave` varchar(140) DEFAULT NULL,
  `pix_titular` varchar(120) DEFAULT NULL,
  `descricao` text DEFAULT NULL,
  `cartaz_url` varchar(255) DEFAULT NULL,
  `ativo` tinyint(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Despejando dados para a tabela `sessao_filme`
--

INSERT INTO `sessao_filme` (`id`, `nome_evento`, `data`, `horario_inicio`, `horario_termino`, `local`, `filme`, `genero`, `classificacao`, `duracao`, `responsavel`, `equipamentos`, `created_at`, `capacidade`, `preco`, `pix_chave`, `pix_titular`, `descricao`, `cartaz_url`, `ativo`) VALUES
(2, 'CineEtec', '2026-05-12', '08:00:00', '10:00:00', 'Salão nobre', 'Invocação do Mal 4', 'Terror', '+16', '136', '3° ADM', '', '2026-04-28 00:50:59', 225, 5.00, 'emanuellopesproo@gmail.com', 'CineEtec', '', 'https://blogger.googleusercontent.com/img/b/R29vZ2xl/AVvXsEjeOy72AeFBANvAfmaoo0PQir0DKiykzdAMpm4lxSskBd9PQt5CSLvV9fTSpbDXYVFz0Fzn4T-kdxGrErbO1boZmeur6FDSTBYt01vo6D3eV4Ucc7KWFb2K2FT2gGZiEzkmc_JuTBI30LsGq4WD82uBq1Kp0t18wz9Fzx9HqXP6d2JrHosMAEQsNe_6F-Bk/s3000', 1);

-- --------------------------------------------------------

--
-- Estrutura para tabela `usuarios`
--

CREATE TABLE `usuarios` (
  `id` int(11) NOT NULL,
  `email` varchar(160) NOT NULL,
  `senha_hash` varchar(255) NOT NULL,
  `curso` enum('info','adm','quimica','alimentos','enfermagem') NOT NULL,
  `ano` tinyint(3) UNSIGNED NOT NULL DEFAULT 1,
  `tipo` enum('usuario','admin') NOT NULL DEFAULT 'usuario',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Despejando dados para a tabela `usuarios`
--

INSERT INTO `usuarios` (`id`, `email`, `senha_hash`, `curso`, `ano`, `tipo`, `created_at`) VALUES
(1, 'admin@cineetec.com', '$2y$10$IpjsvGEMoCeZaKkN2eLNuOKcTlh4yFcCYyMy8Rzf3hI0RQiqF/hUW', 'info', 1, 'admin', '2026-04-28 00:37:30'),
(3, 'emanuellopesproo@gmail.com', '$2y$10$xBzMq7nQcmcm0rC9bqmlxuCJPIT.2W2eUCHnz3hl0lyhlyh3gOFHK', 'info', 1, 'usuario', '2026-04-28 00:45:30');

--
-- Índices para tabelas despejadas
--

--
-- Índices de tabela `login_tentativas`
--
ALTER TABLE `login_tentativas`
  ADD PRIMARY KEY (`id`),
  ADD KEY `login_tentativas_busca_idx` (`email`,`ip`,`created_at`);

--
-- Índices de tabela `pedidos_ingresso`
--
ALTER TABLE `pedidos_ingresso`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `pedidos_codigo_acesso_unique` (`codigo_acesso`),
  ADD KEY `pedidos_usuario_idx` (`usuario_id`),
  ADD KEY `pedidos_sessao_idx` (`sessao_id`);

--
-- Índices de tabela `pedido_assentos`
--
ALTER TABLE `pedido_assentos`
  ADD PRIMARY KEY (`id`),
  ADD KEY `pedido_assentos_pedido_idx` (`pedido_id`),
  ADD KEY `pedido_assentos_sessao_idx` (`sessao_id`,`assento_numero`);

--
-- Índices de tabela `sessao_filme`
--
ALTER TABLE `sessao_filme`
  ADD PRIMARY KEY (`id`);

--
-- Índices de tabela `usuarios`
--
ALTER TABLE `usuarios`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `usuarios_email_unique` (`email`);

--
-- AUTO_INCREMENT para tabelas despejadas
--

--
-- AUTO_INCREMENT de tabela `login_tentativas`
--
ALTER TABLE `login_tentativas`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=8;

--
-- AUTO_INCREMENT de tabela `pedidos_ingresso`
--
ALTER TABLE `pedidos_ingresso`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- AUTO_INCREMENT de tabela `pedido_assentos`
--
ALTER TABLE `pedido_assentos`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT de tabela `sessao_filme`
--
ALTER TABLE `sessao_filme`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT de tabela `usuarios`
--
ALTER TABLE `usuarios`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- Restrições para tabelas despejadas
--

--
-- Restrições para tabelas `pedidos_ingresso`
--
ALTER TABLE `pedidos_ingresso`
  ADD CONSTRAINT `pedidos_sessao_fk` FOREIGN KEY (`sessao_id`) REFERENCES `sessao_filme` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `pedidos_usuario_fk` FOREIGN KEY (`usuario_id`) REFERENCES `usuarios` (`id`) ON DELETE CASCADE;

--
-- Restrições para tabelas `pedido_assentos`
--
ALTER TABLE `pedido_assentos`
  ADD CONSTRAINT `pedido_assentos_pedido_fk` FOREIGN KEY (`pedido_id`) REFERENCES `pedidos_ingresso` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `pedido_assentos_sessao_fk` FOREIGN KEY (`sessao_id`) REFERENCES `sessao_filme` (`id`) ON DELETE CASCADE;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
