-- ============================================================================
-- MIGRATION BO SUNG (ADDITIVE & IDEMPOTENT) — SERIAL RESERVATION HISTORY
-- Tuong thich: MySQL 8.0.16+ / MariaDB 10.4+
-- Cach chay: Chon database dich truoc (VD: `mysql <db_name> < upgrade_serial_reservation_history.sql`).
--            Khong dung USE cung, khong xoa/dung lai bang, khong backfill du lieu cu, an toan chay lap lai.
-- ============================================================================

SET NAMES utf8mb4;
SET time_zone = '+07:00';

-- Bo sung cot JSON nullable `reservation_history` tren `product_serials` (giu nguyen 35 bang & du lieu hien co)
SET @sql = (
  SELECT IF(
    EXISTS(
      SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS
      WHERE TABLE_SCHEMA = DATABASE()
        AND TABLE_NAME = 'product_serials'
        AND COLUMN_NAME = 'reservation_history'
    ),
    'SELECT 1',
    'ALTER TABLE `product_serials` ADD COLUMN `reservation_history` JSON NULL COMMENT ''Lich su giu va giai phong serial theo don hang (NULL voi du lieu cu truoc khi ghi nhan)'' AFTER `warranty_end_date`'
  )
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
