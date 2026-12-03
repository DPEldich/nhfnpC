-- ============================================================================
-- MIGRATION BO SUNG (ADDITIVE & IDEMPOTENT) — PDO AUDIT FIX (GIU NGUYEN 35 BANG)
-- Tuong thich: MySQL 8.0.16+ / MariaDB 10.4+
-- Cach chay: Chon database dich truoc (VD: `mysql <db_name> < upgrade_pdo_audit_fix.sql`).
--            Khong xoa bang, khong mat du lieu seed hien co, an toan chay lap lai.
-- ============================================================================

SET NAMES utf8mb4;
SET time_zone = '+07:00';

-- 1. Phien ban tang don dieu (optimistic revision) cho users, products, pc_builds
SET @sql = (
  SELECT IF(
    EXISTS(
      SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS
      WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'revision'
    ),
    'SELECT 1',
    'ALTER TABLE `users` ADD COLUMN `revision` INT UNSIGNED NOT NULL DEFAULT 1 COMMENT ''Phien ban tang don dieu chong ghi de cung giay'' AFTER `updated_at`'
  )
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @sql = (
  SELECT IF(
    EXISTS(
      SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS
      WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'products' AND COLUMN_NAME = 'revision'
    ),
    'SELECT 1',
    'ALTER TABLE `products` ADD COLUMN `revision` INT UNSIGNED NOT NULL DEFAULT 1 COMMENT ''Phien ban tang don dieu chong ghi de cung giay'' AFTER `updated_at`'
  )
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @sql = (
  SELECT IF(
    EXISTS(
      SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS
      WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'pc_builds' AND COLUMN_NAME = 'revision'
    ),
    'SELECT 1',
    'ALTER TABLE `pc_builds` ADD COLUMN `revision` INT UNSIGNED NOT NULL DEFAULT 1 COMMENT ''Phien ban tang don dieu chong ghi de cung giay'' AFTER `updated_at`'
  )
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- 2. Phien ban gio hang va ma giam gia ben vung tren `carts`
SET @sql = (
  SELECT IF(
    EXISTS(
      SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS
      WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'carts' AND COLUMN_NAME = 'coupon_code'
    ),
    'SELECT 1',
    'ALTER TABLE `carts` ADD COLUMN `coupon_code` VARCHAR(50) NULL DEFAULT NULL COMMENT ''Ma giam gia dang ap dung ben vung theo gio hang DB'' AFTER `session_id`'
  )
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @sql = (
  SELECT IF(
    EXISTS(
      SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS
      WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'carts' AND COLUMN_NAME = 'version'
    ),
    'SELECT 1',
    'ALTER TABLE `carts` ADD COLUMN `version` INT UNSIGNED NOT NULL DEFAULT 1 COMMENT ''Phien ban gio hang tang don dieu cho checkout nguyen tu'' AFTER `coupon_code`'
  )
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- 3. Chong dat trung & truy vet snapshot gio hang ben vung tren `orders`
SET @sql = (
  SELECT IF(
    EXISTS(
      SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS
      WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'orders' AND COLUMN_NAME = 'checkout_token'
    ),
    'SELECT 1',
    'ALTER TABLE `orders` ADD COLUMN `checkout_token` CHAR(64) NULL DEFAULT NULL COMMENT ''SHA-256 token chong dat trung cho cung snapshot gio hang'' AFTER `pos_claim_token_hash`'
  )
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @sql = (
  SELECT IF(
    EXISTS(
      SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS
      WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'orders' AND COLUMN_NAME = 'cart_version_snapshot'
    ),
    'SELECT 1',
    'ALTER TABLE `orders` ADD COLUMN `cart_version_snapshot` BIGINT UNSIGNED NULL DEFAULT NULL COMMENT ''Phien ban gio hang DB da tieu thu khi tao don online'' AFTER `checkout_token`'
  )
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @sql = (
  SELECT IF(
    EXISTS(
      SELECT 1 FROM INFORMATION_SCHEMA.STATISTICS
      WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'orders' AND INDEX_NAME = 'uk_orders_customer_token'
    ),
    'SELECT 1',
    'ALTER TABLE `orders` ADD UNIQUE KEY `uk_orders_customer_token` (`customer_id`, `checkout_token`)'
  )
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @sql = (
  SELECT IF(
    EXISTS(
      SELECT 1 FROM INFORMATION_SCHEMA.STATISTICS
      WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'orders' AND INDEX_NAME = 'uk_orders_customer_cart_ver'
    ),
    'SELECT 1',
    'ALTER TABLE `orders` ADD UNIQUE KEY `uk_orders_customer_cart_ver` (`customer_id`, `cart_version_snapshot`)'
  )
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- 4. Bo sung thuoc tinh M.2 va gan lien ket `category_attributes` (tuy chon is_required = 0)
INSERT IGNORE INTO `attributes` (`code`, `name`, `unit`, `data_type`, `is_multi_value`, `is_filterable`, `is_highlight`, `is_compatibility_key`) VALUES
  ('m2_interface',      'Giao tiếp khe M.2',       NULL, 'text', 1, 0, 0, 1),
  ('m2_lengths',        'Chiều dài M.2 hỗ trợ',    'mm', 'text', 1, 0, 0, 1),
  ('m2_lane_sharing',   'Chia sẻ lane PCIe / SATA',NULL, 'text', 0, 0, 0, 1),
  ('storage_length_mm', 'Chuẩn chiều dài ổ M.2',   NULL, 'text', 0, 0, 0, 1);

INSERT IGNORE INTO `category_attributes` (`category_id`, `attribute_id`, `is_required`, `sort_order`)
SELECT c.id, a.id, 0, 7
FROM `categories` c
JOIN `attributes` a ON a.code = 'm2_interface'
WHERE c.slug = 'mainboard';

INSERT IGNORE INTO `category_attributes` (`category_id`, `attribute_id`, `is_required`, `sort_order`)
SELECT c.id, a.id, 0, 8
FROM `categories` c
JOIN `attributes` a ON a.code = 'm2_lengths'
WHERE c.slug = 'mainboard';

INSERT IGNORE INTO `category_attributes` (`category_id`, `attribute_id`, `is_required`, `sort_order`)
SELECT c.id, a.id, 0, 9
FROM `categories` c
JOIN `attributes` a ON a.code = 'm2_lane_sharing'
WHERE c.slug = 'mainboard';

INSERT IGNORE INTO `category_attributes` (`category_id`, `attribute_id`, `is_required`, `sort_order`)
SELECT c.id, a.id, 0, 3
FROM `categories` c
JOIN `attributes` a ON a.code = 'storage_length_mm'
WHERE c.slug = 'ssd';
