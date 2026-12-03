-- ============================================================================
-- CO SO DU LIEU WEBSITE BAN PC, LINH KIEN & GAMING GEAR (PHP THUAN + MYSQL)
-- Phien ban: v3 — Rang buoc toan ven muc DB (InnoDB + CHECK + Composite FK);
--   cac quy tac lien bang/phan quyen/tinh gia thuc thi trong transaction PDO
--   (chi tiet tai database_design.md).
-- Tuong thich: MySQL 8.0.16+ / MariaDB 10.4+ (XAMPP / Laragon)
-- Cach dung: Chi dung de khoi tao database trong (chay de DB da co bang se bao loi 1050;
--            neu nang cap tu ban cu can giu du lieu thi dung migration rieng).
-- Engine: InnoDB | Charset: utf8mb4 | Collation: utf8mb4_unicode_ci
-- Luu y PDO: Luon chay `SET time_zone = '+07:00';` ngay khi mo ket noi PHP PDO
-- ============================================================================

CREATE DATABASE IF NOT EXISTS `pc_store_db`
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE `pc_store_db`;

SET NAMES utf8mb4;
SET time_zone = '+07:00';

-- ============================================================================
-- PHAN HE 1: PHAN QUYEN (THEO DO UU TIEN), NGUOI DUNG & NHA CUNG CAP (4 BANG)
-- ============================================================================

