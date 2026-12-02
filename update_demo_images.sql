-- ============================================================================
-- CAP NHAT DUONG DAN ANH LOCAL CHO DATABASE DA IMPORT `seed_demo.sql`
-- An toan khi chay lai nhieu lan (idempotent) tren database `nhanphanpc`
-- ============================================================================

USE `nhanphanpc`;

SET NAMES utf8mb4;
SET time_zone = '+07:00';

-- 1. Cap nhat image_url cho toan bo 26 bien the (SKU)
UPDATE `product_variants` SET `image_url` = 'assets/images/products/cpu-intel-core-i5-14400f.png'             WHERE `sku` IN ('CPU-I5-14400F-TRAY', 'CPU-I5-14400F-BOX');
UPDATE `product_variants` SET `image_url` = 'assets/images/products/cpu-amd-ryzen-7-7800x3d.png'              WHERE `sku` = 'CPU-R7-7800X3D-BOX';
UPDATE `product_variants` SET `image_url` = 'assets/images/products/mainboard-asus-prime-b760m-a-d4.png'      WHERE `sku` = 'MAIN-B760M-D4';
UPDATE `product_variants` SET `image_url` = 'assets/images/products/mainboard-msi-pro-b650-s-wifi.webp'       WHERE `sku` = 'MAIN-B650-ATX';
UPDATE `product_variants` SET `image_url` = 'assets/images/products/ram-kingston-fury-16gb-ddr4.jpg'          WHERE `sku` = 'RAM-KF-16G-D4';
UPDATE `product_variants` SET `image_url` = 'assets/images/products/ram-corsair-vengeance-32gb-ddr5.png'      WHERE `sku` = 'RAM-CV-32G-D5';
UPDATE `product_variants` SET `image_url` = 'assets/images/products/vga-msi-rtx-5060-ti-8gb-shadow.png'       WHERE `sku` = 'VGA-5060TI-8G';
UPDATE `product_variants` SET `image_url` = 'assets/images/products/vga-asus-rog-rtx-5080-16gb.png'           WHERE `sku` = 'VGA-5080-16G';
UPDATE `product_variants` SET `image_url` = 'assets/images/products/ssd-samsung-990-pro-nvme.png'             WHERE `sku` IN ('SSD-990PRO-500G', 'SSD-990PRO-1TB');
UPDATE `product_variants` SET `image_url` = 'assets/images/products/psu-corsair-cx650-650w.png'               WHERE `sku` = 'PSU-CX650';
UPDATE `product_variants` SET `image_url` = 'assets/images/products/psu-msi-mag-a850gl-850w.png'              WHERE `sku` = 'PSU-A850GL';
UPDATE `product_variants` SET `image_url` = 'assets/images/products/case-deepcool-ch370-matx-black.webp'      WHERE `sku` = 'CASE-CH370-BLK';
UPDATE `product_variants` SET `image_url` = 'assets/images/products/case-deepcool-ch370-matx-white.webp'      WHERE `sku` = 'CASE-CH370-WHT';
UPDATE `product_variants` SET `image_url` = 'assets/images/products/case-msi-mpg-velox-100p.png'              WHERE `sku` = 'CASE-VELOX-BLK';
UPDATE `product_variants` SET `image_url` = 'assets/images/products/cooler-deepcool-ak400-digital.png'        WHERE `sku` = 'COOLER-AK400-BLK';
UPDATE `product_variants` SET `image_url` = 'assets/images/products/cooler-deepcool-assassin-iv.webp'         WHERE `sku` = 'COOLER-ASSASSIN4';
UPDATE `product_variants` SET `image_url` = 'assets/images/products/man-hinh-gigabyte-gs25f2-200hz.jpg'       WHERE `sku` = 'MON-GS25F2';
UPDATE `product_variants` SET `image_url` = 'assets/images/products/ban-phim-co-dareu-ek104-black.png'        WHERE `sku` = 'KB-EK104-RED';
UPDATE `product_variants` SET `image_url` = 'assets/images/products/ban-phim-co-dareu-ek104-white.png'        WHERE `sku` = 'KB-EK104-BRN';
UPDATE `product_variants` SET `image_url` = 'assets/images/products/chuot-logitech-g304-lightspeed-black.png' WHERE `sku` = 'MS-G304-BLK';
UPDATE `product_variants` SET `image_url` = 'assets/images/products/chuot-logitech-g304-lightspeed-white.jpg' WHERE `sku` = 'MS-G304-WHT';
UPDATE `product_variants` SET `image_url` = 'assets/images/products/lot-chuot-gaming-xxl-900x400.png'         WHERE `sku` = 'ACC-PAD-XXL-BLK';
UPDATE `product_variants` SET `image_url` = 'assets/images/products/pc-gaming-i5-14400f-rtx-5060ti.png'       WHERE `sku` IN ('PC-NCPC-14400F-16G', 'PC-NCPC-14400F-32G');

