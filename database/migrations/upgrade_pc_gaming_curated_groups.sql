-- Curated PC Gaming case-based grouping & archival (97 active SKUs across 36 groups + 3 dup-BOM preserved/hidden + 324 archived seed TTG)
-- Requires MySQL 8.0.16+ or MariaDB 10.4+ (uses enforced CHECK constraints for prechecks, zero FOREIGN_KEY_CHECKS=0).
SET NAMES utf8mb4;

DROP TEMPORARY TABLE IF EXISTS tmp_pcg_attr_check;
DROP TEMPORARY TABLE IF EXISTS tmp_pcg_attrs;
DROP TEMPORARY TABLE IF EXISTS tmp_pcg_q_parents;
DROP TEMPORARY TABLE IF EXISTS tmp_pcg_gallery_move;
DROP TEMPORARY TABLE IF EXISTS tmp_pcg_img_move;
DROP TEMPORARY TABLE IF EXISTS tmp_pcg_dup_ref_guard;
DROP TEMPORARY TABLE IF EXISTS tmp_pcg_excess_archive;
DROP TEMPORARY TABLE IF EXISTS tmp_pcg_seed_ttg_archive;
DROP TEMPORARY TABLE IF EXISTS tmp_pcg_old_to_target;
DROP TEMPORARY TABLE IF EXISTS tmp_pcg_target_pids;
DROP TEMPORARY TABLE IF EXISTS tmp_pcg_targets;
DROP TEMPORARY TABLE IF EXISTS tmp_pcg_group_min_pid;
DROP TEMPORARY TABLE IF EXISTS tmp_pcg_precheck;
DROP TEMPORARY TABLE IF EXISTS tmp_pcg_curated;
DROP TEMPORARY TABLE IF EXISTS tmp_pcg_groups;

