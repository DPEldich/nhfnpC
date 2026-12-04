-- ============================================================================
-- MIGRATION BO SUNG (ADDITIVE & REPLAY-SAFE) — CHUAN HOA DIA DIEM GIAO HANG ORDERS
-- Tuong thich: MySQL 8.0.16+ / MariaDB 10.4+
-- Cach chay: Chon database dich truoc (VD: `mysql <db_name> < upgrade_orders_location.sql`).
--            An toan khi chay lap lai, khong xoa bang va khong lam sai du lieu don cu.
-- ============================================================================

SET NAMES utf8mb4;
SET time_zone = '+07:00';

-- 1. Them cot snapshot tinh/thanh va quan/huyen tren bang `orders`
SET @sql = (
  SELECT IF(
    EXISTS(
      SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS
      WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'orders' AND COLUMN_NAME = 'shipping_province'
    ),
    'SELECT 1',
    'ALTER TABLE `orders` ADD COLUMN `shipping_province` VARCHAR(100) NULL DEFAULT NULL COMMENT ''Snapshot tinh/thanh chuan hoa khi dat don online'' AFTER `shipping_address`'
  )
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @sql = (
  SELECT IF(
    EXISTS(
      SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS
      WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'orders' AND COLUMN_NAME = 'shipping_district'
    ),
    'SELECT 1',
    'ALTER TABLE `orders` ADD COLUMN `shipping_district` VARCHAR(100) NULL DEFAULT NULL COMMENT ''Snapshot quan/huyen chuan hoa khi dat don online'' AFTER `shipping_province`'
  )
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- 2. Them chi muc loc theo kenh + tinh/thanh + quan/huyen
SET @sql = (
  SELECT IF(
    EXISTS(
      SELECT 1 FROM INFORMATION_SCHEMA.STATISTICS
      WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'orders' AND INDEX_NAME = 'idx_orders_location'
    ),
    'SELECT 1',
    'ALTER TABLE `orders` ADD KEY `idx_orders_location` (`order_channel`, `shipping_province`, `shipping_district`)'
  )
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- 3. Backfill deterministic cho cac don online cu co shipping_address chuan >= 3 phan doan
--    Bo qua chuoi thieu phan doan / sai dinh dang de tranh gan nhan dia diem sai; giu POS = NULL
UPDATE `orders` AS `o`
JOIN (
  SELECT
    `src`.`id`,
    CASE
      WHEN LOWER(`src`.`raw_prov`) IN (
        'tp.hcm', 'tp hcm', 'tphcm', 'tp. hcm',
        'tp. hồ chí minh', 'tp hồ chí minh', 'thành phố hồ chí minh', 'hồ chí minh',
        'ho chi minh', 'tp. ho chi minh', 'tp ho chi minh', 'thanh pho ho chi minh'
      ) THEN 'TP. Hồ Chí Minh'
      WHEN LOWER(`src`.`raw_prov`) IN (
        'hà nội', 'tp. hà nội', 'tp hà nội', 'thành phố hà nội',
        'hn', 'tp.hn', 'tp hn',
        'ha noi', 'tp. ha noi', 'tp ha noi', 'thanh pho ha noi'
      ) THEN 'TP. Hà Nội'
      WHEN LOWER(`src`.`raw_prov`) IN ('đà nẵng', 'tp. đà nẵng', 'tp đà nẵng', 'thành phố đà nẵng') THEN 'TP. Đà Nẵng'
      WHEN LOWER(`src`.`raw_prov`) IN ('hải phòng', 'tp. hải phòng', 'tp hải phòng', 'thành phố hải phòng') THEN 'TP. Hải Phòng'
      WHEN LOWER(`src`.`raw_prov`) IN ('cần thơ', 'tp. cần thơ', 'tp cần thơ', 'thành phố cần thơ') THEN 'TP. Cần Thơ'
      ELSE `src`.`raw_prov`
    END AS `norm_prov`,
    CASE
      WHEN LOWER(`src`.`raw_dist`) REGEXP '^q\\.?[[:space:]]*0*[0-9]+$'
        THEN CONCAT('Quận ', CAST(TRIM(LEADING '.' FROM TRIM(LEADING 'q' FROM REPLACE(LOWER(`src`.`raw_dist`), ' ', ''))) AS UNSIGNED))
      WHEN LOWER(`src`.`raw_dist`) REGEXP '^quận[[:space:]]+0*[0-9]+$'
        THEN CONCAT('Quận ', CAST(TRIM(SUBSTRING(`src`.`raw_dist`, 5)) AS UNSIGNED))
      WHEN LOWER(`src`.`raw_dist`) LIKE 'q.%' AND TRIM(SUBSTRING(`src`.`raw_dist`, 3)) <> ''
        THEN CONCAT('Quận ', TRIM(SUBSTRING(`src`.`raw_dist`, 3)))
      WHEN LOWER(`src`.`raw_dist`) LIKE 'quận %' AND TRIM(SUBSTRING(`src`.`raw_dist`, 5)) <> ''
        THEN CONCAT('Quận ', TRIM(SUBSTRING(`src`.`raw_dist`, 5)))
      WHEN LOWER(`src`.`raw_dist`) LIKE 'h.%' AND TRIM(SUBSTRING(`src`.`raw_dist`, 3)) <> ''
        THEN CONCAT('Huyện ', TRIM(SUBSTRING(`src`.`raw_dist`, 3)))
      WHEN LOWER(`src`.`raw_dist`) LIKE 'huyện %' AND TRIM(SUBSTRING(`src`.`raw_dist`, 6)) <> ''
        THEN CONCAT('Huyện ', TRIM(SUBSTRING(`src`.`raw_dist`, 6)))
      WHEN LOWER(`src`.`raw_dist`) LIKE 'tx.%' AND TRIM(SUBSTRING(`src`.`raw_dist`, 4)) <> ''
        THEN CONCAT('TX. ', TRIM(SUBSTRING(`src`.`raw_dist`, 4)))
      WHEN LOWER(`src`.`raw_dist`) LIKE 'tx %' AND TRIM(SUBSTRING(`src`.`raw_dist`, 4)) <> ''
        THEN CONCAT('TX. ', TRIM(SUBSTRING(`src`.`raw_dist`, 4)))
      WHEN LOWER(`src`.`raw_dist`) LIKE 'thị xã %' AND TRIM(SUBSTRING(`src`.`raw_dist`, 7)) <> ''
        THEN CONCAT('TX. ', TRIM(SUBSTRING(`src`.`raw_dist`, 7)))
      WHEN LOWER(`src`.`raw_dist`) LIKE 'tp.%' AND TRIM(SUBSTRING(`src`.`raw_dist`, 4)) <> ''
        THEN CONCAT('TP. ', TRIM(SUBSTRING(`src`.`raw_dist`, 4)))
      WHEN LOWER(`src`.`raw_dist`) LIKE 'tp %' AND TRIM(SUBSTRING(`src`.`raw_dist`, 4)) <> ''
        THEN CONCAT('TP. ', TRIM(SUBSTRING(`src`.`raw_dist`, 4)))
      WHEN LOWER(`src`.`raw_dist`) LIKE 'thành phố %' AND TRIM(SUBSTRING(`src`.`raw_dist`, 10)) <> ''
        THEN CONCAT('TP. ', TRIM(SUBSTRING(`src`.`raw_dist`, 10)))
      ELSE `src`.`raw_dist`
    END AS `norm_dist`
  FROM (
    SELECT
      `id`,
      TRIM(REPLACE(REPLACE(SUBSTRING_INDEX(`shipping_address`, ',', -1), '   ', ' '), '  ', ' ')) AS `raw_prov`,
      TRIM(REPLACE(REPLACE(SUBSTRING_INDEX(SUBSTRING_INDEX(`shipping_address`, ',', -2), ',', 1), '   ', ' '), '  ', ' ')) AS `raw_dist`,
      TRIM(SUBSTRING(`shipping_address`, 1, GREATEST(0, CHAR_LENGTH(`shipping_address`) - CHAR_LENGTH(SUBSTRING_INDEX(`shipping_address`, ',', -2)) - 1))) AS `raw_head`
    FROM `orders`
    WHERE `order_channel` = 'online'
      AND `shipping_province` IS NULL
      AND `shipping_district` IS NULL
      AND `shipping_address` IS NOT NULL
      AND TRIM(`shipping_address`) <> ''
      AND (CHAR_LENGTH(`shipping_address`) - CHAR_LENGTH(REPLACE(`shipping_address`, ',', ''))) >= 2
  ) AS `src`
  WHERE `src`.`raw_head` <> ''
    AND CHAR_LENGTH(`src`.`raw_prov`) BETWEEN 2 AND 100
    AND CHAR_LENGTH(`src`.`raw_dist`) BETWEEN 2 AND 100
    AND `src`.`raw_prov` NOT REGEXP '^[0-9]'
    AND `src`.`raw_dist` NOT REGEXP '^[0-9]'
    AND `src`.`raw_prov` NOT REGEXP '^[0-9[:punct:][:space:]]+$'
    AND `src`.`raw_dist` NOT REGEXP '^[0-9[:punct:][:space:]]+$'
    AND LOWER(`src`.`raw_prov`) NOT LIKE 'số %'
    AND LOWER(`src`.`raw_prov`) NOT LIKE 'ngõ %'
    AND LOWER(`src`.`raw_prov`) NOT LIKE 'hẻm %'
    AND LOWER(`src`.`raw_prov`) NOT LIKE 'đường %'
    AND LOWER(`src`.`raw_prov`) NOT LIKE 'phường %'
    AND LOWER(`src`.`raw_prov`) NOT LIKE 'p.%'
    AND LOWER(`src`.`raw_prov`) NOT LIKE 'xã %'
    AND LOWER(`src`.`raw_prov`) NOT LIKE 'x.%'
    AND LOWER(`src`.`raw_prov`) NOT LIKE 'thôn %'
    AND LOWER(`src`.`raw_prov`) NOT LIKE 'ấp %'
    AND LOWER(`src`.`raw_prov`) NOT LIKE 'tầng %'
    AND LOWER(`src`.`raw_prov`) NOT LIKE 'phòng %'
    AND LOWER(`src`.`raw_prov`) NOT LIKE 'lầu %'
    AND LOWER(`src`.`raw_prov`) NOT LIKE 'tại quầy%'
    AND LOWER(`src`.`raw_prov`) NOT LIKE 'giao %'
    AND LOWER(`src`.`raw_dist`) NOT LIKE 'số %'
    AND LOWER(`src`.`raw_dist`) NOT LIKE 'ngõ %'
    AND LOWER(`src`.`raw_dist`) NOT LIKE 'hẻm %'
    AND LOWER(`src`.`raw_dist`) NOT LIKE 'đường %'
    AND LOWER(`src`.`raw_dist`) NOT LIKE 'phường %'
    AND LOWER(`src`.`raw_dist`) NOT LIKE 'p.%'
    AND LOWER(`src`.`raw_dist`) NOT LIKE 'xã %'
    AND LOWER(`src`.`raw_dist`) NOT LIKE 'x.%'
    AND LOWER(`src`.`raw_dist`) NOT LIKE 'thôn %'
    AND LOWER(`src`.`raw_dist`) NOT LIKE 'ấp %'
    AND LOWER(`src`.`raw_dist`) NOT LIKE 'tầng %'
    AND LOWER(`src`.`raw_dist`) NOT LIKE 'phòng %'
    AND LOWER(`src`.`raw_dist`) NOT LIKE 'lầu %'
    AND LOWER(`src`.`raw_dist`) NOT LIKE 'tại quầy%'
    AND LOWER(`src`.`raw_dist`) NOT LIKE 'giao %'
) AS `parsed` ON `parsed`.`id` = `o`.`id`
SET
  `o`.`shipping_province` = LEFT(`parsed`.`norm_prov`, 100),
  `o`.`shipping_district` = LEFT(`parsed`.`norm_dist`, 100);