CREATE TABLE `roles` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `code` VARCHAR(30) NOT NULL COMMENT 'ADMIN, QLY, NV, NCC, KH',
  `name` VARCHAR(100) NOT NULL,
  `priority` INT NOT NULL COMMENT 'Do uu tien: ADMIN(100) > QLY(80) > NV(50) > NCC(30) > KH(10)',
  `description` VARCHAR(255) NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_roles_code` (`code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `users` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `role_id` INT UNSIGNED NOT NULL,
  `full_name` VARCHAR(150) NOT NULL,
  `email` VARCHAR(150) NOT NULL,
  `phone` VARCHAR(20) NULL,
  `password_hash` VARCHAR(255) NOT NULL,
  `avatar_url` VARCHAR(255) NULL,
  `status` ENUM('active', 'blocked') NOT NULL DEFAULT 'active',
  `blocked_by` BIGINT UNSIGNED NULL,
  `blocked_reason` VARCHAR(255) NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `revision` INT UNSIGNED NOT NULL DEFAULT 1 COMMENT 'Phien ban tang don dieu chong ghi de cung giay',
  `deleted_at` TIMESTAMP NULL DEFAULT NULL COMMENT 'Soft delete cho ADMIN de bao toan lich su don/thu chi',
  `active_email` VARCHAR(150) GENERATED ALWAYS AS (
    CASE WHEN `deleted_at` IS NULL THEN `email` ELSE NULL END
  ) STORED COMMENT 'Cho phep dang ky lai email sau khi tai khoan cu bi soft delete',
  `active_phone` VARCHAR(20) GENERATED ALWAYS AS (
    CASE WHEN `deleted_at` IS NULL THEN `phone` ELSE NULL END
  ) STORED COMMENT 'Cho phep dang ky lai SDT sau khi tai khoan cu bi soft delete',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_users_active_email` (`active_email`),
  UNIQUE KEY `uk_users_active_phone` (`active_phone`),
  KEY `idx_users_role_status` (`role_id`, `status`),
  CONSTRAINT `fk_users_role` FOREIGN KEY (`role_id`) REFERENCES `roles` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `fk_users_blocked_by` FOREIGN KEY (`blocked_by`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `user_addresses` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` BIGINT UNSIGNED NOT NULL,
  `receiver_name` VARCHAR(150) NOT NULL,
  `receiver_phone` VARCHAR(20) NOT NULL,
  `province` VARCHAR(100) NOT NULL,
  `district` VARCHAR(100) NOT NULL,
  `ward` VARCHAR(100) NOT NULL,
  `street_address` VARCHAR(255) NOT NULL,
  `is_default` TINYINT(1) NOT NULL DEFAULT 0,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_user_addresses_user` (`user_id`),
  CONSTRAINT `fk_user_addresses_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE RESTRICT,
  CONSTRAINT `ck_user_addr_default` CHECK (`is_default` IN (0, 1))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `suppliers` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` BIGINT UNSIGNED NOT NULL COMMENT 'Tai khoan dang nhap cua NCC (PDO kiem tra role = NCC)',
  `code` VARCHAR(50) NOT NULL,
  `company_name` VARCHAR(200) NOT NULL,
  `contact_name` VARCHAR(150) NULL,
  `phone` VARCHAR(20) NOT NULL,
  `email` VARCHAR(150) NULL,
  `address` VARCHAR(255) NULL,
  `tax_code` VARCHAR(50) NULL,
  `created_by` BIGINT UNSIGNED NULL COMMENT 'QLY tao doi tac',
  `status` ENUM('active', 'inactive') NOT NULL DEFAULT 'active' COMMENT 'Quan he thuong mai; quyen dang nhap cong NCC xem o users.status/deleted_at',
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_suppliers_user` (`user_id`),
  UNIQUE KEY `uk_suppliers_code` (`code`),
  CONSTRAINT `fk_suppliers_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `fk_suppliers_created_by` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- PHAN HE 2: DANH MUC, SAN PHAM, BIEN THE, PC RAP SAN & THONG SO (9 BANG)
-- ============================================================================

CREATE TABLE `categories` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `parent_id` INT UNSIGNED NULL,
  `name` VARCHAR(150) NOT NULL,
  `slug` VARCHAR(180) NOT NULL,
  `component_slot` ENUM('cpu','mainboard','ram','vga','ssd','hdd','psu','case','cooler','fan','monitor','keyboard','mouse','headset','other') NULL COMMENT 'Map truc tiep vao slot tren trang Build PC',
  `icon_url` VARCHAR(255) NULL,
  `sort_order` INT NOT NULL DEFAULT 0,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_categories_slug` (`slug`),
  KEY `idx_categories_parent` (`parent_id`),
  KEY `idx_categories_slot` (`component_slot`),
  CONSTRAINT `fk_categories_parent` FOREIGN KEY (`parent_id`) REFERENCES `categories` (`id`) ON DELETE SET NULL ON UPDATE RESTRICT,
  CONSTRAINT `ck_categories_active` CHECK (`is_active` IN (0, 1))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `brands` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name` VARCHAR(120) NOT NULL,
  `slug` VARCHAR(150) NOT NULL,
  `logo_url` VARCHAR(255) NULL,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_brands_name` (`name`),
  UNIQUE KEY `uk_brands_slug` (`slug`),
  CONSTRAINT `ck_brands_active` CHECK (`is_active` IN (0, 1))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `products` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `category_id` INT UNSIGNED NOT NULL,
  `brand_id` INT UNSIGNED NULL,
  `product_type` ENUM('component', 'prebuilt_pc', 'gear', 'accessory') NOT NULL DEFAULT 'component',
  `name` VARCHAR(255) NOT NULL,
  `slug` VARCHAR(280) NOT NULL,
  `short_description` TEXT NULL,
  `description` LONGTEXT NULL,
  `warranty_months` SMALLINT UNSIGNED NOT NULL DEFAULT 12 COMMENT 'Voi prebuilt_pc de 0: bao hanh theo tung linh kien',
  `has_serial` TINYINT(1) NOT NULL DEFAULT 1 COMMENT '1 = quan ly ma serial; 0 = phu kien nho hoac prebuilt_pc (serial o linh kien le)',
  `created_by` BIGINT UNSIGNED NULL COMMENT 'QLY them san pham',
  `is_featured` TINYINT(1) NOT NULL DEFAULT 0,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `revision` INT UNSIGNED NOT NULL DEFAULT 1 COMMENT 'Phien ban tang don dieu chong ghi de cung giay',
  `deleted_at` TIMESTAMP NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_products_slug` (`slug`),
  KEY `idx_products_cat_type_active` (`category_id`, `product_type`, `is_active`),
  KEY `idx_products_brand` (`brand_id`),
  CONSTRAINT `fk_products_category` FOREIGN KEY (`category_id`) REFERENCES `categories` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `fk_products_brand` FOREIGN KEY (`brand_id`) REFERENCES `brands` (`id`) ON DELETE SET NULL ON UPDATE RESTRICT,
  CONSTRAINT `fk_products_created_by` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE RESTRICT,
  CONSTRAINT `ck_products_flags` CHECK (`has_serial` IN (0, 1) AND `is_featured` IN (0, 1) AND `is_active` IN (0, 1))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `product_variants` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `product_id` BIGINT UNSIGNED NOT NULL,
  `sku` VARCHAR(80) NOT NULL COMMENT 'Ma SKU dung de quet/nhap ban hang',
  `variant_name` VARCHAR(150) NOT NULL DEFAULT 'Mặc định' COMMENT 'VD: Den / Red Switch, 16GB DDR5, Mac dinh',
  `price` DECIMAL(15,2) NOT NULL COMMENT 'Gia niem yet',
  `sale_price` DECIMAL(15,2) NULL COMMENT 'Gia khuyen mai thuong (neu co)',
  `cost_price` DECIMAL(15,2) NOT NULL DEFAULT 0.00 COMMENT 'Gia nhap gan nhat (tham khao; gia von don hang chot tai phieu xuat)',
  `stock_quantity` INT NOT NULL DEFAULT 0 COMMENT 'Ton kho co the ban; voi prebuilt_pc tinh dong tu pc_prebuilt_items',
  `image_url` VARCHAR(255) NULL,
  `is_default` TINYINT(1) NOT NULL DEFAULT 0,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_variants_sku` (`sku`),
  UNIQUE KEY `uk_variant_product` (`id`, `product_id`),
  KEY `idx_variants_product` (`product_id`),
  CONSTRAINT `fk_variants_product` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `ck_variants_price` CHECK (
    `price` >= 0 AND `cost_price` >= 0 AND (`sale_price` IS NULL OR (`sale_price` >= 0 AND `sale_price` <= `price`))
  ),
  CONSTRAINT `ck_variants_stock` CHECK (`stock_quantity` >= 0),
  CONSTRAINT `ck_variants_flags` CHECK (`is_default` IN (0, 1) AND `is_active` IN (0, 1))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `product_images` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `product_id` BIGINT UNSIGNED NOT NULL,
  `variant_id` BIGINT UNSIGNED NULL,
  `image_url` VARCHAR(255) NOT NULL,
  `is_thumbnail` TINYINT(1) NOT NULL DEFAULT 0,
  `sort_order` INT NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  KEY `idx_product_images_product` (`product_id`),
  CONSTRAINT `fk_product_images_product` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE CASCADE ON UPDATE RESTRICT,
  CONSTRAINT `fk_product_images_variant_product` FOREIGN KEY (`variant_id`, `product_id`) REFERENCES `product_variants` (`id`, `product_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `ck_product_images_thumb` CHECK (`is_thumbnail` IN (0, 1))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `pc_prebuilt_items` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `prebuilt_variant_id` BIGINT UNSIGNED NOT NULL COMMENT 'SKU cha cua bo PC rap san (PDO kiem tra product_type = prebuilt_pc)',
  `component_variant_id` BIGINT UNSIGNED NOT NULL COMMENT 'SKU linh kien le (PDO kiem tra 1 cap, khong long prebuilt_pc)',
  `slot_type` ENUM('cpu','mainboard','ram','vga','ssd','hdd','psu','case','cooler','fan','other') NOT NULL,
  `quantity` INT UNSIGNED NOT NULL DEFAULT 1,
  `sort_order` INT NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_prebuilt_variant_component` (`prebuilt_variant_id`, `component_variant_id`),
  KEY `idx_prebuilt_items_comp` (`component_variant_id`),
  CONSTRAINT `fk_prebuilt_parent_sku` FOREIGN KEY (`prebuilt_variant_id`) REFERENCES `product_variants` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `fk_prebuilt_component_sku` FOREIGN KEY (`component_variant_id`) REFERENCES `product_variants` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `ck_prebuilt_not_self` CHECK (`prebuilt_variant_id` <> `component_variant_id`),
  CONSTRAINT `ck_prebuilt_qty` CHECK (`quantity` > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `attributes` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `code` VARCHAR(60) NOT NULL COMMENT 'socket, ram_type, form_factor, supported_form_factor, tdp_watt, psu_wattage...',
  `name` VARCHAR(120) NOT NULL,
  `unit` VARCHAR(30) NULL,
  `data_type` ENUM('text', 'number') NOT NULL DEFAULT 'text',
  `is_multi_value` TINYINT(1) NOT NULL DEFAULT 0 COMMENT '1 = cho phep nhieu dong gia tri (VD: supported_socket, supported_form_factor)',
  `is_filterable` TINYINT(1) NOT NULL DEFAULT 1,
  `is_highlight` TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'Hien thi icon tom tat ngoai card san pham',
  `is_compatibility_key` TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'Dung de check tuong thich trong Build PC',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_attributes_code` (`code`),
  CONSTRAINT `ck_attributes_flags` CHECK (
    `is_multi_value` IN (0, 1) AND `is_filterable` IN (0, 1) AND `is_highlight` IN (0, 1) AND `is_compatibility_key` IN (0, 1)
  )
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `category_attributes` (
  `category_id` INT UNSIGNED NOT NULL,
  `attribute_id` INT UNSIGNED NOT NULL,
  `is_required` TINYINT(1) NOT NULL DEFAULT 0,
  `sort_order` INT NOT NULL DEFAULT 0,
  PRIMARY KEY (`category_id`, `attribute_id`),
  CONSTRAINT `fk_cat_attr_category` FOREIGN KEY (`category_id`) REFERENCES `categories` (`id`) ON DELETE CASCADE ON UPDATE RESTRICT,
  CONSTRAINT `fk_cat_attr_attribute` FOREIGN KEY (`attribute_id`) REFERENCES `attributes` (`id`) ON DELETE CASCADE ON UPDATE RESTRICT,
  CONSTRAINT `ck_cat_attr_req` CHECK (`is_required` IN (0, 1))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `product_attributes` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `product_id` BIGINT UNSIGNED NOT NULL,
  `variant_id` BIGINT UNSIGNED NULL COMMENT 'NULL = thong so chung ca san pham; non-NULL = rieng bien the',
  `attribute_id` INT UNSIGNED NOT NULL,
  `value_text` VARCHAR(191) NOT NULL COMMENT 'Gia tri chuan hoa; thuoc tinh don (is_multi_value=0) & so (value_number) duoc chuan hoa trong transaction PDO',
  `value_number` DECIMAL(12,2) NULL COMMENT 'Nguon chuan cho attribute.data_type = number',
  `variant_scope` BIGINT UNSIGNED GENERATED ALWAYS AS (COALESCE(`variant_id`, 0)) STORED,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_prod_attr_scope_val` (`product_id`, `attribute_id`, `variant_scope`, `value_text`),
  KEY `idx_prod_attr_filter` (`attribute_id`, `value_text`),
  KEY `idx_prod_attr_numeric` (`attribute_id`, `value_number`),
  KEY `idx_prod_attr_product` (`product_id`, `attribute_id`),
  CONSTRAINT `fk_prod_attr_product` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE CASCADE ON UPDATE RESTRICT,
  CONSTRAINT `fk_prod_attr_variant_product` FOREIGN KEY (`variant_id`, `product_id`) REFERENCES `product_variants` (`id`, `product_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `fk_prod_attr_attribute` FOREIGN KEY (`attribute_id`) REFERENCES `attributes` (`id`) ON DELETE CASCADE ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- PHAN HE 3: BUILD PC (2 BANG)
-- ============================================================================

CREATE TABLE `pc_builds` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` BIGINT UNSIGNED NULL,
  `session_id` VARCHAR(128) NULL,
  `name` VARCHAR(150) NOT NULL DEFAULT 'Cấu hình 1',
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `revision` INT UNSIGNED NOT NULL DEFAULT 1 COMMENT 'Phien ban tang don dieu chong ghi de cung giay',
  PRIMARY KEY (`id`),
  KEY `idx_pc_builds_user` (`user_id`),
  KEY `idx_pc_builds_session` (`session_id`),
  CONSTRAINT `fk_pc_builds_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `ck_pc_builds_owner` CHECK ((`user_id` IS NULL) <> (`session_id` IS NULL))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `pc_build_items` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `build_id` BIGINT UNSIGNED NOT NULL,
  `slot_type` ENUM('cpu','mainboard','ram','vga','ssd','hdd','psu','case','cooler','fan','monitor','keyboard','mouse','headset','other') NOT NULL,
  `variant_id` BIGINT UNSIGNED NOT NULL,
  `quantity` INT UNSIGNED NOT NULL DEFAULT 1,
  `single_slot` VARCHAR(20) GENERATED ALWAYS AS (
    CASE WHEN `slot_type` IN ('cpu','mainboard','vga','psu','case','cooler') THEN `slot_type` ELSE NULL END
  ) STORED COMMENT 'Moi build chi co toi da 1 dong cho cac khe don (cpu/main/vga/psu/case/cooler)',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_build_slot_variant` (`build_id`, `slot_type`, `variant_id`),
  UNIQUE KEY `uk_build_single_slot` (`build_id`, `single_slot`),
  CONSTRAINT `fk_build_items_build` FOREIGN KEY (`build_id`) REFERENCES `pc_builds` (`id`) ON DELETE CASCADE ON UPDATE RESTRICT,
  CONSTRAINT `fk_build_items_variant` FOREIGN KEY (`variant_id`) REFERENCES `product_variants` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `ck_build_items_qty` CHECK (`quantity` > 0),
  CONSTRAINT `ck_build_single_qty` CHECK (
    `slot_type` NOT IN ('cpu','mainboard','vga','psu','case','cooler') OR `quantity` = 1
  )
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- PHAN HE 4: KHUYEN MAI, FLASH SALE, GIO HANG & DON HANG ONLINE + POS (8 BANG)
-- ============================================================================

CREATE TABLE `promotions` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `code` VARCHAR(50) NULL COMMENT 'NULL neu la chuong trinh tu dong ap dung (VD: giam gia NV)',
  `name` VARCHAR(200) NOT NULL,
  `discount_type` ENUM('percent', 'fixed') NOT NULL,
  `discount_value` DECIMAL(15,2) NOT NULL,
  `max_discount_amount` DECIMAL(15,2) NULL,
  `min_order_amount` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  `applicable_role_id` INT UNSIGNED NULL COMMENT 'NULL = moi khach; role_id cua NV = uu dai nhan vien',
  `is_auto_apply` TINYINT(1) NOT NULL DEFAULT 0,
  `usage_limit` INT UNSIGNED NULL,
  `used_count` INT UNSIGNED NOT NULL DEFAULT 0,
  `start_at` DATETIME NOT NULL,
  `end_at` DATETIME NOT NULL,
  `created_by` BIGINT UNSIGNED NULL COMMENT 'QLY tao khuyen mai',
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_promotions_code` (`code`),
  KEY `idx_promotions_active_time` (`is_active`, `start_at`, `end_at`),
  CONSTRAINT `fk_promotions_role` FOREIGN KEY (`applicable_role_id`) REFERENCES `roles` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `fk_promotions_created_by` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE RESTRICT,
  CONSTRAINT `ck_promotions_valid` CHECK (
    `end_at` > `start_at`
    AND `discount_value` > 0
    AND (`discount_type` <> 'percent' OR `discount_value` <= 100)
    AND `min_order_amount` >= 0
    AND (`max_discount_amount` IS NULL OR `max_discount_amount` >= 0)
    AND (`usage_limit` IS NULL OR `used_count` <= `usage_limit`)
    AND `is_auto_apply` IN (0, 1)
    AND `is_active` IN (0, 1)
    AND (`is_auto_apply` = 1 OR NULLIF(TRIM(`code`), '') IS NOT NULL)
  )
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `flash_sales` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name` VARCHAR(200) NOT NULL,
  `start_at` DATETIME NOT NULL,
  `end_at` DATETIME NOT NULL,
  `created_by` BIGINT UNSIGNED NULL COMMENT 'QLY mo flash sale',
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_flash_sales_time` (`is_active`, `start_at`, `end_at`),
  CONSTRAINT `fk_flash_sales_created_by` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE RESTRICT,
  CONSTRAINT `ck_flash_sales_time` CHECK (`end_at` > `start_at` AND `is_active` IN (0, 1))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `flash_sale_items` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `flash_sale_id` BIGINT UNSIGNED NOT NULL,
  `variant_id` BIGINT UNSIGNED NOT NULL,
  `flash_price` DECIMAL(15,2) NOT NULL,
  `quantity_limit` INT UNSIGNED NOT NULL,
  `sold_count` INT UNSIGNED NOT NULL DEFAULT 0,
  `max_per_user` INT UNSIGNED NOT NULL DEFAULT 1,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_flash_sale_variant` (`flash_sale_id`, `variant_id`),
  UNIQUE KEY `uk_fsi_id_variant` (`id`, `variant_id`),
  CONSTRAINT `fk_fs_items_sale` FOREIGN KEY (`flash_sale_id`) REFERENCES `flash_sales` (`id`) ON DELETE CASCADE ON UPDATE RESTRICT,
  CONSTRAINT `fk_fs_items_variant` FOREIGN KEY (`variant_id`) REFERENCES `product_variants` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `ck_fs_items_valid` CHECK (
    `flash_price` >= 0
    AND `quantity_limit` > 0
    AND `sold_count` <= `quantity_limit`
    AND `max_per_user` >= 1
    AND `max_per_user` <= `quantity_limit`
  )
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `carts` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` BIGINT UNSIGNED NULL,
  `session_id` VARCHAR(128) NULL,
  `coupon_code` VARCHAR(50) NULL DEFAULT NULL COMMENT 'Ma giam gia dang ap dung ben vung theo gio hang DB',
  `version` INT UNSIGNED NOT NULL DEFAULT 1 COMMENT 'Phien ban gio hang tang don dieu cho checkout nguyen tu',
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_carts_user` (`user_id`),
  UNIQUE KEY `uk_carts_session` (`session_id`),
  CONSTRAINT `fk_carts_owner` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `ck_carts_owner` CHECK ((`user_id` IS NULL) <> (`session_id` IS NULL))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `cart_items` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `cart_id` BIGINT UNSIGNED NOT NULL,
  `variant_id` BIGINT UNSIGNED NOT NULL,
  `quantity` INT UNSIGNED NOT NULL DEFAULT 1,
  `added_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_cart_variant` (`cart_id`, `variant_id`),
  CONSTRAINT `fk_cart_items_cart` FOREIGN KEY (`cart_id`) REFERENCES `carts` (`id`) ON DELETE CASCADE ON UPDATE RESTRICT,
  CONSTRAINT `fk_cart_items_variant` FOREIGN KEY (`variant_id`) REFERENCES `product_variants` (`id`) ON DELETE CASCADE ON UPDATE RESTRICT,
  CONSTRAINT `ck_cart_items_qty` CHECK (`quantity` > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `orders` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `order_code` VARCHAR(40) NOT NULL,
  `order_channel` ENUM('online', 'offline_pos') NOT NULL DEFAULT 'online',
  `customer_id` BIGINT UNSIGNED NULL COMMENT 'KH hoac NV tu mua hang; NULL neu khach vang lai mua POS',
  `staff_id` BIGINT UNSIGNED NULL COMMENT 'NV thanh toan POS hoac NV xu ly don online',
  `promotion_id` BIGINT UNSIGNED NULL,
  `subtotal` DECIMAL(15,2) NOT NULL,
  `discount_amount` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  `shipping_fee` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  `total_amount` DECIMAL(15,2) NOT NULL,
  `payment_method` ENUM('cod', 'bank_transfer', 'cash', 'card', 'momo', 'vnpay') NOT NULL DEFAULT 'cod',
  `payment_status` ENUM('unpaid', 'paid', 'refunded') NOT NULL DEFAULT 'unpaid',
  `order_status` ENUM('pending', 'confirmed', 'shipping', 'completed', 'cancelled') NOT NULL DEFAULT 'pending',
  `customer_name` VARCHAR(150) NOT NULL,
  `customer_phone` VARCHAR(20) NOT NULL,
  `shipping_address` VARCHAR(255) NULL,
  `pos_claim_token_hash` CHAR(64) NULL COMMENT 'SHA-256 ma bi mat in tren hoa don POS vang lai de xac thuc bao hanh/nhan don',
  `checkout_token` CHAR(64) NULL DEFAULT NULL COMMENT 'SHA-256 token chong dat trung cho cung snapshot gio hang',
  `cart_version_snapshot` BIGINT UNSIGNED NULL DEFAULT NULL COMMENT 'Phien ban gio hang DB da tieu thu khi tao don online',
  `note` TEXT NULL,
  `paid_at` DATETIME NULL,
  `completed_at` DATETIME NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_orders_code` (`order_code`),
  UNIQUE KEY `uk_orders_pos_token` (`pos_claim_token_hash`),
  UNIQUE KEY `uk_orders_customer_token` (`customer_id`, `checkout_token`),
  UNIQUE KEY `uk_orders_customer_cart_ver` (`customer_id`, `cart_version_snapshot`),
  KEY `idx_orders_customer_status` (`customer_id`, `order_status`),
  KEY `idx_orders_created_channel` (`created_at`, `order_channel`),
  CONSTRAINT `fk_orders_customer` FOREIGN KEY (`customer_id`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE RESTRICT,
  CONSTRAINT `fk_orders_staff` FOREIGN KEY (`staff_id`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE RESTRICT,
  CONSTRAINT `fk_orders_promotion` FOREIGN KEY (`promotion_id`) REFERENCES `promotions` (`id`) ON DELETE SET NULL ON UPDATE RESTRICT,
  CONSTRAINT `ck_orders_amount` CHECK (
    `subtotal` >= 0
    AND `shipping_fee` >= 0
    AND `discount_amount` >= 0
    AND `discount_amount` <= `subtotal`
    AND `total_amount` = `subtotal` - `discount_amount` + `shipping_fee`
  )
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `order_items` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `order_id` BIGINT UNSIGNED NOT NULL,
  `variant_id` BIGINT UNSIGNED NOT NULL,
  `flash_sale_item_id` BIGINT UNSIGNED NULL,
  `product_type_snapshot` ENUM('component', 'prebuilt_pc', 'gear', 'accessory') NOT NULL,
  `product_name_snapshot` VARCHAR(255) NOT NULL,
  `sku_snapshot` VARCHAR(80) NOT NULL,
  `quantity` INT UNSIGNED NOT NULL,
  `unit_price` DECIMAL(15,2) NOT NULL,
  `line_total` DECIMAL(15,2) NOT NULL,
  `warranty_months` SMALLINT UNSIGNED NOT NULL DEFAULT 12,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_order_items_id_variant` (`id`, `variant_id`),
  KEY `idx_order_items_order` (`order_id`),
  KEY `idx_order_items_variant` (`variant_id`),
  CONSTRAINT `fk_order_items_order` FOREIGN KEY (`order_id`) REFERENCES `orders` (`id`) ON DELETE CASCADE ON UPDATE RESTRICT,
  CONSTRAINT `fk_order_items_variant` FOREIGN KEY (`variant_id`) REFERENCES `product_variants` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `fk_order_items_flash_variant` FOREIGN KEY (`flash_sale_item_id`, `variant_id`) REFERENCES `flash_sale_items` (`id`, `variant_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `ck_order_items_amount` CHECK (
    `quantity` > 0 AND `unit_price` >= 0 AND `line_total` = `unit_price` * `quantity`
  )
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `order_item_components` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `order_item_id` BIGINT UNSIGNED NOT NULL COMMENT 'Tro ve dong prebuilt_pc trong order_items',
  `component_variant_id` BIGINT UNSIGNED NOT NULL,
  `slot_type` ENUM('cpu','mainboard','ram','vga','ssd','hdd','psu','case','cooler','fan','other') NOT NULL,
  `component_name_snapshot` VARCHAR(255) NOT NULL,
  `sku_snapshot` VARCHAR(80) NOT NULL,
  `quantity` INT UNSIGNED NOT NULL COMMENT 'Tong SL linh kien xuat cho dong PC nay (da nhan so bo)',
  `warranty_months` SMALLINT UNSIGNED NOT NULL DEFAULT 12,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_oic_id_variant` (`id`, `component_variant_id`),
  KEY `idx_oic_order_item` (`order_item_id`),
  CONSTRAINT `fk_oic_order_item` FOREIGN KEY (`order_item_id`) REFERENCES `order_items` (`id`) ON DELETE CASCADE ON UPDATE RESTRICT,
  CONSTRAINT `fk_oic_variant` FOREIGN KEY (`component_variant_id`) REFERENCES `product_variants` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `ck_oic_qty` CHECK (`quantity` > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- PHAN HE 5: KHO (NHAP/XUAT), MA SERIAL & SO THU CHI (5 BANG)
-- ============================================================================

CREATE TABLE `inventory_receipts` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `receipt_code` VARCHAR(40) NOT NULL,
  `receipt_type` ENUM('import', 'export') NOT NULL,
  `reason` ENUM(
    'supplier_import',
    'order_sale',
    'customer_return',
    'warranty_return_supplier',
    'warranty_receive_supplier',
    'warranty_replacement',
    'damaged',
    'adjustment'
  ) NOT NULL,
  `supplier_id` BIGINT UNSIGNED NULL COMMENT 'Bat buoc khi reason = supplier_import',
  `order_id` BIGINT UNSIGNED NULL COMMENT 'Bat buoc khi reason IN (order_sale, customer_return)',
  `reversal_of_id` BIGINT UNSIGNED NULL COMMENT 'Bat buoc khi reason = customer_return; chong dao 2 lan',
  `sale_order_once` BIGINT UNSIGNED GENERATED ALWAYS AS (
    CASE WHEN `reason` = 'order_sale' THEN `order_id` ELSE NULL END
  ) STORED COMMENT 'Moi don hang chi co toi da 1 phieu xuat ban (order_sale)',
  `created_by` BIGINT UNSIGNED NOT NULL COMMENT 'QLY hoac NV lap phieu',
  `total_amount` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  `note` TEXT NULL,
  `receipt_date` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_receipts_code` (`receipt_code`),
  UNIQUE KEY `uk_receipts_reversal` (`reversal_of_id`),
  UNIQUE KEY `uk_receipts_one_sale_order` (`sale_order_once`),
  KEY `idx_receipts_type_date` (`receipt_type`, `receipt_date`),
  CONSTRAINT `fk_receipts_supplier` FOREIGN KEY (`supplier_id`) REFERENCES `suppliers` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `fk_receipts_order` FOREIGN KEY (`order_id`) REFERENCES `orders` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `fk_receipts_reversal` FOREIGN KEY (`reversal_of_id`) REFERENCES `inventory_receipts` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `fk_receipts_created_by` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `ck_receipts_total` CHECK (`total_amount` >= 0),
  CONSTRAINT `ck_receipt_sources` CHECK (
    (`reason` <> 'supplier_import' OR (`receipt_type` = 'import' AND `supplier_id` IS NOT NULL))
    AND (`reason` <> 'order_sale' OR (`receipt_type` = 'export' AND `order_id` IS NOT NULL))
    AND (`reason` <> 'customer_return' OR (`receipt_type` = 'import' AND `order_id` IS NOT NULL AND `reversal_of_id` IS NOT NULL))
  )
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `inventory_receipt_items` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `receipt_id` BIGINT UNSIGNED NOT NULL,
  `variant_id` BIGINT UNSIGNED NOT NULL,
  `origin_item_id` BIGINT UNSIGNED NULL COMMENT 'Tro ve dong phieu nhap goc cung SKU (bat buoc ghi khi xuat SKU khong serial co bao hanh)',
  `order_item_id` BIGINT UNSIGNED NULL COMMENT 'Gan khi xuat ban le',
  `order_item_component_id` BIGINT UNSIGNED NULL COMMENT 'Gan khi xuat linh kien trong bo PC rap san',
  `quantity` INT UNSIGNED NOT NULL,
  `unit_cost` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  `line_total` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_iri_id_variant` (`id`, `variant_id`),
  KEY `idx_receipt_items_receipt` (`receipt_id`),
  CONSTRAINT `fk_receipt_items_receipt` FOREIGN KEY (`receipt_id`) REFERENCES `inventory_receipts` (`id`) ON DELETE CASCADE ON UPDATE RESTRICT,
  CONSTRAINT `fk_receipt_items_variant` FOREIGN KEY (`variant_id`) REFERENCES `product_variants` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `fk_iri_origin_variant` FOREIGN KEY (`origin_item_id`, `variant_id`) REFERENCES `inventory_receipt_items` (`id`, `variant_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `fk_iri_sale_variant` FOREIGN KEY (`order_item_id`, `variant_id`) REFERENCES `order_items` (`id`, `variant_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `fk_iri_comp_variant` FOREIGN KEY (`order_item_component_id`, `variant_id`) REFERENCES `order_item_components` (`id`, `component_variant_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `ck_iri_amount` CHECK (`quantity` > 0 AND `unit_cost` >= 0 AND `line_total` = `unit_cost` * `quantity`),
  CONSTRAINT `ck_iri_sale_ref` CHECK (`order_item_id` IS NULL OR `order_item_component_id` IS NULL)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `product_serials` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `serial_code` VARCHAR(100) NOT NULL COMMENT 'Ma dinh danh tung san pham dung cho POS va Bao hanh',
  `variant_id` BIGINT UNSIGNED NOT NULL,
  `supplier_id` BIGINT UNSIGNED NOT NULL COMMENT 'Truy xuat NCC khi gui bao hanh',
  `import_receipt_id` BIGINT UNSIGNED NOT NULL,
  `order_item_id` BIGINT UNSIGNED NULL COMMENT 'Gan khi ban le (khop dung variant_id)',
  `order_item_component_id` BIGINT UNSIGNED NULL COMMENT 'Gan khi la linh kien trong bo PC rap san da ban',
  `status` ENUM('in_stock', 'reserved', 'sold', 'warranty_processing', 'quarantine', 'returned_to_supplier', 'defective') NOT NULL DEFAULT 'in_stock',
  `warranty_start_date` DATE NULL,
  `warranty_end_date` DATE NULL,
  `reservation_history` JSON NULL COMMENT 'Lich su giu va giai phong serial theo don hang (NULL voi du lieu cu truoc khi ghi nhan)',
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_serials_code` (`serial_code`),
  UNIQUE KEY `uk_serials_id_variant` (`id`, `variant_id`),
  KEY `idx_serials_variant_status` (`variant_id`, `status`),
  KEY `idx_serials_supplier` (`supplier_id`),
  CONSTRAINT `fk_serials_variant` FOREIGN KEY (`variant_id`) REFERENCES `product_variants` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `fk_serials_supplier` FOREIGN KEY (`supplier_id`) REFERENCES `suppliers` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `fk_serials_import` FOREIGN KEY (`import_receipt_id`) REFERENCES `inventory_receipts` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `fk_serial_sale_variant` FOREIGN KEY (`order_item_id`, `variant_id`) REFERENCES `order_items` (`id`, `variant_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `fk_serial_comp_variant` FOREIGN KEY (`order_item_component_id`, `variant_id`) REFERENCES `order_item_components` (`id`, `component_variant_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `ck_serial_links` CHECK (
    (`order_item_id` IS NULL OR `order_item_component_id` IS NULL)
    AND (`status` <> 'in_stock' OR (`order_item_id` IS NULL AND `order_item_component_id` IS NULL))
    AND (`status` NOT IN ('reserved', 'sold', 'warranty_processing') OR (`order_item_id` IS NOT NULL OR `order_item_component_id` IS NOT NULL))
  ),
  CONSTRAINT `ck_serial_dates` CHECK (
    `warranty_end_date` IS NULL OR (`warranty_start_date` IS NOT NULL AND `warranty_end_date` >= `warranty_start_date`)
  )
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `inventory_receipt_item_serials` (
  `receipt_item_id` BIGINT UNSIGNED NOT NULL,
  `serial_id` BIGINT UNSIGNED NOT NULL,
  `variant_id` BIGINT UNSIGNED NOT NULL COMMENT 'Bao dam serial va dong phieu kho luon cung 1 SKU',
  PRIMARY KEY (`receipt_item_id`, `serial_id`),
  KEY `idx_iris_serial` (`serial_id`, `receipt_item_id`),
  CONSTRAINT `fk_iris_receipt_variant` FOREIGN KEY (`receipt_item_id`, `variant_id`) REFERENCES `inventory_receipt_items` (`id`, `variant_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `fk_iris_serial_variant` FOREIGN KEY (`serial_id`, `variant_id`) REFERENCES `product_serials` (`id`, `variant_id`) ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `financial_transactions` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `transaction_code` VARCHAR(40) NOT NULL,
  `event_key` VARCHAR(100) NOT NULL COMMENT 'Khoa chong retry nghiep vu, VD: sale:123, refund:123, import:456',
  `type` ENUM('income', 'expense') NOT NULL,
  `category` ENUM('order_sale', 'stock_import', 'order_refund', 'operating_expense', 'other_income') NOT NULL,
  `amount` DECIMAL(15,2) NOT NULL,
  `order_id` BIGINT UNSIGNED NULL,
  `inventory_receipt_id` BIGINT UNSIGNED NULL,
  `created_by` BIGINT UNSIGNED NULL,
  `description` VARCHAR(255) NULL,
  `transaction_date` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_fin_tx_code` (`transaction_code`),
  UNIQUE KEY `uk_fin_tx_event_key` (`event_key`),
  UNIQUE KEY `uk_fin_category_order` (`category`, `order_id`),
  UNIQUE KEY `uk_fin_category_receipt` (`category`, `inventory_receipt_id`),
  KEY `idx_fin_tx_date_type` (`transaction_date`, `type`),
  CONSTRAINT `fk_fin_tx_order` FOREIGN KEY (`order_id`) REFERENCES `orders` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `fk_fin_tx_receipt` FOREIGN KEY (`inventory_receipt_id`) REFERENCES `inventory_receipts` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `fk_fin_tx_user` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE RESTRICT,
  CONSTRAINT `ck_fin_amount` CHECK (`amount` > 0),
  CONSTRAINT `ck_fin_direction` CHECK (
    (`type` = 'income' AND `category` IN ('order_sale', 'other_income'))
    OR (`type` = 'expense' AND `category` IN ('stock_import', 'order_refund', 'operating_expense'))
  ),
  CONSTRAINT `ck_fin_src` CHECK (
    (`category` IN ('order_sale', 'order_refund') AND `order_id` IS NOT NULL AND `inventory_receipt_id` IS NULL)
    OR (`category` = 'stock_import' AND `inventory_receipt_id` IS NOT NULL AND `order_id` IS NULL)
    OR (`category` IN ('operating_expense', 'other_income') AND `order_id` IS NULL AND `inventory_receipt_id` IS NULL)
  )
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- PHAN HE 6: BAO HANH 3 BEN KH -> NV -> NCC (2 BANG)
-- ============================================================================

CREATE TABLE `warranty_claims` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `claim_code` VARCHAR(40) NOT NULL,
  `sale_receipt_item_id` BIGINT UNSIGNED NOT NULL COMMENT 'Nguon chung minh duy nhat (dong phieu xuat ban goc -> truy ra don, dong ban/bo PC, NCC lo)',
  `variant_id` BIGINT UNSIGNED NOT NULL COMMENT 'Khoa cung SKU giua dong xuat ban, serial goc va serial doi moi',
  `serial_id` BIGINT UNSIGNED NULL COMMENT 'Bat buoc voi hang has_serial = 1; NULL voi phu kien has_serial = 0',
  `customer_id` BIGINT UNSIGNED NULL,
  `customer_name` VARCHAR(150) NOT NULL,
  `customer_phone` VARCHAR(20) NOT NULL,
  `received_by_staff_id` BIGINT UNSIGNED NULL COMMENT 'NV tiep nhan san pham bao hanh',
  `supplier_id` BIGINT UNSIGNED NOT NULL COMMENT 'NCC nhan bao hanh tu Store gui qua',
  `issue_description` TEXT NOT NULL,
  `status` ENUM(
    'submitted',
    'received_by_staff',
    'sent_to_supplier',
    'supplier_received',
    'supplier_processing',
    'supplier_returned',
    'ready_for_pickup',
    'completed',
    'rejected'
  ) NOT NULL DEFAULT 'submitted',
  `staff_note` TEXT NULL,
  `supplier_note` TEXT NULL COMMENT 'NCC dang nhap cap nhat ket qua xu ly',
  `replacement_serial_id` BIGINT UNSIGNED NULL COMMENT 'Neu NCC doi moi sang serial khac (cung SKU, ke thua han bao hanh cu)',
  `open_serial_id` BIGINT UNSIGNED GENERATED ALWAYS AS (
    CASE WHEN `status` NOT IN ('completed', 'rejected') THEN `serial_id` ELSE NULL END
  ) STORED COMMENT 'Chong mo 2 phieu bao hanh dang xu ly cho cung 1 serial',
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_warranty_code` (`claim_code`),
  UNIQUE KEY `uk_warranty_open_serial` (`open_serial_id`),
  UNIQUE KEY `uk_warranty_replacement` (`replacement_serial_id`),
  KEY `idx_warranty_serial` (`serial_id`),
  KEY `idx_warranty_sale_line` (`sale_receipt_item_id`, `status`),
  KEY `idx_warranty_supplier_status` (`supplier_id`, `status`),
  CONSTRAINT `fk_warranty_sale_variant` FOREIGN KEY (`sale_receipt_item_id`, `variant_id`) REFERENCES `inventory_receipt_items` (`id`, `variant_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `fk_warranty_serial_variant` FOREIGN KEY (`serial_id`, `variant_id`) REFERENCES `product_serials` (`id`, `variant_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `fk_warranty_replacement_variant` FOREIGN KEY (`replacement_serial_id`, `variant_id`) REFERENCES `product_serials` (`id`, `variant_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `fk_warranty_customer` FOREIGN KEY (`customer_id`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE RESTRICT,
  CONSTRAINT `fk_warranty_staff` FOREIGN KEY (`received_by_staff_id`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE RESTRICT,
  CONSTRAINT `fk_warranty_supplier` FOREIGN KEY (`supplier_id`) REFERENCES `suppliers` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `ck_warranty_replace` CHECK (
    `replacement_serial_id` IS NULL OR (`serial_id` IS NOT NULL AND `serial_id` <> `replacement_serial_id`)
  )
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `warranty_logs` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `warranty_claim_id` BIGINT UNSIGNED NOT NULL,
  `actor_id` BIGINT UNSIGNED NULL COMMENT 'KH, NV hoac NCC cap nhat trang thai',
  `old_status` VARCHAR(40) NULL,
  `new_status` VARCHAR(40) NOT NULL,
  `note` VARCHAR(255) NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_warranty_logs_claim` (`warranty_claim_id`),
  CONSTRAINT `fk_wlogs_claim` FOREIGN KEY (`warranty_claim_id`) REFERENCES `warranty_claims` (`id`) ON DELETE CASCADE ON UPDATE RESTRICT,
  CONSTRAINT `fk_wlogs_actor` FOREIGN KEY (`actor_id`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- PHAN HE 7: TIN TUC, DANH GIA CO CO DA MUA, HOI DAP & BONG BONG CHAT (5 BANG)
-- ============================================================================

CREATE TABLE `posts` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `author_id` BIGINT UNSIGNED NOT NULL COMMENT 'NV viet bai',
  `title` VARCHAR(255) NOT NULL,
  `slug` VARCHAR(280) NOT NULL,
  `thumbnail_url` VARCHAR(255) NULL,
  `summary` TEXT NULL,
  `content` LONGTEXT NOT NULL,
  `status` ENUM('draft', 'published', 'hidden') NOT NULL DEFAULT 'draft',
  `view_count` INT UNSIGNED NOT NULL DEFAULT 0,
  `published_at` DATETIME NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_posts_slug` (`slug`),
  KEY `idx_posts_status_pub` (`status`, `published_at`),
  CONSTRAINT `fk_posts_author` FOREIGN KEY (`author_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `product_reviews` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `product_id` BIGINT UNSIGNED NOT NULL,
  `user_id` BIGINT UNSIGNED NOT NULL,
  `order_item_id` BIGINT UNSIGNED NOT NULL COMMENT 'Bang chung da mua hang; luon ghi qua INSERT...SELECT xac thuc don completed+paid',
  `rating` TINYINT UNSIGNED NOT NULL,
  `comment` TEXT NULL,
  `status` ENUM('visible', 'hidden') NOT NULL DEFAULT 'visible',
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_reviews_order_item` (`order_item_id`),
  KEY `idx_reviews_product_status` (`product_id`, `status`),
  CONSTRAINT `fk_reviews_product` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE CASCADE ON UPDATE RESTRICT,
  CONSTRAINT `fk_reviews_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE RESTRICT,
  CONSTRAINT `fk_reviews_order_item` FOREIGN KEY (`order_item_id`) REFERENCES `order_items` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `ck_reviews_rating` CHECK (`rating` BETWEEN 1 AND 5)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `product_questions` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `product_id` BIGINT UNSIGNED NOT NULL,
  `user_id` BIGINT UNSIGNED NOT NULL,
  `parent_id` BIGINT UNSIGNED NULL COMMENT 'NULL = cau hoi goc; co ID = cau tra loi cua NV/KH cung san pham',
  `content` TEXT NOT NULL,
  `status` ENUM('visible', 'hidden') NOT NULL DEFAULT 'visible',
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_questions_id_product` (`id`, `product_id`),
  KEY `idx_questions_product` (`product_id`, `parent_id`),
  CONSTRAINT `fk_questions_product` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE CASCADE ON UPDATE RESTRICT,
  CONSTRAINT `fk_questions_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE RESTRICT,
  CONSTRAINT `fk_questions_parent_product` FOREIGN KEY (`parent_id`, `product_id`) REFERENCES `product_questions` (`id`, `product_id`) ON DELETE CASCADE ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `chat_conversations` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `customer_id` BIGINT UNSIGNED NULL COMMENT 'KH da dang nhap',
  `guest_token` VARCHAR(100) NULL COMMENT 'Token luu cookie/localStorage cho khach vang lai; xoa NULL ngay khi gan customer_id',
  `guest_name` VARCHAR(120) NULL,
  `guest_phone` VARCHAR(20) NULL,
  `assigned_staff_id` BIGINT UNSIGNED NULL COMMENT 'NV dang tiep nhan ho tro',
  `status` ENUM('open', 'closed') NOT NULL DEFAULT 'open',
  `last_message_at` TIMESTAMP NULL DEFAULT NULL,
  `open_customer_id` BIGINT UNSIGNED GENERATED ALWAYS AS (
    CASE WHEN `status` = 'open' THEN `customer_id` ELSE NULL END
  ) STORED COMMENT 'Moi tai khoan chi co toi da 1 hoi thoai dang mo',
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_chat_guest_token` (`guest_token`),
  UNIQUE KEY `uk_chat_open_customer` (`open_customer_id`),
  KEY `idx_chat_conv_status_last` (`status`, `last_message_at`),
  KEY `idx_chat_assigned` (`assigned_staff_id`, `status`, `last_message_at`),
  KEY `idx_chat_customer` (`customer_id`, `status`, `last_message_at`),
  CONSTRAINT `fk_chat_conv_customer` FOREIGN KEY (`customer_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `fk_chat_conv_staff` FOREIGN KEY (`assigned_staff_id`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE RESTRICT,
  CONSTRAINT `ck_chat_owner` CHECK ((`customer_id` IS NULL) <> (`guest_token` IS NULL))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `chat_messages` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `conversation_id` BIGINT UNSIGNED NOT NULL,
  `sender_id` BIGINT UNSIGNED NULL COMMENT 'NULL neu la khach vang lai',
  `sender_type` ENUM('customer', 'staff') NOT NULL,
  `message` TEXT NOT NULL,
  `is_read` TINYINT(1) NOT NULL DEFAULT 0,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_chat_msg_poll` (`conversation_id`, `id`),
  CONSTRAINT `fk_chat_msg_conv` FOREIGN KEY (`conversation_id`) REFERENCES `chat_conversations` (`id`) ON DELETE CASCADE ON UPDATE RESTRICT,
  CONSTRAINT `fk_chat_msg_sender` FOREIGN KEY (`sender_id`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE RESTRICT,
  CONSTRAINT `ck_chat_msg_read` CHECK (`is_read` IN (0, 1))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- DU LIEU KHOI TAO MAU (SEED DATA)
-- ============================================================================

INSERT INTO `roles` (`code`, `name`, `priority`, `description`) VALUES
  ('ADMIN', 'Quản trị viên', 100, 'Quyền cao nhất, xoá mềm/chặn các actor độ ưu tiên thấp hơn'),
  ('QLY',   'Quản lý cửa hàng', 80, 'Nhập/xuất kho, thống kê thu chi, sản phẩm, khuyến mãi, flash sale, NCC, block NV/KH'),
  ('NV',    'Nhân viên', 50, 'Viết tin tức, bán POS offline, chat hỗ trợ, tiếp nhận bảo hành, mua hàng ưu đãi NV'),
  ('NCC',   'Nhà cung cấp', 30, 'Đăng nhập xem và xác nhận xử lý phiếu bảo hành từ Store gửi qua'),
  ('KH',    'Khách hàng', 10, 'Mua hàng, build PC, đọc tin tức, hỏi đáp, chat, đánh giá sau mua, bảo hành theo serial');

-- Cac thuoc tinh ky thuat chuan cho Loc + So sanh + Check tuong thich Build PC
INSERT INTO `attributes` (`code`, `name`, `unit`, `data_type`, `is_multi_value`, `is_filterable`, `is_highlight`, `is_compatibility_key`) VALUES
  ('socket',                'Socket CPU / Mainboard',      NULL,    'text',   0, 1, 1, 1),
  ('supported_socket',      'Socket hỗ trợ (Tản nhiệt)',   NULL,    'text',   1, 1, 0, 1),
  ('ram_type',              'Chuẩn RAM',                   NULL,    'text',   0, 1, 1, 1),
  ('ram_slots',             'Số khe RAM (Mainboard)',      'khe',   'number', 0, 0, 0, 1),
  ('ram_modules_per_kit',   'Số thanh RAM mỗi kit',        'thanh', 'number', 0, 0, 0, 1),
  ('ram_capacity_gb',       'Dung lượng RAM (mỗi kit)',    'GB',    'number', 0, 1, 1, 1),
  ('ram_max_gb',            'Dung lượng RAM tối đa',       'GB',    'number', 0, 0, 0, 1),
  ('ram_speed_mt_s',        'Tốc độ RAM (Bus)',            'MT/s',  'number', 0, 1, 0, 1),
  ('form_factor',           'Kích thước Mainboard',        NULL,    'text',   0, 1, 0, 1),
  ('supported_form_factor', 'Chuẩn Main hỗ trợ (Case)',    NULL,    'text',   1, 1, 0, 1),
  ('gpu_length_mm',         'Chiều dài VGA',               'mm',    'number', 0, 0, 0, 1),
  ('gpu_max_length_mm',     'Chiều dài VGA tối đa (Case)', 'mm',    'number', 0, 0, 0, 1),
  ('cooler_height_mm',      'Chiều cao tản khí',           'mm',    'number', 0, 0, 0, 1),
  ('cooler_max_height_mm',  'Chiều cao tản khí tối đa',    'mm',    'number', 0, 0, 0, 1),
  ('m2_slots',              'Số khe M.2 (Mainboard)',      'khe',   'number', 0, 1, 0, 1),
  ('tdp_watt',              'Công suất tiêu thụ (TDP)',    'W',     'number', 0, 0, 0, 1),
  ('psu_wattage',           'Công suất nguồn',             'W',     'number', 0, 1, 1, 1),
  ('vram_gb',               'Dung lượng VRAM',             'GB',    'number', 0, 1, 1, 0),
  ('storage_interface',     'Chuẩn kết nối ổ cứng',        NULL,    'text',   1, 1, 0, 0),
  ('storage_capacity_gb',   'Dung lượng lưu trữ',          'GB',    'number', 0, 1, 1, 0),
  ('screen_size_inch',      'Kích thước màn hình',         'inch',  'number', 0, 1, 1, 0),
  ('resolution',            'Độ phân giải',                NULL,    'text',   0, 1, 1, 0),
  ('refresh_rate_hz',       'Tần số quét',                 'Hz',    'number', 0, 1, 1, 0),
  ('panel_type',            'Tấm nền',                     NULL,    'text',   0, 1, 0, 0),
  ('connection_type',       'Kiểu kết nối (Gear)',         NULL,    'text',   1, 1, 1, 0),
  ('m2_interface',          'Giao tiếp khe M.2',           NULL,    'text',   1, 0, 0, 1),
  ('m2_lengths',            'Chiều dài M.2 hỗ trợ',        'mm',    'text',   1, 0, 0, 1),
  ('m2_lane_sharing',       'Chia sẻ lane PCIe / SATA',    NULL,    'text',   0, 0, 0, 1),
  ('storage_length_mm',     'Chuẩn chiều dài ổ M.2',       NULL,    'text',   0, 0, 0, 1);

-- Chuong trinh uu dai tu dong giam 10% cho Nhan vien (role = NV)
INSERT INTO `promotions` (`code`, `name`, `discount_type`, `discount_value`, `max_discount_amount`, `min_order_amount`, `applicable_role_id`, `is_auto_apply`, `start_at`, `end_at`, `is_active`)
SELECT
  NULL,
  'Ưu đãi mua hàng nội bộ cho Nhân viên (Giảm 10%)',
  'percent',
  10.00,
  2000000.00,
  0.00,
  `id`,
  1,
  '2026-01-01 00:00:00',
  '2030-12-31 23:59:59',
  1
FROM `roles` WHERE `code` = 'NV';