CREATE TEMPORARY TABLE tmp_pcg_groups (
  group_key VARCHAR(80) PRIMARY KEY,
  brand_slug VARCHAR(60) NOT NULL,
  canonical_slug VARCHAR(280) NOT NULL UNIQUE,
  canonical_name VARCHAR(255) NOT NULL,
  short_description VARCHAR(255) NOT NULL,
  is_featured TINYINT(1) NOT NULL DEFAULT 0,
  target_product_id BIGINT UNSIGNED NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TEMPORARY TABLE tmp_pcg_curated (
  sku VARCHAR(80) PRIMARY KEY,
  group_key VARCHAR(80) NOT NULL,
  expected_brand_slug VARCHAR(60) NOT NULL,
  variant_name VARCHAR(150) NOT NULL,
  is_default TINYINT(1) NOT NULL DEFAULT 0,
  want_hide_if_unreferenced TINYINT(1) NOT NULL DEFAULT 0,
  variant_id BIGINT UNSIGNED NULL,
  old_product_id BIGINT UNSIGNED NULL,
  target_product_id BIGINT UNSIGNED NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TEMPORARY TABLE tmp_pcg_seed_ttg_archive (
  sku VARCHAR(80) PRIMARY KEY
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TEMPORARY TABLE tmp_pcg_precheck (
  check_code VARCHAR(80) PRIMARY KEY,
  fail_flag TINYINT(1) NOT NULL,
  CONSTRAINT chk_pcg_precheck_ok CHECK (fail_flag = 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO tmp_pcg_groups (group_key, brand_slug, canonical_slug, canonical_name, short_description, is_featured) VALUES
  ('nhfnpc-deepcool-ch370-matx', 'pc-store-custom', 'pc-gaming-i5-14400f-rtx-5060ti', 'PC Gaming nhfnpC DeepCool CH370 mATX', 'PC Gaming lắp sẵn sử dụng vỏ case DeepCool CH370 mATX, linh kiện chính hãng, kiểm tra tương thích & bảo hành theo từng linh kiện.', 1),
  ('nhfnpc-msi-mag-forge-130a-airflow', 'pc-store-custom', 'pc-gaming-nhfnpc-msi-mag-forge-130a-airflow', 'PC Gaming nhfnpC MSI MAG FORGE 130A AIRFLOW', 'PC Gaming lắp sẵn sử dụng vỏ case MSI MAG FORGE 130A AIRFLOW, sẵn hàng giao ngay & bảo hành theo từng linh kiện.', 1),
  ('nhfnpc-msi-mag-forge-120a-airflow', 'pc-store-custom', 'pc-gaming-nhfnpc-msi-mag-forge-120a-airflow', 'PC Gaming nhfnpC MSI MAG FORGE 120A AIRFLOW', 'PC Gaming hiệu năng cao sử dụng vỏ case MSI MAG FORGE 120A AIRFLOW (ATX · 6 Fan RGB), sẵn hàng & bảo hành theo từng linh kiện.', 1),
  ('ttg-xigmatek-aqua-ml-black', 'ttgshop', 'pc-gaming-ttg-xigmatek-aqua-ml-black', 'PC Gaming TTGShop Xigmatek Aqua ML Black', 'Cấu hình PC Gaming trưng bày tham khảo tại showroom TTGShop (Vỏ Case Xigmatek Aqua ML Black), bảo hành 36 tháng theo cấu hình mẫu.', 0),
  ('ttg-xigmatek-aqua-ml-white', 'ttgshop', 'pc-gaming-ttg-xigmatek-aqua-ml-white', 'PC Gaming TTGShop Xigmatek Aqua ML White', 'Cấu hình PC Gaming trưng bày tham khảo tại showroom TTGShop (Vỏ Case Xigmatek Aqua ML White), bảo hành 36 tháng theo cấu hình mẫu.', 0),
  ('ttg-xigmatek-aqua-ms-black', 'ttgshop', 'pc-gaming-ttg-xigmatek-aqua-ms-black', 'PC Gaming TTGShop Xigmatek Aqua MS Black', 'Cấu hình PC Gaming trưng bày tham khảo tại showroom TTGShop (Vỏ Case Xigmatek Aqua MS Black), bảo hành 36 tháng theo cấu hình mẫu.', 0),
  ('ttg-xigmatek-aqua-ms-white', 'ttgshop', 'pc-gaming-ttg-xigmatek-aqua-ms-white', 'PC Gaming TTGShop Xigmatek Aqua MS White', 'Cấu hình PC Gaming trưng bày tham khảo tại showroom TTGShop (Vỏ Case Xigmatek Aqua MS White), bảo hành 36 tháng theo cấu hình mẫu.', 0),
  ('ttg-xigmatek-wind-m-black', 'ttgshop', 'pc-gaming-ttg-xigmatek-wind-m-black', 'PC Gaming TTGShop Xigmatek Wind M Black', 'Cấu hình PC Gaming trưng bày tham khảo tại showroom TTGShop (Vỏ Case Xigmatek Wind M Black), bảo hành 36 tháng theo cấu hình mẫu.', 0),
  ('ttg-xigmatek-wind-m-white', 'ttgshop', 'pc-gaming-ttg-xigmatek-wind-m-white', 'PC Gaming TTGShop Xigmatek Wind M White', 'Cấu hình PC Gaming trưng bày tham khảo tại showroom TTGShop (Vỏ Case Xigmatek Wind M White), bảo hành 36 tháng theo cấu hình mẫu.', 0),
  ('ttg-xigmatek-wind-black', 'ttgshop', 'pc-gaming-ttg-xigmatek-wind-black', 'PC Gaming TTGShop Xigmatek Wind Black', 'Cấu hình PC Gaming trưng bày tham khảo tại showroom TTGShop (Vỏ Case Xigmatek Wind Black), bảo hành 36 tháng theo cấu hình mẫu.', 0),
  ('ttg-xigmatek-wind-white', 'ttgshop', 'pc-gaming-ttg-xigmatek-wind-white', 'PC Gaming TTGShop Xigmatek Wind White', 'Cấu hình PC Gaming trưng bày tham khảo tại showroom TTGShop (Vỏ Case Xigmatek Wind White), bảo hành 36 tháng theo cấu hình mẫu.', 0),
  ('ttg-xigmatek-cubi-ii-black', 'ttgshop', 'pc-gaming-ttg-xigmatek-cubi-ii-black', 'PC Gaming TTGShop Xigmatek Cubi II Black', 'Cấu hình PC Gaming trưng bày tham khảo tại showroom TTGShop (Vỏ Case Xigmatek Cubi II Black), bảo hành 36 tháng theo cấu hình mẫu.', 0),
  ('ttg-xigmatek-pano-ii-black', 'ttgshop', 'pc-gaming-ttg-xigmatek-pano-ii-black', 'PC Gaming TTGShop Xigmatek Pano II Black', 'Cấu hình PC Gaming trưng bày tham khảo tại showroom TTGShop (Vỏ Case Xigmatek Pano II Black), bảo hành 36 tháng theo cấu hình mẫu.', 0),
  ('ttg-xigmatek-pano-ii-arctic-white', 'ttgshop', 'pc-gaming-ttg-xigmatek-pano-ii-arctic-white', 'PC Gaming TTGShop Xigmatek Pano II Arctic White', 'Cấu hình PC Gaming trưng bày tham khảo tại showroom TTGShop (Vỏ Case Xigmatek Pano II Arctic White), bảo hành 36 tháng theo cấu hình mẫu.', 0),
  ('ttg-xigmatek-alphard-m-white', 'ttgshop', 'pc-gaming-ttg-xigmatek-alphard-m-white', 'PC Gaming TTGShop Xigmatek Alphard M White', 'Cấu hình PC Gaming trưng bày tham khảo tại showroom TTGShop (Vỏ Case Xigmatek Alphard M White), bảo hành 36 tháng theo cấu hình mẫu.', 0),
  ('ttg-xigmatek-dynamic-ml-arctic-white', 'ttgshop', 'pc-gaming-ttg-xigmatek-dynamic-ml-arctic-white', 'PC Gaming TTGShop Xigmatek Dynamic ML Arctic White', 'Cấu hình PC Gaming trưng bày tham khảo tại showroom TTGShop (Vỏ Case Xigmatek Dynamic ML Arctic White), bảo hành 36 tháng theo cấu hình mẫu.', 0),
  ('ttg-xigmatek-heaven-black', 'ttgshop', 'pc-gaming-ttg-xigmatek-heaven-black', 'PC Gaming TTGShop Xigmatek Heaven Black', 'Cấu hình PC Gaming trưng bày tham khảo tại showroom TTGShop (Vỏ Case Xigmatek Heaven Black), bảo hành 36 tháng theo cấu hình mẫu.', 0),
  ('ttg-aigo-c218m-black', 'ttgshop', 'pc-gaming-ttg-aigo-c218m-black', 'PC Gaming TTGShop AIGO C218M Black', 'Cấu hình PC Gaming trưng bày tham khảo tại showroom TTGShop (Vỏ Case AIGO C218M Black), bảo hành 36 tháng theo cấu hình mẫu.', 0),
  ('ttg-aigo-c218m-white', 'ttgshop', 'pc-gaming-ttg-aigo-c218m-white', 'PC Gaming TTGShop AIGO C218M White', 'Cấu hình PC Gaming trưng bày tham khảo tại showroom TTGShop (Vỏ Case AIGO C218M White), bảo hành 36 tháng theo cấu hình mẫu.', 0),
  ('ttg-antec-c3-black', 'ttgshop', 'pc-gaming-ttg-antec-c3-black', 'PC Gaming TTGShop ANTEC C3 Black', 'Cấu hình PC Gaming trưng bày tham khảo tại showroom TTGShop (Vỏ Case ANTEC C3 Black), bảo hành 36 tháng theo cấu hình mẫu.', 0),
  ('ttg-antec-c3-basic-black', 'ttgshop', 'pc-gaming-ttg-antec-c3-basic-black', 'PC Gaming TTGShop ANTEC C3 Basic Black', 'Cấu hình PC Gaming trưng bày tham khảo tại showroom TTGShop (Vỏ Case ANTEC C3 Basic Black), bảo hành 36 tháng theo cấu hình mẫu.', 0),
  ('ttg-asus-a21-black', 'ttgshop', 'pc-gaming-ttg-asus-a21-black', 'PC Gaming TTGShop ASUS A21 Black', 'Cấu hình PC Gaming trưng bày tham khảo tại showroom TTGShop (Vỏ Case ASUS A21 Black), bảo hành 36 tháng theo cấu hình mẫu.', 0),
  ('ttg-asus-tuf-gaming-gt302-argb-black', 'ttgshop', 'pc-gaming-ttg-asus-tuf-gaming-gt302-argb-black', 'PC Gaming TTGShop ASUS TUF GT302 ARGB Black', 'Cấu hình PC Gaming trưng bày tham khảo tại showroom TTGShop (Vỏ Case ASUS TUF GAMING GT302 ARGB Black), bảo hành 36 tháng theo cấu hình mẫu.', 0),
  ('ttg-asus-rog-hyperion-gr701-black', 'ttgshop', 'pc-gaming-ttg-asus-rog-hyperion-gr701-black', 'PC Gaming TTGShop ASUS ROG Hyperion GR701 Black', 'Cấu hình PC Gaming trưng bày tham khảo tại showroom TTGShop (Vỏ Case ASUS ROG Hyperion GR701 Black), bảo hành 36 tháng theo cấu hình mẫu.', 0),
  ('ttg-jungle-leopard-as-01-black', 'ttgshop', 'pc-gaming-ttg-jungle-leopard-as-01-black', 'PC Gaming TTGShop Jungle Leopard AS-01 Black', 'Cấu hình PC Gaming trưng bày tham khảo tại showroom TTGShop (Vỏ Case Jungle Leopard AS-01 Black), bảo hành 36 tháng theo cấu hình mẫu.', 0),
  ('ttg-jonsbo-d300-black', 'ttgshop', 'pc-gaming-ttg-jonsbo-d300-black', 'PC Gaming TTGShop JONSBO D300 Black', 'Cấu hình PC Gaming trưng bày tham khảo tại showroom TTGShop (Vỏ Case JONSBO D300 Black), bảo hành 36 tháng theo cấu hình mẫu.', 0),
  ('ttg-jonsbo-d300-white', 'ttgshop', 'pc-gaming-ttg-jonsbo-d300-white', 'PC Gaming TTGShop JONSBO D300 White', 'Cấu hình PC Gaming trưng bày tham khảo tại showroom TTGShop (Vỏ Case JONSBO D300 White), bảo hành 36 tháng theo cấu hình mẫu.', 0),
  ('ttg-jonsbo-d34-black', 'ttgshop', 'pc-gaming-ttg-jonsbo-d34-black', 'PC Gaming TTGShop JONSBO D34 Black', 'Cấu hình PC Gaming trưng bày tham khảo tại showroom TTGShop (Vỏ Case JONSBO D34 Black), bảo hành 36 tháng theo cấu hình mẫu.', 0),
  ('ttg-jonsbo-d34-white', 'ttgshop', 'pc-gaming-ttg-jonsbo-d34-white', 'PC Gaming TTGShop JONSBO D34 White', 'Cấu hình PC Gaming trưng bày tham khảo tại showroom TTGShop (Vỏ Case JONSBO D34 White), bảo hành 36 tháng theo cấu hình mẫu.', 0),
  ('ttg-jonsbo-bo400-grey', 'ttgshop', 'pc-gaming-ttg-jonsbo-bo400-grey', 'PC Gaming TTGShop JONSBO BO400 Grey', 'Cấu hình PC Gaming trưng bày tham khảo tại showroom TTGShop (Vỏ Case JONSBO BO400 Grey), bảo hành 36 tháng theo cấu hình mẫu.', 0),
  ('ttg-jonsbo-d33-wood-black', 'ttgshop', 'pc-gaming-ttg-jonsbo-d33-wood-black', 'PC Gaming TTGShop JONSBO D33 Wood Black', 'Cấu hình PC Gaming trưng bày tham khảo tại showroom TTGShop (Vỏ Case JONSBO D33 Wood Black), bảo hành 36 tháng theo cấu hình mẫu.', 0),
  ('ttg-lian-li-o11-vision-compact-black', 'ttgshop', 'pc-gaming-ttg-lian-li-o11-vision-compact-black', 'PC Gaming TTGShop Lian Li O11 Vision Compact Black', 'Cấu hình PC Gaming trưng bày tham khảo tại showroom TTGShop (Vỏ Case Lian Li O11 Vision Compact Black), bảo hành 36 tháng theo cấu hình mẫu.', 0),
  ('ttg-lian-li-o11-vision-compact-white', 'ttgshop', 'pc-gaming-ttg-lian-li-o11-vision-compact-white', 'PC Gaming TTGShop Lian Li O11 Vision Compact White', 'Cấu hình PC Gaming trưng bày tham khảo tại showroom TTGShop (Vỏ Case Lian Li O11 Vision Compact White), bảo hành 36 tháng theo cấu hình mẫu.', 0),
  ('ttg-lian-li-o11d-mini-v2-flow-black', 'ttgshop', 'pc-gaming-ttg-lian-li-o11d-mini-v2-flow-black', 'PC Gaming TTGShop Lian Li O11D Mini V2 Flow Black', 'Cấu hình PC Gaming trưng bày tham khảo tại showroom TTGShop (Vỏ Case Lian Li O11D Mini V2 Flow Black), bảo hành 36 tháng theo cấu hình mẫu.', 0),
  ('ttg-thermalright-tl-m10-vision-white', 'ttgshop', 'pc-gaming-ttg-thermalright-tl-m10-vision-white', 'PC Gaming TTGShop Thermalright TL-M10 Vision White', 'Cấu hình PC Gaming trưng bày tham khảo tại showroom TTGShop (Vỏ Case Thermalright TL-M10 Vision White), bảo hành 36 tháng theo cấu hình mẫu.', 0),
  ('ttg-fractal-design-north-chalk-white', 'ttgshop', 'pc-gaming-ttg-fractal-design-north-chalk-white', 'PC Gaming TTGShop Fractal Design North Chalk White', 'Cấu hình PC Gaming trưng bày tham khảo tại showroom TTGShop (Vỏ Case Fractal Design North Chalk White), bảo hành 36 tháng theo cấu hình mẫu.', 0);

INSERT INTO tmp_pcg_curated (sku, group_key, expected_brand_slug, variant_name, is_default, want_hide_if_unreferenced) VALUES
  ('PC-NCPC-14400F-16G', 'nhfnpc-deepcool-ch370-matx', 'pc-store-custom', 'Core i5-14400F · RTX 5060 Ti 8GB · 16GB DDR4 · SSD 500GB', 1, 0),
  ('PC-NCPC-14400F-32G', 'nhfnpc-deepcool-ch370-matx', 'pc-store-custom', 'Core i5-14400F · RTX 5060 Ti 8GB · 32GB DDR4 · SSD 1TB', 0, 0),
  ('PCG-028', 'nhfnpc-msi-mag-forge-130a-airflow', 'pc-store-custom', 'Ryzen 5 7500F · RX 6500 XT 4GB · 16GB DDR5 · SSD 500GB', 1, 0),
  ('PCG-027', 'nhfnpc-msi-mag-forge-130a-airflow', 'pc-store-custom', 'Ryzen 5 8500G · RX 6500 XT 4GB · 16GB DDR5 · SSD 500GB', 0, 0),
  ('PCG-007', 'nhfnpc-msi-mag-forge-130a-airflow', 'pc-store-custom', 'Ryzen 5 8600G · RX 6600 8GB · 16GB DDR5 · SSD 500GB', 0, 0),
  ('PCG-002', 'nhfnpc-msi-mag-forge-130a-airflow', 'pc-store-custom', 'Core i5-14400F · RX 6500 XT 4GB · 16GB DDR4 · SSD 500GB', 0, 0),
  ('PCG-008', 'nhfnpc-msi-mag-forge-130a-airflow', 'pc-store-custom', 'Core i5-12400F · RX 6500 XT 4GB · 16GB DDR4 · SSD 500GB', 0, 0),
  ('PCG-015', 'nhfnpc-msi-mag-forge-130a-airflow', 'pc-store-custom', 'Ryzen 5 7500F · RTX 3050 6GB · 16GB DDR5 · SSD 500GB', 0, 0),
  ('PCG-001', 'nhfnpc-msi-mag-forge-130a-airflow', 'pc-store-custom', 'Core i5-14400F · RTX 3050 6GB · 16GB DDR4 · SSD 500GB', 0, 0),
  ('PCG-019', 'nhfnpc-msi-mag-forge-130a-airflow', 'pc-store-custom', 'Core i5-12400F · RTX 3050 6GB · 16GB DDR4 · SSD 500GB', 0, 0),
  ('PCG-006', 'nhfnpc-msi-mag-forge-130a-airflow', 'pc-store-custom', 'Core i5-14400F · RTX 3060 12GB · 16GB DDR4 · SSD 500GB', 0, 0),
  ('PCG-005', 'nhfnpc-msi-mag-forge-130a-airflow', 'pc-store-custom', 'Core i5-14400F · RTX 5060 8GB · 16GB DDR4 · SSD 500GB', 0, 0),
  ('PCG-016', 'nhfnpc-msi-mag-forge-130a-airflow', 'pc-store-custom', 'Ryzen 5 7500F · RTX 5060 8GB · 16GB DDR5 · SSD 500GB', 0, 0),
  ('PCG-025', 'nhfnpc-msi-mag-forge-130a-airflow', 'pc-store-custom', 'Core i7-14700F · RTX 3050 6GB · 16GB DDR4 · SSD 500GB', 0, 0),
  ('PCG-010', 'nhfnpc-msi-mag-forge-130a-airflow', 'pc-store-custom', 'Core i5-14400F · RTX 5060 Ti 8GB · 16GB DDR4 · SSD 500GB', 0, 0),
  ('PCG-009', 'nhfnpc-msi-mag-forge-130a-airflow', 'pc-store-custom', 'Core i7-14700F · RTX 5060 8GB · 16GB DDR4 · SSD 500GB', 0, 0),
  ('PCG-014', 'nhfnpc-msi-mag-forge-130a-airflow', 'pc-store-custom', 'Ryzen 5 7500F · RX 6500 XT 4GB · 16GB DDR5 · SSD 500GB (PCG-014)', 0, 1),
  ('PCG-011', 'nhfnpc-msi-mag-forge-130a-airflow', 'pc-store-custom', 'Core i5-14400F · RTX 5060 8GB · 16GB DDR4 · SSD 500GB (B760M Aorus · PCG-011)', 0, 1),
  ('PCG-017', 'nhfnpc-msi-mag-forge-120a-airflow', 'pc-store-custom', 'Core Ultra 7 270K Plus · RTX 5060 8GB · 32GB DDR5 · SSD 1TB', 1, 0),
  ('PCG-012', 'nhfnpc-msi-mag-forge-120a-airflow', 'pc-store-custom', 'Ryzen 7 7800X3D · RTX 5060 8GB · 32GB DDR5 · SSD 1TB', 0, 0),
  ('PCG-022', 'nhfnpc-msi-mag-forge-120a-airflow', 'pc-store-custom', 'Core i7-14700F · RTX 5060 Ti 8GB · 32GB DDR5 · SSD 1TB', 0, 0),
  ('PCG-020', 'nhfnpc-msi-mag-forge-120a-airflow', 'pc-store-custom', 'Ryzen 7 7800X3D · RTX 5060 Ti 8GB · 32GB DDR5 · SSD 1TB', 0, 0),
  ('PCG-018', 'nhfnpc-msi-mag-forge-120a-airflow', 'pc-store-custom', 'Core i7-14700F · RTX 5070 Ti 16GB · 32GB DDR5 · SSD 1TB (B760 Gaming X)', 0, 0),
  ('PCG-013', 'nhfnpc-msi-mag-forge-120a-airflow', 'pc-store-custom', 'Ryzen 7 7800X3D · RTX 5070 Ti 16GB · 32GB DDR5 · SSD 1TB', 0, 0),
  ('PCG-024', 'nhfnpc-msi-mag-forge-120a-airflow', 'pc-store-custom', 'Core Ultra 7 270K Plus · RTX 5070 Ti 16GB · 32GB DDR5 · SSD 1TB', 0, 0),
  ('PCG-003', 'nhfnpc-msi-mag-forge-120a-airflow', 'pc-store-custom', 'Core i7-14700F · RTX 5070 Ti 16GB · 32GB DDR5 · SSD 1TB (B760 Aorus Elite AX)', 0, 0),
  ('PCG-021', 'nhfnpc-msi-mag-forge-120a-airflow', 'pc-store-custom', 'Core i7-14700F · RTX 5080 16GB · 32GB DDR5 · SSD 1TB', 0, 0),
  ('PCG-023', 'nhfnpc-msi-mag-forge-120a-airflow', 'pc-store-custom', 'Core Ultra 7 270K Plus · RTX 5080 16GB · 32GB DDR5 · SSD 1TB', 0, 0),
  ('PCG-004', 'nhfnpc-msi-mag-forge-120a-airflow', 'pc-store-custom', 'Ryzen 7 7800X3D · RTX 5080 16GB · 32GB DDR5 · SSD 1TB', 0, 0),
  ('PCG-026', 'nhfnpc-msi-mag-forge-120a-airflow', 'pc-store-custom', 'Ryzen 7 7800X3D · RTX 5070 Ti 16GB · 32GB DDR5 · SSD 1TB (PCG-026)', 0, 1),
  ('TTG-1070582081', 'ttg-xigmatek-aqua-ml-black', 'ttgshop', 'Core i5-12600KF · RTX 3050 8GB · 16GB DDR4 · SSD 512GB', 1, 0),
  ('TTG-1066158310', 'ttg-xigmatek-aqua-ml-black', 'ttgshop', 'Ryzen 5 7500F · RX 7600 8GB · 16GB DDR5 · SSD 512GB', 0, 0),
  ('TTG-1072089700', 'ttg-xigmatek-aqua-ml-black', 'ttgshop', 'Core i5-14400F · RTX 5060 8GB · 16GB DDR4 · SSD 512GB', 0, 0),
  ('TTG-1072100357', 'ttg-xigmatek-aqua-ml-black', 'ttgshop', 'Core Ultra 7 270K Plus · RTX 5070 12GB · 16GB DDR5 · SSD 512GB', 0, 0),
  ('TTG-1063688299', 'ttg-xigmatek-aqua-ml-black', 'ttgshop', 'Ryzen 7 9800X3D · RTX 5070 Ti 16GB · 16GB DDR5 · SSD 512GB', 0, 0),
  ('TTG-1071593511', 'ttg-xigmatek-aqua-ml-white', 'ttgshop', 'Core i5-12400F · RTX 3060 12GB · 16GB DDR4 · SSD 512GB', 1, 0),
  ('TTG-1072100731', 'ttg-xigmatek-aqua-ml-white', 'ttgshop', 'Core i5-14400F · RTX 5060 8GB · 16GB DDR4 · SSD 512GB', 0, 0),
  ('TTG-1064911054', 'ttg-xigmatek-aqua-ml-white', 'ttgshop', 'Ryzen 5 7500F · RTX 5070 12GB · 16GB DDR5 · SSD 512GB', 0, 0),
  ('TTG-1071614838', 'ttg-xigmatek-aqua-ms-black', 'ttgshop', 'Ryzen 5 5500 · RTX 3050 6GB · 16GB DDR4 · SSD 256GB', 1, 0),
  ('TTG-1068180001', 'ttg-xigmatek-aqua-ms-black', 'ttgshop', 'Core i3-12100F · RTX 3050 8GB · 16GB DDR4 · SSD 256GB', 0, 0),
  ('TTG-1072100196', 'ttg-xigmatek-aqua-ms-black', 'ttgshop', 'Ryzen 5 5500 · RTX 3060 12GB · 8GB DDR4 · SSD 256GB', 0, 0),
  ('TTG-1072100673', 'ttg-xigmatek-aqua-ms-black', 'ttgshop', 'Core i5-14400F · RTX 5060 Ti 8GB · 16GB DDR4 · SSD 512GB', 0, 0),
  ('TTG-1072101228', 'ttg-xigmatek-aqua-ms-black', 'ttgshop', 'Ryzen 5 5600X3D 12 THREADS · RTX 5060 Ti 16GB · 16GB DDR4 · SSD 512GB', 0, 0),
  ('TTG-1071591852', 'ttg-xigmatek-aqua-ms-white', 'ttgshop', 'Core i5-12400F · RTX 3050 8GB · 16GB DDR4 · SSD 512GB', 1, 0),
  ('TTG-1072090544', 'ttg-xigmatek-aqua-ms-white', 'ttgshop', 'Core i5-12400F · RTX 5060 Ti 8GB · 16GB DDR4 · SSD 512GB', 0, 0),
  ('TTG-1072100612', 'ttg-xigmatek-wind-m-black', 'ttgshop', 'Ryzen 5 7500F · RTX 3050 6GB · 16GB DDR5 · SSD 512GB', 1, 0),
  ('TTG-1072100602', 'ttg-xigmatek-wind-m-black', 'ttgshop', 'Core i5-14400F · RTX 5050 8GB · 16GB DDR4 · SSD 512GB', 0, 0),
  ('TTG-1072100628', 'ttg-xigmatek-wind-m-black', 'ttgshop', 'Ryzen 7 7800X3D · RTX 5060 Ti 16GB · 16GB DDR5 · SSD 512GB', 0, 0),
  ('TTG-1072100663', 'ttg-xigmatek-wind-m-black', 'ttgshop', 'Core i7-14700F · RTX 5070 Ti 16GB · 16GB DDR4 · SSD 512GB', 0, 0),
  ('TTG-1072100798', 'ttg-xigmatek-wind-m-white', 'ttgshop', 'Core i5-14400F · RTX 5060 Ti 8GB · 16GB DDR4 · SSD 512GB', 1, 0),
  ('TTG-1072100756', 'ttg-xigmatek-wind-m-white', 'ttgshop', 'Core i5-14400F · RTX 5060 Ti 16GB · 16GB DDR4 · SSD 512GB', 0, 0),
  ('TTG-1072100819', 'ttg-xigmatek-wind-black', 'ttgshop', 'Core Ultra 7 270K Plus · RTX 5060 8GB · 16GB DDR5 · SSD 512GB', 1, 0),
  ('TTG-1072100821', 'ttg-xigmatek-wind-black', 'ttgshop', 'Core Ultra 7 270K Plus · RTX 5060 Ti 16GB · 16GB DDR5 · SSD 512GB', 0, 0),
  ('TTG-1072101037', 'ttg-xigmatek-wind-white', 'ttgshop', 'Core i5-14600KF · RTX 5060 Ti 8GB · 16GB DDR4 · SSD 512GB', 1, 0),
  ('TTG-1072100804', 'ttg-xigmatek-wind-white', 'ttgshop', 'Ryzen 7 7800X3D · RTX 5070 Ti 16GB · 32GB DDR5 · SSD 512GB', 0, 0),
  ('TTG-1067483795', 'ttg-xigmatek-cubi-ii-black', 'ttgshop', 'Core i7-14700KF · RX 9060 XT 16GB · 32GB DDR5 · SSD 512GB', 1, 0),
  ('TTG-1068274694', 'ttg-xigmatek-cubi-ii-black', 'ttgshop', 'Core Ultra 5 245KF · RX 9070 XT 16GB · 16GB DDR5 · SSD 512GB', 0, 0),
  ('TTG-1071871550', 'ttg-xigmatek-pano-ii-black', 'ttgshop', 'Core i5-14600KF · RTX 5070 12GB · 32GB DDR5 · SSD 512GB', 1, 0),
  ('TTG-1071871333', 'ttg-xigmatek-pano-ii-black', 'ttgshop', 'Ryzen 7 9800X3D · RTX 5080 16GB · 32GB DDR5 · SSD 512GB', 0, 0),
  ('TTG-1065058889', 'ttg-xigmatek-pano-ii-arctic-white', 'ttgshop', 'Core i5-14600KF · RTX 5070 12GB · 32GB DDR5 · SSD 512GB', 1, 0),
  ('TTG-1071870959', 'ttg-xigmatek-pano-ii-arctic-white', 'ttgshop', 'Ryzen 7 7800X3D · RTX 5070 12GB · 32GB DDR5 · SSD 512GB', 0, 0),
  ('TTG-1071656612', 'ttg-xigmatek-alphard-m-white', 'ttgshop', 'Core i5-10400F · RTX 3050 6GB · 16GB DDR4 · SSD 256GB', 1, 0),
  ('TTG-1071591453', 'ttg-xigmatek-alphard-m-white', 'ttgshop', 'Core i5-12400F · RTX 3050 6GB · 16GB DDR4 · SSD 512GB', 0, 0),
  ('TTG-1072101118', 'ttg-xigmatek-dynamic-ml-arctic-white', 'ttgshop', 'Ryzen 5 5600X3D 12 THREADS · RTX 5050 8GB · 16GB DDR4 · SSD 512GB', 1, 0),
  ('TTG-1072100912', 'ttg-xigmatek-dynamic-ml-arctic-white', 'ttgshop', 'Ryzen 5 7500F · RTX 5060 Ti 8GB · 16GB DDR5 · SSD 512GB', 0, 0),
  ('TTG-1072100703', 'ttg-xigmatek-heaven-black', 'ttgshop', 'Core Ultra 5 250K Plus · RX 9070 XT 16GB · 32GB DDR5 · SSD 512GB', 1, 0),
  ('TTG-1072100460', 'ttg-xigmatek-heaven-black', 'ttgshop', 'Ryzen 9 9950X3D2 Dual Edition · RTX 5080 16GB · 32GB DDR5 · SSD 1TB', 0, 0),
  ('TTG-1070000571', 'ttg-aigo-c218m-black', 'ttgshop', 'Core i7-12700KF · GTX 1660 Super 6GB · 16GB DDR4 · SSD 512GB', 1, 0),
  ('TTG-1067483629', 'ttg-aigo-c218m-black', 'ttgshop', 'Core i5-12400F · RX 9060 XT 16GB · 16GB DDR4 · SSD 512GB', 0, 0),
  ('TTG-1072100359', 'ttg-aigo-c218m-black', 'ttgshop', 'Core Ultra 7 270K Plus · RTX 5080 16GB · 32GB DDR5 · SSD 512GB', 0, 0),
  ('TTG-1070565132', 'ttg-aigo-c218m-white', 'ttgshop', 'Ryzen 7 7700 · RTX 5060 8GB · 16GB DDR5 · SSD 512GB', 1, 0),
  ('TTG-1064911012', 'ttg-aigo-c218m-white', 'ttgshop', 'Ryzen 7 7800X3D · RTX 5070 12GB · 16GB DDR5 · SSD 512GB', 0, 0),
  ('TTG-1067952458', 'ttg-antec-c3-black', 'ttgshop', 'Core i9-14900KF · RTX 5060 Ti 8GB · 32GB DDR5 · SSD 512GB', 1, 0),
  ('TTG-1064907937', 'ttg-antec-c3-black', 'ttgshop', 'Ryzen 9 9950X3D · RTX 5070 Ti 16GB · 32GB DDR5 · SSD 512GB', 0, 0),
  ('TTG-1067690300', 'ttg-antec-c3-basic-black', 'ttgshop', 'Core Ultra 9 285K · RTX 5080 16GB · 32GB DDR5 · SSD 512GB', 1, 0),
  ('TTG-1072101039', 'ttg-asus-a21-black', 'ttgshop', 'Core i5-14400F · RTX 5060 8GB · 16GB DDR4 · SSD 512GB', 1, 0),
  ('TTG-1072101044', 'ttg-asus-a21-black', 'ttgshop', 'Ryzen 7 7800X3D · RTX 5060 Ti 8GB · 16GB DDR5 · SSD 512GB', 0, 0),
  ('TTG-1072100386', 'ttg-asus-tuf-gaming-gt302-argb-black', 'ttgshop', 'Ryzen 9 9950X3D2 Dual Edition · RTX 5090 32GB · 32GB DDR5 · SSD 1TB', 1, 0),
  ('TTG-1072101224', 'ttg-asus-rog-hyperion-gr701-black', 'ttgshop', 'Core Ultra 7 270K Plus · RTX 5090 32GB · 64GB DDR5 · SSD 1TB', 1, 0),
  ('TTG-1072100468', 'ttg-jungle-leopard-as-01-black', 'ttgshop', 'Core i7-13700KF · RTX 3050 6GB · 16GB DDR4 · SSD 512GB', 1, 0),
  ('TTG-1072100730', 'ttg-jungle-leopard-as-01-black', 'ttgshop', 'Core i9-14900KF · RTX 5060 8GB · 32GB DDR5 · SSD 512GB', 0, 0),
  ('TTG-1072100952', 'ttg-jonsbo-d300-black', 'ttgshop', 'Ryzen 7 9800X3D · RTX 5070 12GB · 16GB DDR5 · SSD 512GB', 1, 0),
  ('TTG-1071954551', 'ttg-jonsbo-d300-black', 'ttgshop', 'Ryzen 7 7800X3D · RTX 5070 Ti 16GB · 32GB DDR5 · SSD 512GB', 0, 0),
  ('TTG-1069691121', 'ttg-jonsbo-d300-white', 'ttgshop', 'Core i5-14400F · RTX 5060 Ti 16GB · 16GB DDR5 · SSD 512GB', 1, 0),
  ('TTG-1072100888', 'ttg-jonsbo-d300-white', 'ttgshop', 'Ryzen 7 9800X3D · RTX 5070 Ti 16GB · 32GB DDR5 · SSD 512GB', 0, 0),
  ('TTG-1072100708', 'ttg-jonsbo-d34-black', 'ttgshop', 'Ryzen 7 7800X3D · RTX 5060 8GB · 32GB DDR5 · SSD 512GB', 1, 0),
  ('TTG-1072100993', 'ttg-jonsbo-d34-black', 'ttgshop', 'Ryzen 7 7800X3D · RTX 5070 12GB · 32GB DDR5 · SSD 1TB', 0, 0),
  ('TTG-1072101119', 'ttg-jonsbo-d34-white', 'ttgshop', 'Ryzen 7 7800X3D · RTX 5060 Ti 8GB · 16GB DDR5 · SSD 512GB', 1, 0),
  ('TTG-1072100707', 'ttg-jonsbo-d34-white', 'ttgshop', 'Ryzen 5 7500F · RTX 5060 8GB · 32GB DDR5 · SSD 512GB', 0, 0),
  ('TTG-1072100395', 'ttg-jonsbo-bo400-grey', 'ttgshop', 'Core Ultra 7 270K Plus · RTX 5070 Ti 16GB · 32GB DDR5 · SSD 1TB', 1, 0),
  ('TTG-1072101151', 'ttg-jonsbo-d33-wood-black', 'ttgshop', 'Core Ultra 7 270K Plus · RTX 5070 Ti 16GB · 32GB DDR5 · SSD 512GB', 1, 0),
  ('TTG-1069976588', 'ttg-lian-li-o11-vision-compact-black', 'ttgshop', 'Ryzen 7 9800X3D · RTX 5070 12GB · 32GB DDR5 · SSD 1TB', 1, 0),
  ('TTG-1072100534', 'ttg-lian-li-o11-vision-compact-black', 'ttgshop', 'Core Ultra 7 270K Plus · RTX 5070 Ti 16GB · 32GB DDR5 · SSD 1TB', 0, 0),
  ('TTG-1072101082', 'ttg-lian-li-o11-vision-compact-white', 'ttgshop', 'Ryzen 7 9800X3D · RTX 5080 16GB · 32GB DDR5 · SSD 1TB', 1, 0),
  ('TTG-1072101223', 'ttg-lian-li-o11-vision-compact-white', 'ttgshop', 'Ryzen 7 9850X3D · RTX 5090 32GB · 64GB DDR5 · SSD 1TB', 0, 0),
  ('TTG-1072100234', 'ttg-lian-li-o11d-mini-v2-flow-black', 'ttgshop', 'Ryzen 7 9850X3D · RTX 5070 12GB · 32GB DDR5 · SSD 512GB', 1, 0),
  ('TTG-1072100244', 'ttg-lian-li-o11d-mini-v2-flow-black', 'ttgshop', 'Ryzen 7 9850X3D · RTX 5080 16GB · 32GB DDR5 · SSD 512GB', 0, 0),
  ('TTG-1072100671', 'ttg-thermalright-tl-m10-vision-white', 'ttgshop', 'Core Ultra 5 250K Plus · RTX 5070 12GB · 32GB DDR5 · SSD 512GB', 1, 0),
  ('TTG-1072100705', 'ttg-thermalright-tl-m10-vision-white', 'ttgshop', 'Ryzen 7 9800X3D · RTX 5070 12GB · 32GB DDR5 · SSD 512GB', 0, 0),
  ('TTG-1072100509', 'ttg-fractal-design-north-chalk-white', 'ttgshop', 'Ryzen 7 9800X3D · RTX 5070 12GB · 32GB DDR5 · SSD 512GB', 1, 0);

INSERT INTO tmp_pcg_seed_ttg_archive (sku) VALUES
  ('TTG-1049266798'),
  ('TTG-1058176674'),
  ('TTG-1064329771'),
  ('TTG-1064907949'),
  ('TTG-1064911300'),
  ('TTG-1065058922'),
  ('TTG-1065253210'),
  ('TTG-1065253279'),
  ('TTG-1065253370'),
  ('TTG-1065253399'),
  ('TTG-1065253410'),
  ('TTG-1065253513'),
  ('TTG-1066154159'),
  ('TTG-1066154469'),
  ('TTG-1066155895'),
  ('TTG-1066156540'),
  ('TTG-1066158405'),
  ('TTG-1066158588'),
  ('TTG-1066158721'),
  ('TTG-1066265316'),
  ('TTG-1066265326'),
  ('TTG-1066265397'),
  ('TTG-1066265428'),
  ('TTG-1066265479'),
  ('TTG-1066265651'),
  ('TTG-1066265686'),
  ('TTG-1066265708'),
  ('TTG-1066265752'),
  ('TTG-1066265763'),
  ('TTG-1066265777'),
  ('TTG-1066265795'),
  ('TTG-1066265809'),
  ('TTG-1066265830'),
  ('TTG-1066298549'),
  ('TTG-1066328852'),
  ('TTG-1066329474'),
  ('TTG-1066762290'),
  ('TTG-1067044659'),
  ('TTG-1067310142'),
  ('TTG-1067310147'),
  ('TTG-1067310160'),
  ('TTG-1067310425'),
  ('TTG-1067310443'),
  ('TTG-1067310454'),
  ('TTG-1067310463'),
  ('TTG-1067310813'),
  ('TTG-1067310820'),
  ('TTG-1067310832'),
  ('TTG-1067310869'),
  ('TTG-1067388198'),
  ('TTG-1067388338'),
  ('TTG-1067474527'),
  ('TTG-1067474548'),
  ('TTG-1067474557'),
  ('TTG-1067474568'),
  ('TTG-1067483605'),
  ('TTG-1067483647'),
  ('TTG-1067483682'),
  ('TTG-1067483824'),
  ('TTG-1067483893'),
  ('TTG-1067483968'),
  ('TTG-1067483993'),
  ('TTG-1067690175'),
  ('TTG-1067690294'),
  ('TTG-1067739865'),
  ('TTG-1067952414'),
  ('TTG-1067952430'),
  ('TTG-1067952454'),
  ('TTG-1067952464'),
  ('TTG-1067952468'),
  ('TTG-1067952500'),
  ('TTG-1068109536'),
  ('TTG-1068110386'),
  ('TTG-1068112065'),
  ('TTG-1068154936'),
  ('TTG-1068179969'),
  ('TTG-1068179994'),
  ('TTG-1068186844'),
  ('TTG-1068274482'),
  ('TTG-1068280629'),
  ('TTG-1068280636'),
  ('TTG-1068280654'),
  ('TTG-1068280693'),
  ('TTG-1068280733'),
  ('TTG-1068280794'),
  ('TTG-1068281000'),
  ('TTG-1068995984'),
  ('TTG-1069083699'),
  ('TTG-1069164519'),
  ('TTG-1069164532'),
  ('TTG-1069164621'),
  ('TTG-1069164656'),
  ('TTG-1069165452'),
  ('TTG-1069691118'),
  ('TTG-1069921196'),
  ('TTG-1069921451'),
  ('TTG-1070000740'),
  ('TTG-1070001773'),
  ('TTG-1070001850'),
  ('TTG-1070001878'),
  ('TTG-1070001980'),
  ('TTG-1070002022'),
  ('TTG-1070138102'),
  ('TTG-1070457688'),
  ('TTG-1070542038'),
  ('TTG-1070542220'),
  ('TTG-1070580647'),
  ('TTG-1070580799'),
  ('TTG-1070581843'),
  ('TTG-1070582243'),
  ('TTG-1070582333'),
  ('TTG-1070582411'),
  ('TTG-1070590901'),
  ('TTG-1070618630'),
  ('TTG-1070637348'),
  ('TTG-1070637983'),
  ('TTG-1071140721'),
  ('TTG-1071339050'),
  ('TTG-1071339064'),
  ('TTG-1071451496'),
  ('TTG-1071493868'),
  ('TTG-1071570197'),
  ('TTG-1071570205'),
  ('TTG-1071570258'),
  ('TTG-1071570261'),
  ('TTG-1071574095'),
  ('TTG-1071574142'),
  ('TTG-1071575619'),
  ('TTG-1071692549'),
  ('TTG-1071767432'),
  ('TTG-1071871481'),
  ('TTG-1072048212'),
  ('TTG-1072085849'),
  ('TTG-1072089536'),
  ('TTG-1072089645'),
  ('TTG-1072089744'),
  ('TTG-1072089779'),
  ('TTG-1072090334'),
  ('TTG-1072100123'),
  ('TTG-1072100124'),
  ('TTG-1072100125'),
  ('TTG-1072100126'),
  ('TTG-1072100128'),
  ('TTG-1072100129'),
  ('TTG-1072100168'),
  ('TTG-1072100183'),
  ('TTG-1072100184'),
  ('TTG-1072100185'),
  ('TTG-1072100186'),
  ('TTG-1072100187'),
  ('TTG-1072100188'),
  ('TTG-1072100189'),
  ('TTG-1072100191'),
  ('TTG-1072100192'),
  ('TTG-1072100193'),
  ('TTG-1072100194'),
  ('TTG-1072100195'),
  ('TTG-1072100197'),
  ('TTG-1072100198'),
  ('TTG-1072100201'),
  ('TTG-1072100202'),
  ('TTG-1072100203'),
  ('TTG-1072100231'),
  ('TTG-1072100238'),
  ('TTG-1072100240'),
  ('TTG-1072100258'),
  ('TTG-1072100264'),
  ('TTG-1072100277'),
  ('TTG-1072100337'),
  ('TTG-1072100338'),
  ('TTG-1072100354'),
  ('TTG-1072100355'),
  ('TTG-1072100356'),
  ('TTG-1072100358'),
  ('TTG-1072100360'),
  ('TTG-1072100375'),
  ('TTG-1072100376'),
  ('TTG-1072100387'),
  ('TTG-1072100400'),
  ('TTG-1072100401'),
  ('TTG-1072100402'),
  ('TTG-1072100403'),
  ('TTG-1072100438'),
  ('TTG-1072100440'),
  ('TTG-1072100441'),
  ('TTG-1072100442'),
  ('TTG-1072100443'),
  ('TTG-1072100444'),
  ('TTG-1072100445'),
  ('TTG-1072100446'),
  ('TTG-1072100447'),
  ('TTG-1072100469'),
  ('TTG-1072100470'),
  ('TTG-1072100471'),
  ('TTG-1072100472'),
  ('TTG-1072100473'),
  ('TTG-1072100484'),
  ('TTG-1072100485'),
  ('TTG-1072100486'),
  ('TTG-1072100487'),
  ('TTG-1072100488'),
  ('TTG-1072100489'),
  ('TTG-1072100490'),
  ('TTG-1072100491'),
  ('TTG-1072100492'),
  ('TTG-1072100505'),
  ('TTG-1072100506'),
  ('TTG-1072100507'),
  ('TTG-1072100508'),
  ('TTG-1072100538'),
  ('TTG-1072100556'),
  ('TTG-1072100558'),
  ('TTG-1072100559'),
  ('TTG-1072100560'),
  ('TTG-1072100561'),
  ('TTG-1072100562'),
  ('TTG-1072100563'),
  ('TTG-1072100564'),
  ('TTG-1072100565'),
  ('TTG-1072100566'),
  ('TTG-1072100567'),
  ('TTG-1072100568'),
  ('TTG-1072100569'),
  ('TTG-1072100570'),
  ('TTG-1072100571'),
  ('TTG-1072100572'),
  ('TTG-1072100597'),
  ('TTG-1072100598'),
  ('TTG-1072100599'),
  ('TTG-1072100600'),
  ('TTG-1072100601'),
  ('TTG-1072100603'),
  ('TTG-1072100604'),
  ('TTG-1072100605'),
  ('TTG-1072100606'),
  ('TTG-1072100607'),
  ('TTG-1072100608'),
  ('TTG-1072100609'),
  ('TTG-1072100610'),
  ('TTG-1072100611'),
  ('TTG-1072100613'),
  ('TTG-1072100614'),
  ('TTG-1072100615'),
  ('TTG-1072100616'),
  ('TTG-1072100617'),
  ('TTG-1072100618'),
  ('TTG-1072100619'),
  ('TTG-1072100620'),
  ('TTG-1072100621'),
  ('TTG-1072100622'),
  ('TTG-1072100623'),
  ('TTG-1072100624'),
  ('TTG-1072100625'),
  ('TTG-1072100626'),
  ('TTG-1072100627'),
  ('TTG-1072100629'),
  ('TTG-1072100661'),
  ('TTG-1072100662'),
  ('TTG-1072100672'),
  ('TTG-1072100689'),
  ('TTG-1072100693'),
  ('TTG-1072100694'),
  ('TTG-1072100695'),
  ('TTG-1072100697'),
  ('TTG-1072100698'),
  ('TTG-1072100699'),
  ('TTG-1072100700'),
  ('TTG-1072100702'),
  ('TTG-1072100704'),
  ('TTG-1072100706'),
  ('TTG-1072100714'),
  ('TTG-1072100763'),
  ('TTG-1072100764'),
  ('TTG-1072100797'),
  ('TTG-1072100799'),
  ('TTG-1072100800'),
  ('TTG-1072100801'),
  ('TTG-1072100802'),
  ('TTG-1072100803'),
  ('TTG-1072100810'),
  ('TTG-1072100811'),
  ('TTG-1072100812'),
  ('TTG-1072100813'),
  ('TTG-1072100814'),
  ('TTG-1072100815'),
  ('TTG-1072100816'),
  ('TTG-1072100817'),
  ('TTG-1072100818'),
  ('TTG-1072100820'),
  ('TTG-1072100840'),
  ('TTG-1072100874'),
  ('TTG-1072100875'),
  ('TTG-1072100876'),
  ('TTG-1072100898'),
  ('TTG-1072100908'),
  ('TTG-1072100916'),
  ('TTG-1072100967'),
  ('TTG-1072101034'),
  ('TTG-1072101035'),
  ('TTG-1072101036'),
  ('TTG-1072101040'),
  ('TTG-1072101041'),
  ('TTG-1072101042'),
  ('TTG-1072101043'),
  ('TTG-1072101052'),
  ('TTG-1072101063'),
  ('TTG-1072101064'),
  ('TTG-1072101065'),
  ('TTG-1072101066'),
  ('TTG-1072101067'),
  ('TTG-1072101068'),
  ('TTG-1072101069'),
  ('TTG-1072101070'),
  ('TTG-1072101073'),
  ('TTG-1072101074'),
  ('TTG-1072101111'),
  ('TTG-1072101120'),
  ('TTG-1072101121'),
  ('TTG-1072101136'),
  ('TTG-1072101150'),
  ('TTG-1072101222'),
  ('TTG-1072101225'),
  ('TTG-1072101230'),
  ('TTG-1072101231');

-- Precheck 1: Required category & brands exist
INSERT INTO tmp_pcg_precheck (check_code, fail_flag)
SELECT 'REQUIRED_CATEGORY', IF(COUNT(*) = 1, 0, 1)
FROM categories WHERE slug = 'pc-gaming';

INSERT INTO tmp_pcg_precheck (check_code, fail_flag)
SELECT 'REQUIRED_BRANDS', IF(COUNT(*) = 2, 0, 1)
FROM brands WHERE slug IN ('pc-store-custom', 'ttgshop');

-- Resolve variant_id & current product_id for curated SKUs
UPDATE tmp_pcg_curated c
JOIN product_variants pv ON pv.sku = c.sku
JOIN products p ON p.id = pv.product_id AND p.deleted_at IS NULL
JOIN categories cat ON cat.id = p.category_id AND cat.slug = 'pc-gaming'
JOIN brands b ON b.id = p.brand_id AND b.slug = c.expected_brand_slug
SET c.variant_id = pv.id,
    c.old_product_id = p.id;

-- Precheck 2: Exactly 36 groups & 100 valid curated SKUs resolved
INSERT INTO tmp_pcg_precheck (check_code, fail_flag)
SELECT 'CURATED_GROUPS_36', IF(COUNT(*) = 36, 0, 1) FROM tmp_pcg_groups;

INSERT INTO tmp_pcg_precheck (check_code, fail_flag)
SELECT 'CURATED_SKUS_100_FOUND', IF(COUNT(*) = 100, 0, 1)
FROM tmp_pcg_curated WHERE variant_id IS NOT NULL AND old_product_id IS NOT NULL;

-- Precheck 3: Resolve deterministic surviving target_product_id per group
CREATE TEMPORARY TABLE tmp_pcg_group_min_pid (
  group_key VARCHAR(80) PRIMARY KEY,
  min_pid BIGINT UNSIGNED NOT NULL,
  existing_canonical_pid BIGINT UNSIGNED NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO tmp_pcg_group_min_pid (group_key, min_pid, existing_canonical_pid)
SELECT c.group_key, MIN(c.old_product_id), NULL
FROM tmp_pcg_curated c
GROUP BY c.group_key;

UPDATE tmp_pcg_group_min_pid m
JOIN tmp_pcg_groups g ON g.group_key = m.group_key
JOIN products p ON p.slug = g.canonical_slug AND p.deleted_at IS NULL
JOIN categories cat ON cat.id = p.category_id AND cat.slug = 'pc-gaming'
JOIN brands b ON b.id = p.brand_id AND b.slug = g.brand_slug
SET m.existing_canonical_pid = p.id;

UPDATE tmp_pcg_groups g
JOIN tmp_pcg_group_min_pid m ON m.group_key = g.group_key
SET g.target_product_id = COALESCE(m.existing_canonical_pid, m.min_pid);

UPDATE tmp_pcg_curated c
JOIN tmp_pcg_groups g ON g.group_key = c.group_key
SET c.target_product_id = g.target_product_id;

INSERT INTO tmp_pcg_precheck (check_code, fail_flag)
SELECT 'TARGETS_RESOLVED_36', IF(COUNT(*) = 36, 0, 1)
FROM tmp_pcg_groups WHERE target_product_id IS NOT NULL;

-- Precheck 4: Canonical slugs cannot collide with an unrelated product row (even soft-deleted)
INSERT INTO tmp_pcg_precheck (check_code, fail_flag)
SELECT 'NO_SLUG_COLLISION', IF(COUNT(*) = 0, 0, 1)
FROM tmp_pcg_groups g
JOIN products p ON p.slug = g.canonical_slug
WHERE p.id <> g.target_product_id;

-- Precheck 5: Target product hosts no foreign (non-curated) variants
INSERT INTO tmp_pcg_precheck (check_code, fail_flag)
SELECT 'NO_FOREIGN_VARIANTS_ON_TARGET', IF(COUNT(*) = 0, 0, 1)
FROM tmp_pcg_groups g
JOIN product_variants pv ON pv.product_id = g.target_product_id
LEFT JOIN tmp_pcg_curated c ON c.variant_id = pv.id
WHERE c.variant_id IS NULL;

-- Stage helper tables before atomic transaction (no temp table reopened twice)
CREATE TEMPORARY TABLE tmp_pcg_targets (
  target_product_id BIGINT UNSIGNED PRIMARY KEY,
  brand_slug VARCHAR(60) NOT NULL,
  canonical_slug VARCHAR(280) NOT NULL,
  canonical_name VARCHAR(255) NOT NULL,
  short_description VARCHAR(255) NOT NULL,
  is_featured TINYINT(1) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO tmp_pcg_targets (target_product_id, brand_slug, canonical_slug, canonical_name, short_description, is_featured)
SELECT target_product_id, brand_slug, canonical_slug, canonical_name, short_description, is_featured
FROM tmp_pcg_groups;

CREATE TEMPORARY TABLE tmp_pcg_target_pids (
  id BIGINT UNSIGNED PRIMARY KEY
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO tmp_pcg_target_pids (id)
SELECT target_product_id FROM tmp_pcg_groups;

CREATE TEMPORARY TABLE tmp_pcg_old_to_target (
  old_product_id BIGINT UNSIGNED PRIMARY KEY,
  target_product_id BIGINT UNSIGNED NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO tmp_pcg_old_to_target (old_product_id, target_product_id)
SELECT DISTINCT old_product_id, target_product_id
FROM tmp_pcg_curated
WHERE old_product_id <> target_product_id;

CREATE TEMPORARY TABLE tmp_pcg_img_move (
  image_id BIGINT UNSIGNED PRIMARY KEY,
  target_product_id BIGINT UNSIGNED NOT NULL,
  variant_id BIGINT UNSIGNED NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO tmp_pcg_img_move (image_id, target_product_id, variant_id)
SELECT pi.id, c.target_product_id, c.variant_id
FROM product_images pi
JOIN tmp_pcg_curated c ON c.variant_id = pi.variant_id
WHERE c.old_product_id <> c.target_product_id;

CREATE TEMPORARY TABLE tmp_pcg_gallery_move (
  image_id BIGINT UNSIGNED PRIMARY KEY,
  target_product_id BIGINT UNSIGNED NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO tmp_pcg_gallery_move (image_id, target_product_id)
SELECT pi.id, ot.target_product_id
FROM product_images pi
JOIN tmp_pcg_old_to_target ot ON ot.old_product_id = pi.product_id
WHERE pi.variant_id IS NULL
  AND NOT EXISTS (
    SELECT 1 FROM product_images existing
    WHERE existing.product_id = ot.target_product_id AND existing.image_url = pi.image_url
  );

CREATE TEMPORARY TABLE tmp_pcg_q_parents (
  id BIGINT UNSIGNED PRIMARY KEY,
  parent_id BIGINT UNSIGNED NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO tmp_pcg_q_parents (id, parent_id)
SELECT pq.id, pq.parent_id
FROM product_questions pq
JOIN tmp_pcg_old_to_target ot ON ot.old_product_id = pq.product_id
WHERE pq.parent_id IS NOT NULL;

CREATE TEMPORARY TABLE tmp_pcg_attrs (
  variant_id BIGINT UNSIGNED NOT NULL,
  attribute_id INT UNSIGNED NOT NULL,
  value_text VARCHAR(191) NOT NULL,
  value_number DECIMAL(12,2) NULL,
  PRIMARY KEY (variant_id, attribute_id, value_text)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TEMPORARY TABLE tmp_pcg_attr_check (
  variant_id BIGINT UNSIGNED NOT NULL,
  attribute_id INT UNSIGNED NOT NULL,
  PRIMARY KEY (variant_id, attribute_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 1) Snapshot existing attributes for each curated variant
INSERT IGNORE INTO tmp_pcg_attrs (variant_id, attribute_id, value_text, value_number)
SELECT c.variant_id, pa.attribute_id, pa.value_text, pa.value_number
FROM tmp_pcg_curated c
JOIN product_attributes pa
  ON pa.product_id = c.old_product_id
 AND (pa.variant_id = c.variant_id OR pa.variant_id IS NULL);

INSERT IGNORE INTO tmp_pcg_attr_check (variant_id, attribute_id)
SELECT variant_id, attribute_id FROM tmp_pcg_attrs;

-- 2) Derive missing EAV on nhfnpC BOM PCs strictly from real pc_prebuilt_items components
-- 2a) Total RAM capacity (GB) = sum(component ram_capacity_gb * quantity)
INSERT IGNORE INTO tmp_pcg_attrs (variant_id, attribute_id, value_text, value_number)
SELECT c.variant_id, a.id,
       CAST(ROUND(SUM(COALESCE(pa.value_number, CAST(pa.value_text AS DECIMAL(12,2))) * pbi.quantity), 0) AS CHAR),
       ROUND(SUM(COALESCE(pa.value_number, CAST(pa.value_text AS DECIMAL(12,2))) * pbi.quantity), 2)
FROM tmp_pcg_curated c
JOIN pc_prebuilt_items pbi ON pbi.prebuilt_variant_id = c.variant_id AND pbi.slot_type = 'ram'
JOIN product_variants cv ON cv.id = pbi.component_variant_id
JOIN attributes a ON a.code = 'ram_capacity_gb'
JOIN product_attributes pa ON pa.product_id = cv.product_id AND pa.attribute_id = a.id
  AND (pa.variant_id IS NULL OR pa.variant_id = cv.id)
WHERE c.expected_brand_slug = 'pc-store-custom'
  AND NOT EXISTS (SELECT 1 FROM tmp_pcg_attr_check chk WHERE chk.variant_id = c.variant_id AND chk.attribute_id = a.id)
GROUP BY c.variant_id, a.id
HAVING SUM(COALESCE(pa.value_number, CAST(pa.value_text AS DECIMAL(12,2))) * pbi.quantity) > 0;

-- 2b) Total storage capacity (GB) = sum(component storage_capacity_gb * quantity across ssd/hdd)
INSERT IGNORE INTO tmp_pcg_attrs (variant_id, attribute_id, value_text, value_number)
SELECT c.variant_id, a.id,
       CAST(ROUND(SUM(COALESCE(pa.value_number, CAST(pa.value_text AS DECIMAL(12,2))) * pbi.quantity), 0) AS CHAR),
       ROUND(SUM(COALESCE(pa.value_number, CAST(pa.value_text AS DECIMAL(12,2))) * pbi.quantity), 2)
FROM tmp_pcg_curated c
JOIN pc_prebuilt_items pbi ON pbi.prebuilt_variant_id = c.variant_id AND pbi.slot_type IN ('ssd', 'hdd')
JOIN product_variants cv ON cv.id = pbi.component_variant_id
JOIN attributes a ON a.code = 'storage_capacity_gb'
JOIN product_attributes pa ON pa.product_id = cv.product_id AND pa.attribute_id = a.id
  AND (pa.variant_id IS NULL OR pa.variant_id = cv.id)
WHERE c.expected_brand_slug = 'pc-store-custom'
  AND NOT EXISTS (SELECT 1 FROM tmp_pcg_attr_check chk WHERE chk.variant_id = c.variant_id AND chk.attribute_id = a.id)
GROUP BY c.variant_id, a.id
HAVING SUM(COALESCE(pa.value_number, CAST(pa.value_text AS DECIMAL(12,2))) * pbi.quantity) > 0;

-- 2c) Direct component attributes (CPU/GPU/PSU/RAM type/Socket)
INSERT IGNORE INTO tmp_pcg_attrs (variant_id, attribute_id, value_text, value_number)
SELECT c.variant_id, a.id, pa.value_text, pa.value_number
FROM tmp_pcg_curated c
JOIN pc_prebuilt_items pbi ON pbi.prebuilt_variant_id = c.variant_id
JOIN product_variants cv ON cv.id = pbi.component_variant_id
JOIN product_attributes pa ON pa.product_id = cv.product_id AND (pa.variant_id IS NULL OR pa.variant_id = cv.id)
JOIN attributes a ON a.id = pa.attribute_id
WHERE c.expected_brand_slug = 'pc-store-custom'
  AND (
    (pbi.slot_type = 'cpu' AND a.code IN ('cpu_family', 'cpu_generation', 'socket'))
    OR (pbi.slot_type = 'vga' AND a.code IN ('gpu_model', 'gpu_series', 'gpu_tier', 'vram_gb'))
    OR (pbi.slot_type = 'ram' AND a.code = 'ram_type')
    OR (pbi.slot_type = 'psu' AND a.code = 'psu_wattage')
  )
  AND NOT EXISTS (SELECT 1 FROM tmp_pcg_attr_check chk WHERE chk.variant_id = c.variant_id AND chk.attribute_id = a.id);

-- Stage exact-seed uncurated TTG-* products to archive (never archive user-created products or multi-variant shells with active non-excess variants)
CREATE TEMPORARY TABLE tmp_pcg_excess_archive (
  product_id BIGINT UNSIGNED PRIMARY KEY
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO tmp_pcg_excess_archive (product_id)
SELECT DISTINCT p.id
FROM tmp_pcg_seed_ttg_archive s
JOIN product_variants pv ON pv.sku = s.sku
JOIN products p ON p.id = pv.product_id
JOIN categories cat ON cat.id = p.category_id AND cat.slug = 'pc-gaming'
JOIN brands b ON b.id = p.brand_id AND b.slug = 'ttgshop'
LEFT JOIN tmp_pcg_target_pids tp ON tp.id = p.id
LEFT JOIN tmp_pcg_curated c ON c.variant_id = pv.id
WHERE p.deleted_at IS NULL
  AND tp.id IS NULL
  AND c.variant_id IS NULL
  AND NOT EXISTS (
    SELECT 1 FROM product_variants pv_other
    WHERE pv_other.product_id = p.id
      AND pv_other.id <> pv.id
      AND pv_other.is_active = 1
  );

-- Guard: if any duplicate-BOM candidate has order/BOM/serial/receipt/cart/flash/build references, keep it active
CREATE TEMPORARY TABLE tmp_pcg_dup_ref_guard (
  variant_id BIGINT UNSIGNED PRIMARY KEY
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO tmp_pcg_dup_ref_guard (variant_id)
SELECT DISTINCT c.variant_id
FROM tmp_pcg_curated c
WHERE c.want_hide_if_unreferenced = 1
  AND (
    EXISTS (SELECT 1 FROM order_items oi WHERE oi.variant_id = c.variant_id)
    OR EXISTS (SELECT 1 FROM order_item_components oic WHERE oic.component_variant_id = c.variant_id)
    OR EXISTS (SELECT 1 FROM inventory_receipt_items iri WHERE iri.variant_id = c.variant_id)
    OR EXISTS (SELECT 1 FROM product_serials ps WHERE ps.variant_id = c.variant_id)
    OR EXISTS (SELECT 1 FROM cart_items ci WHERE ci.variant_id = c.variant_id)
    OR EXISTS (SELECT 1 FROM flash_sale_items fsi WHERE fsi.variant_id = c.variant_id)
    OR EXISTS (SELECT 1 FROM pc_build_items pbi WHERE pbi.variant_id = c.variant_id)
  );

START TRANSACTION;

-- 1. Detach composite FK (variant_id, product_id) on moving product_images BEFORE reparenting variants
UPDATE product_images pi
JOIN tmp_pcg_img_move im ON im.image_id = pi.id
SET pi.variant_id = NULL;

-- 2. Detach self composite FK (parent_id, product_id) on moving product_questions BEFORE reparenting questions
UPDATE product_questions pq
JOIN tmp_pcg_q_parents qp ON qp.id = pq.id
SET pq.parent_id = NULL;

-- 3. Remove staged attributes for curated variants / canonical target headers before variant reparenting
DELETE pa
FROM product_attributes pa
JOIN tmp_pcg_curated c ON c.variant_id = pa.variant_id;

DELETE pa
FROM product_attributes pa
JOIN tmp_pcg_targets t ON t.target_product_id = pa.product_id;

-- 4. Update surviving canonical product headers
UPDATE products p
JOIN tmp_pcg_targets t ON t.target_product_id = p.id
SET p.slug = t.canonical_slug,
    p.name = t.canonical_name,
    p.short_description = t.short_description,
    p.is_featured = t.is_featured,
    p.is_active = 1,
    p.deleted_at = NULL;

-- 5. Reparent curated variants & normalize variant names/defaults (hide unreferenced duplicate BOMs)
UPDATE product_variants pv
JOIN tmp_pcg_curated c ON c.variant_id = pv.id
LEFT JOIN tmp_pcg_dup_ref_guard dg ON dg.variant_id = pv.id
SET pv.product_id = c.target_product_id,
    pv.variant_name = c.variant_name,
    pv.is_default = c.is_default,
    pv.is_active = IF(c.want_hide_if_unreferenced = 1 AND dg.variant_id IS NULL, 0, 1);

-- 6. Reattach moved variant images & non-duplicate gallery images to canonical products (zero deletes)
UPDATE product_images pi
JOIN tmp_pcg_img_move im ON im.image_id = pi.id
SET pi.product_id = im.target_product_id,
    pi.variant_id = im.variant_id;

UPDATE product_images pi
JOIN tmp_pcg_gallery_move gm ON gm.image_id = pi.id
SET pi.product_id = gm.target_product_id,
    pi.is_thumbnail = 0;

UPDATE product_images pi
JOIN tmp_pcg_curated c ON c.variant_id = pi.variant_id
SET pi.is_thumbnail = c.is_default
WHERE pi.variant_id IS NOT NULL;

INSERT INTO product_images (product_id, variant_id, image_url, is_thumbnail, sort_order)
SELECT c.target_product_id, c.variant_id, pv.image_url, c.is_default, 0
FROM tmp_pcg_curated c
JOIN product_variants pv ON pv.id = c.variant_id
WHERE pv.image_url IS NOT NULL AND pv.image_url <> ''
  AND NOT EXISTS (
    SELECT 1 FROM product_images existing WHERE existing.variant_id = c.variant_id
  );

-- 7. Reconcile product_reviews (scoped strictly to curated variants) & product_questions to canonical surviving products
UPDATE product_reviews pr
JOIN order_items oi ON oi.id = pr.order_item_id
JOIN tmp_pcg_curated c ON c.variant_id = oi.variant_id
SET pr.product_id = c.target_product_id
WHERE pr.product_id <> c.target_product_id;

UPDATE product_questions pq
JOIN tmp_pcg_old_to_target ot ON ot.old_product_id = pq.product_id
SET pq.product_id = ot.target_product_id;

UPDATE product_questions pq
JOIN tmp_pcg_q_parents qp ON qp.id = pq.id
SET pq.parent_id = qp.parent_id;

-- 8. Insert clean variant-scoped attributes for all 100 curated variants
INSERT IGNORE INTO product_attributes (product_id, variant_id, attribute_id, value_text, value_number)
SELECT c.target_product_id, a.variant_id, a.attribute_id, a.value_text, a.value_number
FROM tmp_pcg_attrs a
JOIN tmp_pcg_curated c ON c.variant_id = a.variant_id;

-- 9. Soft-archive empty source product shells left behind by consolidation
UPDATE products p
JOIN tmp_pcg_old_to_target ot ON ot.old_product_id = p.id
SET p.is_active = 0,
    p.is_featured = 0,
    p.deleted_at = COALESCE(p.deleted_at, NOW())
WHERE NOT EXISTS (
  SELECT 1 FROM product_variants pv WHERE pv.product_id = p.id
);

-- 10. Non-destructively archive excess uncurated TTG-* products from public surfaces
UPDATE products p
JOIN tmp_pcg_excess_archive ea ON ea.product_id = p.id
SET p.is_active = 0,
    p.is_featured = 0;

COMMIT;
DROP TEMPORARY TABLE IF EXISTS tmp_pcg_groups;
DROP TEMPORARY TABLE IF EXISTS tmp_pcg_curated;
DROP TEMPORARY TABLE IF EXISTS tmp_pcg_precheck;
DROP TEMPORARY TABLE IF EXISTS tmp_pcg_group_min_pid;
DROP TEMPORARY TABLE IF EXISTS tmp_pcg_targets;
DROP TEMPORARY TABLE IF EXISTS tmp_pcg_target_pids;
DROP TEMPORARY TABLE IF EXISTS tmp_pcg_old_to_target;
DROP TEMPORARY TABLE IF EXISTS tmp_pcg_seed_ttg_archive;
DROP TEMPORARY TABLE IF EXISTS tmp_pcg_excess_archive;
DROP TEMPORARY TABLE IF EXISTS tmp_pcg_dup_ref_guard;
DROP TEMPORARY TABLE IF EXISTS tmp_pcg_img_move;
DROP TEMPORARY TABLE IF EXISTS tmp_pcg_gallery_move;
DROP TEMPORARY TABLE IF EXISTS tmp_pcg_q_parents;
DROP TEMPORARY TABLE IF EXISTS tmp_pcg_attrs;
DROP TEMPORARY TABLE IF EXISTS tmp_pcg_attr_check;
