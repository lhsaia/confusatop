-- ============================================================================
-- CONFUSA.top - Módulo de Apoio via Pix & Transparência (MySQL)
-- Nota: As tabelas e os custos iniciais (Hospedagem R$ 24 + Domínio R$ 2)
-- já são criados automaticamente na primeira execução por apoiar/config.php.
-- Este arquivo serve como referência ou para criação manual antecipada.
-- ============================================================================

CREATE TABLE IF NOT EXISTS `apoio_contribuicoes` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `order_id` VARCHAR(100) NOT NULL,
  `amount` DECIMAL(10,2) NOT NULL,
  `user_id` INT UNSIGNED NULL DEFAULT NULL,
  `user_label` VARCHAR(160) NOT NULL DEFAULT '',
  `paid_at` DATETIME NOT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_apoio_order_id` (`order_id`),
  KEY `idx_apoio_paid_at` (`paid_at`),
  KEY `idx_apoio_user_id` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `apoio_orders_pendentes` (
  `order_id` VARCHAR(100) NOT NULL,
  `user_id` INT UNSIGNED NULL DEFAULT NULL,
  `user_label` VARCHAR(160) NOT NULL DEFAULT '',
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`order_id`),
  KEY `idx_apoio_pend_created` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `apoio_custos` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `nome` VARCHAR(120) NOT NULL,
  `descricao` VARCHAR(255) NOT NULL DEFAULT '',
  `valor_mensal` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  `ativo` TINYINT(1) NOT NULL DEFAULT 1,
  `ordem` INT UNSIGNED NOT NULL DEFAULT 0,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `apoio_vigencias` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `inicio` CHAR(7) NOT NULL,
  `valor_mensal` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  `nota` VARCHAR(255) NOT NULL DEFAULT '',
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_apoio_vigencia_inicio` (`inicio`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `apoio_webhook_logs` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `event_type` VARCHAR(50) NOT NULL DEFAULT '',
  `order_id` VARCHAR(100) NOT NULL DEFAULT '',
  `signature_status` VARCHAR(30) NOT NULL DEFAULT '',
  `order_status` VARCHAR(50) NOT NULL DEFAULT '',
  `http_code` SMALLINT UNSIGNED NOT NULL DEFAULT 200,
  `details` VARCHAR(255) NOT NULL DEFAULT '',
  `received_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_apoio_wh_received` (`received_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