-- 2. Dong bo thu vien anh `product_images` (xoa cac dong demo cu de tranh trung lap)
DELETE FROM `product_images` WHERE `image_url` LIKE 'assets/images/%';

INSERT INTO `product_images` (`product_id`, `variant_id`, `image_url`, `is_thumbnail`, `sort_order`)
SELECT p.id, NULL, 'assets/images/products/cpu-intel-core-i5-14400f.png', 1, 1 FROM `products` p WHERE p.slug = 'cpu-intel-core-i5-14400f'
UNION ALL SELECT p.id, NULL, 'assets/images/products/cpu-amd-ryzen-7-7800x3d.png', 1, 1 FROM `products` p WHERE p.slug = 'cpu-amd-ryzen-7-7800x3d'
UNION ALL SELECT p.id, NULL, 'assets/images/products/mainboard-asus-prime-b760m-a-d4.png', 1, 1 FROM `products` p WHERE p.slug = 'mainboard-asus-prime-b760m-a-d4'
UNION ALL SELECT p.id, NULL, 'assets/images/products/mainboard-msi-pro-b650-s-wifi.webp', 1, 1 FROM `products` p WHERE p.slug = 'mainboard-msi-pro-b650-s-wifi'
UNION ALL SELECT p.id, NULL, 'assets/images/products/ram-kingston-fury-16gb-ddr4.jpg', 1, 1 FROM `products` p WHERE p.slug = 'ram-kingston-fury-16gb-ddr4'
UNION ALL SELECT p.id, NULL, 'assets/images/products/ram-corsair-vengeance-32gb-ddr5.png', 1, 1 FROM `products` p WHERE p.slug = 'ram-corsair-vengeance-32gb-ddr5'
UNION ALL SELECT p.id, NULL, 'assets/images/extra/ram-corsair-ddr5-white.png', 0, 2 FROM `products` p WHERE p.slug = 'ram-corsair-vengeance-32gb-ddr5'
UNION ALL SELECT p.id, NULL, 'assets/images/products/vga-msi-rtx-5060-ti-8gb-shadow.png', 1, 1 FROM `products` p WHERE p.slug = 'vga-msi-rtx-5060-ti-8gb-shadow'
UNION ALL SELECT p.id, NULL, 'assets/images/products/vga-asus-rog-rtx-5080-16gb.png', 1, 1 FROM `products` p WHERE p.slug = 'vga-asus-rog-rtx-5080-16gb'
UNION ALL SELECT p.id, NULL, 'assets/images/extra/vga-asus-prime-rtx5080.png', 0, 2 FROM `products` p WHERE p.slug = 'vga-asus-rog-rtx-5080-16gb'
UNION ALL SELECT p.id, NULL, 'assets/images/products/ssd-samsung-990-pro-nvme.png', 1, 1 FROM `products` p WHERE p.slug = 'ssd-samsung-990-pro-nvme'
UNION ALL SELECT p.id, NULL, 'assets/images/products/psu-corsair-cx650-650w.png', 1, 1 FROM `products` p WHERE p.slug = 'psu-corsair-cx650-650w'
UNION ALL SELECT p.id, NULL, 'assets/images/products/psu-msi-mag-a850gl-850w.png', 1, 1 FROM `products` p WHERE p.slug = 'psu-msi-mag-a850gl-850w'
UNION ALL SELECT pv.product_id, pv.id, 'assets/images/products/case-deepcool-ch370-matx-black.webp', 1, 1 FROM `product_variants` pv WHERE pv.sku = 'CASE-CH370-BLK'
UNION ALL SELECT pv.product_id, pv.id, 'assets/images/products/case-deepcool-ch370-matx-white.webp', 0, 2 FROM `product_variants` pv WHERE pv.sku = 'CASE-CH370-WHT'
UNION ALL SELECT p.id, NULL, 'assets/images/products/case-msi-mpg-velox-100p.png', 1, 1 FROM `products` p WHERE p.slug = 'case-msi-mpg-velox-100p'
UNION ALL SELECT p.id, NULL, 'assets/images/products/cooler-deepcool-ak400-digital.png', 1, 1 FROM `products` p WHERE p.slug = 'cooler-deepcool-ak400-digital'
UNION ALL SELECT p.id, NULL, 'assets/images/products/cooler-deepcool-assassin-iv.webp', 1, 1 FROM `products` p WHERE p.slug = 'cooler-deepcool-assassin-iv'
UNION ALL SELECT p.id, NULL, 'assets/images/products/man-hinh-gigabyte-gs25f2-200hz.jpg', 1, 1 FROM `products` p WHERE p.slug = 'man-hinh-gigabyte-gs25f2-200hz'
UNION ALL SELECT pv.product_id, pv.id, 'assets/images/products/ban-phim-co-dareu-ek104-black.png', 1, 1 FROM `product_variants` pv WHERE pv.sku = 'KB-EK104-RED'
UNION ALL SELECT pv.product_id, pv.id, 'assets/images/products/ban-phim-co-dareu-ek104-white.png', 0, 2 FROM `product_variants` pv WHERE pv.sku = 'KB-EK104-BRN'
UNION ALL SELECT pv.product_id, pv.id, 'assets/images/products/chuot-logitech-g304-lightspeed-black.png', 1, 1 FROM `product_variants` pv WHERE pv.sku = 'MS-G304-BLK'
UNION ALL SELECT pv.product_id, pv.id, 'assets/images/products/chuot-logitech-g304-lightspeed-white.jpg', 0, 2 FROM `product_variants` pv WHERE pv.sku = 'MS-G304-WHT'
UNION ALL SELECT p.id, NULL, 'assets/images/products/lot-chuot-gaming-xxl-900x400.png', 1, 1 FROM `products` p WHERE p.slug = 'lot-chuot-gaming-xxl-900x400'
UNION ALL SELECT p.id, NULL, 'assets/images/extra/mousepad-akko-xxl.png', 0, 2 FROM `products` p WHERE p.slug = 'lot-chuot-gaming-xxl-900x400'
UNION ALL SELECT p.id, NULL, 'assets/images/products/pc-gaming-i5-14400f-rtx-5060ti.png', 1, 1 FROM `products` p WHERE p.slug = 'pc-gaming-i5-14400f-rtx-5060ti'
UNION ALL SELECT p.id, NULL, 'assets/images/extra/pc-gaming-msi-dragon.png', 0, 2 FROM `products` p WHERE p.slug = 'pc-gaming-i5-14400f-rtx-5060ti'
UNION ALL SELECT p.id, NULL, 'assets/images/extra/pc-gaming-asus-btf.png', 0, 3 FROM `products` p WHERE p.slug = 'pc-gaming-i5-14400f-rtx-5060ti';

-- 3. Cap nhat anh thumbnail cho 2 bai viet Tin tuc cong nghe
UPDATE `posts` SET `thumbnail_url` = 'assets/images/products/psu-msi-mag-a850gl-850w.png'         WHERE `slug` = 'huong-dan-chon-nguon-psu-rtx-5000';
UPDATE `posts` SET `thumbnail_url` = 'assets/images/products/ram-corsair-vengeance-32gb-ddr5.png' WHERE `slug` = 'so-sanh-ram-ddr4-vs-ddr5-2026';
