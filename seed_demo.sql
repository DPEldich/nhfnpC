-- ============================================================================
-- DU LIEU MAU DEMO (SEED DATA) CHO CO SO DU LIEU PC STORE (v3)
-- Chay NGAY SAU KHI import file `pc_store_schema.sql` vao database `nhanphanpc`
-- Mat khau chung cho tat ca tai khoan demo: 123456
--   - ADMIN : admin@pcstore.vn
--   - QLY   : qly@pcstore.vn
--   - NV 1  : nv1@pcstore.vn  (viet bai, POS, chat, bao hanh)
--   - NV 2  : nv2@pcstore.vn  (test NV tu mua hang giam 10%)
--   - NCC 1 : ncc.vietson@pcstore.vn  (co san 1 phieu bao hanh dang cho xu ly!)
--   - NCC 2 : ncc.thuylinh@pcstore.vn
--   - KH 1  : kh1@pcstore.vn  (da mua 1 bo PC -> co review, build PC, chat, bao hanh)
--   - KH 2  : kh2@pcstore.vn  (co 1 don confirmed giu hang & 1 don pending)
-- ============================================================================

USE `nhanphanpc`;

SET NAMES utf8mb4;
SET time_zone = '+07:00';

-- Hash bcrypt cua mat khau "123456" (tao bang PHP password_hash('123456', PASSWORD_BCRYPT))
SET @DEMO_PASS = '$2y$10$HvgPdmNUdRB7JvXING9l0eTR0aM1ETCjUJbiUXdI2PsPCLrIiROii';

-- Lay ID 5 vai tro tu schema goc
SET @role_admin = (SELECT id FROM roles WHERE code = 'ADMIN');
SET @role_qly   = (SELECT id FROM roles WHERE code = 'QLY');
SET @role_nv    = (SELECT id FROM roles WHERE code = 'NV');
SET @role_ncc   = (SELECT id FROM roles WHERE code = 'NCC');
SET @role_kh    = (SELECT id FROM roles WHERE code = 'KH');

-- ============================================================================
-- 1. TAI KHOAN 5 ACTOR, DIA CHI & NHA CUNG CAP
-- ============================================================================

INSERT INTO `users` (`role_id`, `full_name`, `email`, `phone`, `password_hash`, `status`) VALUES
  (@role_admin, 'Nguyễn Văn Admin',       'admin@pcstore.vn',       '0900000001', @DEMO_PASS, 'active'),
  (@role_qly,   'Trần Thị Quản Lý',       'qly@pcstore.vn',         '0900000002', @DEMO_PASS, 'active'),
  (@role_nv,    'Lê Minh Nhân Viên',      'nv1@pcstore.vn',         '0900000003', @DEMO_PASS, 'active'),
  (@role_nv,    'Phạm Thu Tư Vấn',        'nv2@pcstore.vn',         '0900000004', @DEMO_PASS, 'active'),
  (@role_ncc,   'Đại diện NCC Viết Sơn',  'ncc.vietson@pcstore.vn', '0900000005', @DEMO_PASS, 'active'),
  (@role_ncc,   'Đại diện NCC Thủy Linh', 'ncc.thuylinh@pcstore.vn','0900000006', @DEMO_PASS, 'active'),
  (@role_kh,    'Hoàng Quốc Bảo',         'kh1@pcstore.vn',         '0912345678', @DEMO_PASS, 'active'),
  (@role_kh,    'Đỗ Minh Anh',            'kh2@pcstore.vn',         '0987654321', @DEMO_PASS, 'active');

SET @u_admin = (SELECT id FROM users WHERE active_email = 'admin@pcstore.vn');
SET @u_qly   = (SELECT id FROM users WHERE active_email = 'qly@pcstore.vn');
SET @u_nv1   = (SELECT id FROM users WHERE active_email = 'nv1@pcstore.vn');
SET @u_nv2   = (SELECT id FROM users WHERE active_email = 'nv2@pcstore.vn');
SET @u_ncc1  = (SELECT id FROM users WHERE active_email = 'ncc.vietson@pcstore.vn');
SET @u_ncc2  = (SELECT id FROM users WHERE active_email = 'ncc.thuylinh@pcstore.vn');
SET @u_kh1   = (SELECT id FROM users WHERE active_email = 'kh1@pcstore.vn');
SET @u_kh2   = (SELECT id FROM users WHERE active_email = 'kh2@pcstore.vn');

INSERT INTO `user_addresses` (`user_id`, `receiver_name`, `receiver_phone`, `province`, `district`, `ward`, `street_address`, `is_default`) VALUES
  (@u_kh1, 'Hoàng Quốc Bảo', '0912345678', 'TP. Hồ Chí Minh', 'Quận 10', 'Phường 14', '268 Lý Thường Kiệt', 1),
  (@u_kh2, 'Đỗ Minh Anh',    '0987654321', 'TP. Hà Nội',      'Cầu Giấy', 'Dịch Vọng', '105 Trần Thái Tông', 1);

INSERT INTO `suppliers` (`user_id`, `code`, `company_name`, `contact_name`, `phone`, `email`, `address`, `tax_code`, `created_by`, `status`) VALUES
  (@u_ncc1, 'NCC-VIETSON',  'Công ty TNHH Phân Phối Linh Kiện Viết Sơn', 'Nguyễn Trọng Sơn', '02838331111', 'ncc.vietson@pcstore.vn',  '150 Ter Bùi Thị Xuân, Q.1, TP.HCM',  '0301234567', @u_qly, 'active'),
  (@u_ncc2, 'NCC-THUYLINH', 'Công ty CP Công Nghệ Thủy Linh',            'Lê Thanh Thủy',    '02435371525', 'ncc.thuylinh@pcstore.vn', '33 Thái Hà, Đống Đa, Hà Nội',        '0109876543', @u_qly, 'active');

SET @sup_vietson  = (SELECT id FROM suppliers WHERE code = 'NCC-VIETSON');
SET @sup_thuylinh = (SELECT id FROM suppliers WHERE code = 'NCC-THUYLINH');

-- ============================================================================
-- 2. DANH MUC (2 CAP, GAN COMPONENT_SLOT) & THUONG HIEU
-- ============================================================================

INSERT INTO `categories` (`parent_id`, `name`, `slug`, `component_slot`, `sort_order`, `is_active`) VALUES
  (NULL, 'PC Ráp Sẵn',              'pc-rap-san',   NULL,      1, 1),
  (NULL, 'Linh Kiện PC',            'linh-kien-pc', NULL,      2, 1),
  (NULL, 'Màn Hình Máy Tính',       'man-hinh',     'monitor', 3, 1),
  (NULL, 'Gaming Gear & Phụ Kiện',  'gaming-gear',  NULL,      4, 1);

SET @cat_pc_root   = (SELECT id FROM categories WHERE slug = 'pc-rap-san');
SET @cat_lk_root   = (SELECT id FROM categories WHERE slug = 'linh-kien-pc');
SET @cat_monitor   = (SELECT id FROM categories WHERE slug = 'man-hinh');
SET @cat_gear_root = (SELECT id FROM categories WHERE slug = 'gaming-gear');

INSERT INTO `categories` (`parent_id`, `name`, `slug`, `component_slot`, `sort_order`, `is_active`) VALUES
  (@cat_pc_root,   'PC Gaming',               'pc-gaming',   NULL,        1, 1),
  (@cat_pc_root,   'PC Đồ Họa - Làm Việc',    'pc-do-hoa',   NULL,        2, 1),
  (@cat_lk_root,   'CPU - Bộ vi xử lý',       'cpu',         'cpu',       1, 1),
  (@cat_lk_root,   'Mainboard - Bo mạch chủ', 'mainboard',   'mainboard', 2, 1),
  (@cat_lk_root,   'RAM - Bộ nhớ trong',      'ram',         'ram',       3, 1),
  (@cat_lk_root,   'VGA - Card màn hình',     'vga',         'vga',       4, 1),
  (@cat_lk_root,   'Ổ cứng SSD',              'ssd',         'ssd',       5, 1),
  (@cat_lk_root,   'PSU - Nguồn máy tính',    'psu',         'psu',       6, 1),
  (@cat_lk_root,   'Case - Vỏ máy tính',      'case',        'case',      7, 1),
  (@cat_lk_root,   'Tản nhiệt PC',            'tan-nhiet',   'cooler',    8, 1),
  (@cat_gear_root, 'Bàn phím cơ',             'ban-phim',    'keyboard',  1, 1),
  (@cat_gear_root, 'Chuột Gaming',            'chuot',       'mouse',     2, 1),
  (@cat_gear_root, 'Phụ kiện Gaming',         'phu-kien',    'other',     3, 1);

SET @cat_pc_gaming = (SELECT id FROM categories WHERE slug = 'pc-gaming');
SET @cat_cpu       = (SELECT id FROM categories WHERE slug = 'cpu');
SET @cat_main      = (SELECT id FROM categories WHERE slug = 'mainboard');
SET @cat_ram       = (SELECT id FROM categories WHERE slug = 'ram');
SET @cat_vga       = (SELECT id FROM categories WHERE slug = 'vga');
SET @cat_ssd       = (SELECT id FROM categories WHERE slug = 'ssd');
SET @cat_psu       = (SELECT id FROM categories WHERE slug = 'psu');
SET @cat_case      = (SELECT id FROM categories WHERE slug = 'case');
SET @cat_cooler    = (SELECT id FROM categories WHERE slug = 'tan-nhiet');
SET @cat_kb        = (SELECT id FROM categories WHERE slug = 'ban-phim');
SET @cat_mouse     = (SELECT id FROM categories WHERE slug = 'chuot');
SET @cat_acc       = (SELECT id FROM categories WHERE slug = 'phu-kien');

INSERT INTO `brands` (`name`, `slug`, `is_active`) VALUES
  ('Intel',           'intel',           1),
  ('AMD',             'amd',             1),
  ('ASUS',            'asus',            1),
  ('MSI',             'msi',             1),
  ('Gigabyte',        'gigabyte',        1),
  ('Kingston',        'kingston',        1),
  ('Corsair',         'corsair',         1),
  ('Samsung',         'samsung',         1),
  ('DeepCool',        'deepcool',        1),
  ('Logitech',        'logitech',        1),
  ('DareU',           'dareu',           1),
  ('PC Store Custom', 'pc-store-custom', 1);

SET @br_intel    = (SELECT id FROM brands WHERE slug = 'intel');
SET @br_amd      = (SELECT id FROM brands WHERE slug = 'amd');
SET @br_asus     = (SELECT id FROM brands WHERE slug = 'asus');
SET @br_msi      = (SELECT id FROM brands WHERE slug = 'msi');
SET @br_giga     = (SELECT id FROM brands WHERE slug = 'gigabyte');
SET @br_kingston = (SELECT id FROM brands WHERE slug = 'kingston');
SET @br_corsair  = (SELECT id FROM brands WHERE slug = 'corsair');
SET @br_samsung  = (SELECT id FROM brands WHERE slug = 'samsung');
SET @br_deepcool = (SELECT id FROM brands WHERE slug = 'deepcool');
SET @br_logitech = (SELECT id FROM brands WHERE slug = 'logitech');
SET @br_dareu    = (SELECT id FROM brands WHERE slug = 'dareu');
SET @br_custom   = (SELECT id FROM brands WHERE slug = 'pc-store-custom');

-- Gan thuoc tinh bat buoc / bo loc cho tung danh muc
SET @attr_socket          = (SELECT id FROM attributes WHERE code = 'socket');
SET @attr_sup_socket      = (SELECT id FROM attributes WHERE code = 'supported_socket');
SET @attr_ram_type        = (SELECT id FROM attributes WHERE code = 'ram_type');
SET @attr_ram_slots       = (SELECT id FROM attributes WHERE code = 'ram_slots');
SET @attr_ram_mod_kit     = (SELECT id FROM attributes WHERE code = 'ram_modules_per_kit');
SET @attr_ram_cap         = (SELECT id FROM attributes WHERE code = 'ram_capacity_gb');
SET @attr_ram_max         = (SELECT id FROM attributes WHERE code = 'ram_max_gb');
SET @attr_ram_speed       = (SELECT id FROM attributes WHERE code = 'ram_speed_mt_s');
SET @attr_form_factor     = (SELECT id FROM attributes WHERE code = 'form_factor');
SET @attr_sup_form_factor = (SELECT id FROM attributes WHERE code = 'supported_form_factor');
SET @attr_gpu_len         = (SELECT id FROM attributes WHERE code = 'gpu_length_mm');
SET @attr_gpu_max_len     = (SELECT id FROM attributes WHERE code = 'gpu_max_length_mm');
SET @attr_cooler_h        = (SELECT id FROM attributes WHERE code = 'cooler_height_mm');
SET @attr_cooler_max_h    = (SELECT id FROM attributes WHERE code = 'cooler_max_height_mm');
SET @attr_m2_slots        = (SELECT id FROM attributes WHERE code = 'm2_slots');
SET @attr_tdp             = (SELECT id FROM attributes WHERE code = 'tdp_watt');
SET @attr_psu_watt        = (SELECT id FROM attributes WHERE code = 'psu_wattage');
SET @attr_vram            = (SELECT id FROM attributes WHERE code = 'vram_gb');
SET @attr_stor_if         = (SELECT id FROM attributes WHERE code = 'storage_interface');
SET @attr_stor_cap        = (SELECT id FROM attributes WHERE code = 'storage_capacity_gb');
SET @attr_scr_size        = (SELECT id FROM attributes WHERE code = 'screen_size_inch');
SET @attr_res             = (SELECT id FROM attributes WHERE code = 'resolution');
SET @attr_hz              = (SELECT id FROM attributes WHERE code = 'refresh_rate_hz');
SET @attr_panel           = (SELECT id FROM attributes WHERE code = 'panel_type');
SET @attr_conn            = (SELECT id FROM attributes WHERE code = 'connection_type');

-- Bo sung thuoc tinh M.2 cho Build PC de khop kiem tra tuong thich khong bi canh bao gia (BUG-08)
INSERT IGNORE INTO `attributes` (`code`, `name`, `unit`, `data_type`, `is_multi_value`, `is_filterable`, `is_highlight`, `is_compatibility_key`) VALUES
  ('m2_interface',      'Giao tiếp khe M.2',       NULL, 'text', 1, 0, 0, 1),
  ('m2_lengths',        'Chiều dài M.2 hỗ trợ',    'mm', 'text', 1, 0, 0, 1),
  ('m2_lane_sharing',   'Chia sẻ lane PCIe / SATA',NULL, 'text', 0, 0, 0, 1),
  ('storage_length_mm', 'Chuẩn chiều dài ổ M.2',   NULL, 'text', 0, 0, 0, 1);
SET @attr_m2_if   = (SELECT id FROM attributes WHERE code = 'm2_interface');
SET @attr_m2_len  = (SELECT id FROM attributes WHERE code = 'm2_lengths');
SET @attr_m2_lane = (SELECT id FROM attributes WHERE code = 'm2_lane_sharing');
SET @attr_stor_len= (SELECT id FROM attributes WHERE code = 'storage_length_mm');

INSERT INTO `category_attributes` (`category_id`, `attribute_id`, `is_required`, `sort_order`) VALUES
  (@cat_cpu,     @attr_socket,          1, 1),
  (@cat_cpu,     @attr_tdp,             1, 2),
  (@cat_main,    @attr_socket,          1, 1),
  (@cat_main,    @attr_ram_type,        1, 2),
  (@cat_main,    @attr_ram_slots,       1, 3),
  (@cat_main,    @attr_ram_max,         1, 4),
  (@cat_main,    @attr_form_factor,     1, 5),
  (@cat_main,    @attr_m2_slots,        1, 6),
  (@cat_main,    @attr_m2_if,           0, 7),
  (@cat_main,    @attr_m2_len,          0, 8),
  (@cat_main,    @attr_m2_lane,         0, 9),
  (@cat_ram,     @attr_ram_type,        1, 1),
  (@cat_ram,     @attr_ram_mod_kit,     1, 2),
  (@cat_ram,     @attr_ram_cap,         1, 3),
  (@cat_ram,     @attr_ram_speed,       1, 4),
  (@cat_vga,     @attr_vram,            1, 1),
  (@cat_vga,     @attr_tdp,             1, 2),
  (@cat_vga,     @attr_gpu_len,         1, 3),
  (@cat_ssd,     @attr_stor_if,         1, 1),
  (@cat_ssd,     @attr_stor_cap,        1, 2),
  (@cat_ssd,     @attr_stor_len,        0, 3),
  (@cat_psu,     @attr_psu_watt,        1, 1),
  (@cat_case,    @attr_sup_form_factor, 1, 1),
  (@cat_case,    @attr_gpu_max_len,     1, 2),
  (@cat_case,    @attr_cooler_max_h,    1, 3),
  (@cat_cooler,  @attr_sup_socket,      1, 1),
  (@cat_cooler,  @attr_cooler_h,        1, 2),
  (@cat_monitor, @attr_scr_size,        1, 1),
  (@cat_monitor, @attr_res,             1, 2),
  (@cat_monitor, @attr_hz,              1, 3),
  (@cat_monitor, @attr_panel,           1, 4),
  (@cat_kb,      @attr_conn,            1, 1),
  (@cat_mouse,   @attr_conn,            1, 1);

-- ============================================================================
-- 3. SAN PHAM, BIEN THE (SKU), ANH & THONG SO KY THUAT (EAV)
-- Luu y: stock_quantity se khop 100% voi tong nhap - tong xuat/giu o phan duoi
-- ============================================================================

INSERT INTO `products` (`category_id`, `brand_id`, `product_type`, `name`, `slug`, `short_description`, `warranty_months`, `has_serial`, `created_by`, `is_featured`, `is_active`) VALUES
  (@cat_cpu,       @br_intel,    'component',   'CPU Intel Core i5-14400F (10 Nhân 16 Luồng, LGA 1700)',    'cpu-intel-core-i5-14400f',        'CPU quốc dân cho PC Gaming tầm trung.',               36, 1, @u_qly, 1, 1),
  (@cat_cpu,       @br_amd,      'component',   'CPU AMD Ryzen 7 7800X3D (8 Nhân 16 Luồng, AM5)',           'cpu-amd-ryzen-7-7800x3d',         'CPU gaming 3D V-Cache hiệu năng cao chuẩn AM5.',      36, 1, @u_qly, 1, 1),
  (@cat_main,      @br_asus,     'component',   'Mainboard ASUS PRIME B760M-A DDR4 (LGA 1700, mATX)',       'mainboard-asus-prime-b760m-a-d4', 'Bo mạch chủ B760M DDR4 ổn định, 2 khe M.2.',          36, 1, @u_qly, 0, 1),
  (@cat_main,      @br_msi,      'component',   'Mainboard MSI PRO B650-S WIFI DDR5 (AM5, ATX)',            'mainboard-msi-pro-b650-s-wifi',   'Bo mạch chủ ATX chuẩn AM5 hỗ trợ DDR5 và Wi-Fi 6E.',  36, 1, @u_qly, 0, 1),
  (@cat_ram,       @br_kingston, 'component',   'RAM Kingston Fury Beast 16GB (2x8GB) DDR4 3200MHz',        'ram-kingston-fury-16gb-ddr4',     'Kit 2 thanh DDR4 3200MHz tối ưu dual-channel.',       36, 1, @u_qly, 0, 1),
  (@cat_ram,       @br_corsair,  'component',   'RAM Corsair Vengeance 32GB (2x16GB) DDR5 6000MHz',         'ram-corsair-vengeance-32gb-ddr5', 'Kit 2 thanh DDR5 6000MHz hỗ trợ XMP/EXPO.',           36, 1, @u_qly, 0, 1),
  (@cat_vga,       @br_msi,      'component',   'VGA MSI GeForce RTX 5060 Ti 8GB SHADOW 2X OC',             'vga-msi-rtx-5060-ti-8gb-shadow',  'Card đồ họa RTX 5060 Ti 8GB nhỏ gọn 2 fan.',          36, 1, @u_qly, 1, 1),
  (@cat_vga,       @br_asus,     'component',   'VGA ASUS ROG Astral GeForce RTX 5080 16GB OC',             'vga-asus-rog-rtx-5080-16gb',      'Card đồ họa cao cấp 3 fan, chiều dài 358mm.',         36, 1, @u_qly, 1, 1),
  (@cat_ssd,       @br_samsung,  'component',   'Ổ cứng SSD Samsung 990 PRO PCIe Gen 4.0 x4 NVMe M.2',      'ssd-samsung-990-pro-nvme',        'SSD NVMe tốc độ cao, có bản 500GB và 1TB.',           60, 1, @u_qly, 0, 1),
  (@cat_psu,       @br_corsair,  'component',   'Nguồn máy tính Corsair CX650 650W (80 Plus Bronze)',       'psu-corsair-cx650-650w',          'Nguồn 650W phù hợp cấu hình tầm trung.',              60, 1, @u_qly, 0, 1),
  (@cat_psu,       @br_msi,      'component',   'Nguồn máy tính MSI MAG A850GL PCIe 5.1 850W Gold',         'psu-msi-mag-a850gl-850w',         'Nguồn Full Modular 850W 80 Plus Gold chuẩn ATX 3.1.', 60, 1, @u_qly, 0, 1),
  (@cat_case,      @br_deepcool, 'component',   'Vỏ Case DeepCool CH370 mATX (Kèm giá đỡ VGA)',             'case-deepcool-ch370-matx',        'Case mATX gọn gàng, hỗ trợ VGA tối đa 320mm.',        12, 1, @u_qly, 0, 1),
  (@cat_case,      @br_msi,      'component',   'Vỏ Case MSI MPG VELOX 100P Airflow ATX',                   'case-msi-mpg-velox-100p',         'Case Mid-Tower rộng rãi, hỗ trợ Main ATX & VGA 380mm.',12, 1, @u_qly, 0, 1),
  (@cat_cooler,    @br_deepcool, 'component',   'Tản nhiệt khí CPU DeepCool AK400 Digital Black',           'cooler-deepcool-ak400-digital',   'Tản khí 4 ống đồng, màn hình hiển thị nhiệt độ.',     24, 1, @u_qly, 0, 1),
  (@cat_cooler,    @br_deepcool, 'component',   'Tản nhiệt khí CPU DeepCool Assassin IV (Cao 170mm)',       'cooler-deepcool-assassin-iv',     'Tản khí tháp đôi cao cấp cho CPU TDP lớn.',           24, 1, @u_qly, 0, 1),
  (@cat_monitor,   @br_giga,     'gear',        'Màn hình Gaming Gigabyte GS25F2 24.5" IPS FHD 200Hz 1ms',  'man-hinh-gigabyte-gs25f2-200hz',  'Màn hình eSports 200Hz tấm nền Super Speed IPS.',     36, 1, @u_qly, 1, 1),
  (@cat_kb,        @br_dareu,    'gear',        'Bàn phím cơ DareU EK104 RGB PBT',                          'ban-phim-co-dareu-ek104',         'Bàn phím cơ fullsize keycap PBT bền bỉ.',             24, 1, @u_qly, 0, 1),
  (@cat_mouse,     @br_logitech, 'gear',        'Chuột Gaming không dây Logitech G304 Lightspeed',          'chuot-logitech-g304-lightspeed',  'Cảm biến HERO 12K, kết nối không dây 2.4GHz 1ms.',    24, 1, @u_qly, 1, 1),
  (@cat_acc,       @br_dareu,    'accessory',   'Lót chuột Gaming XXL chống trượt 900x400mm',               'lot-chuot-gaming-xxl-900x400',    'Phụ kiện không serial (test xuất theo lô NCC).',       6, 0, @u_qly, 0, 1),
  (@cat_pc_gaming, @br_custom,   'prebuilt_pc', 'Bộ PC Gaming Core i5-14400F / VGA RTX 5060 Ti 8GB',        'pc-gaming-i5-14400f-rtx-5060ti',  'PC ráp sẵn tối ưu gaming Full HD & 2K. Bảo hành theo từng linh kiện.', 0, 0, @u_qly, 1, 1);

SET @p_i5       = (SELECT id FROM products WHERE slug = 'cpu-intel-core-i5-14400f');
SET @p_r7       = (SELECT id FROM products WHERE slug = 'cpu-amd-ryzen-7-7800x3d');
SET @p_b760m    = (SELECT id FROM products WHERE slug = 'mainboard-asus-prime-b760m-a-d4');
SET @p_b650     = (SELECT id FROM products WHERE slug = 'mainboard-msi-pro-b650-s-wifi');
SET @p_ram_d4   = (SELECT id FROM products WHERE slug = 'ram-kingston-fury-16gb-ddr4');
SET @p_ram_d5   = (SELECT id FROM products WHERE slug = 'ram-corsair-vengeance-32gb-ddr5');
SET @p_5060ti   = (SELECT id FROM products WHERE slug = 'vga-msi-rtx-5060-ti-8gb-shadow');
SET @p_5080     = (SELECT id FROM products WHERE slug = 'vga-asus-rog-rtx-5080-16gb');
SET @p_ssd990   = (SELECT id FROM products WHERE slug = 'ssd-samsung-990-pro-nvme');
SET @p_psu650   = (SELECT id FROM products WHERE slug = 'psu-corsair-cx650-650w');
SET @p_psu850   = (SELECT id FROM products WHERE slug = 'psu-msi-mag-a850gl-850w');
SET @p_ch370    = (SELECT id FROM products WHERE slug = 'case-deepcool-ch370-matx');
SET @p_velox    = (SELECT id FROM products WHERE slug = 'case-msi-mpg-velox-100p');
SET @p_ak400    = (SELECT id FROM products WHERE slug = 'cooler-deepcool-ak400-digital');
SET @p_assassin = (SELECT id FROM products WHERE slug = 'cooler-deepcool-assassin-iv');
SET @p_mon200   = (SELECT id FROM products WHERE slug = 'man-hinh-gigabyte-gs25f2-200hz');
SET @p_kb104    = (SELECT id FROM products WHERE slug = 'ban-phim-co-dareu-ek104');
SET @p_g304     = (SELECT id FROM products WHERE slug = 'chuot-logitech-g304-lightspeed');
SET @p_pad      = (SELECT id FROM products WHERE slug = 'lot-chuot-gaming-xxl-900x400');
SET @p_pc1      = (SELECT id FROM products WHERE slug = 'pc-gaming-i5-14400f-rtx-5060ti');

INSERT INTO `product_variants` (`product_id`, `sku`, `variant_name`, `price`, `sale_price`, `cost_price`, `stock_quantity`, `image_url`, `is_default`, `is_active`) VALUES
  (@p_i5,       'CPU-I5-14400F-TRAY', 'Bản Tray (Không Fan)',   4590000.00, NULL,        3800000.00, 2, 'assets/images/products/cpu-intel-core-i5-14400f.png',            1, 1),
  (@p_i5,       'CPU-I5-14400F-BOX',  'Bản Box Chính Hãng',     4990000.00, NULL,        4200000.00, 2, 'assets/images/products/cpu-intel-core-i5-14400f.png',            0, 1),
  (@p_r7,       'CPU-R7-7800X3D-BOX', 'Bản Box Chính Hãng',    11490000.00, NULL,        9800000.00, 2, 'assets/images/products/cpu-amd-ryzen-7-7800x3d.png',             1, 1),
  (@p_b760m,    'MAIN-B760M-D4',      'Mặc định',               3190000.00, NULL,        2600000.00, 2, 'assets/images/products/mainboard-asus-prime-b760m-a-d4.png',     1, 1),
  (@p_b650,     'MAIN-B650-ATX',      'Mặc định',               4490000.00, NULL,        3700000.00, 2, 'assets/images/products/mainboard-msi-pro-b650-s-wifi.webp',      1, 1),
  (@p_ram_d4,   'RAM-KF-16G-D4',      'Kit 16GB (2x8GB) Đen',   1190000.00, NULL,         900000.00, 4, 'assets/images/products/ram-kingston-fury-16gb-ddr4.jpg',         1, 1),
  (@p_ram_d5,   'RAM-CV-32G-D5',      'Kit 32GB (2x16GB) Đen',  3290000.00, NULL,        2600000.00, 2, 'assets/images/products/ram-corsair-vengeance-32gb-ddr5.png',     1, 1),
  (@p_5060ti,   'VGA-5060TI-8G',      'Mặc định',              12990000.00, 12490000.00,10500000.00, 2, 'assets/images/products/vga-msi-rtx-5060-ti-8gb-shadow.png',      1, 1),
  (@p_5080,     'VGA-5080-16G',       'Mặc định',              38990000.00, NULL,       33000000.00, 1, 'assets/images/products/vga-asus-rog-rtx-5080-16gb.png',          1, 1),
  (@p_ssd990,   'SSD-990PRO-500G',    '500GB NVMe Gen 4',       1790000.00, NULL,        1350000.00, 2, 'assets/images/products/ssd-samsung-990-pro-nvme.png',            1, 1),
  (@p_ssd990,   'SSD-990PRO-1TB',     '1TB NVMe Gen 4',         2790000.00, NULL,        2150000.00, 2, 'assets/images/products/ssd-samsung-990-pro-nvme.png',            0, 1),
  (@p_psu650,   'PSU-CX650',          'Mặc định',               1490000.00, NULL,        1150000.00, 2, 'assets/images/products/psu-corsair-cx650-650w.png',              1, 1),
  (@p_psu850,   'PSU-A850GL',         'Mặc định',               2990000.00, NULL,        2350000.00, 2, 'assets/images/products/psu-msi-mag-a850gl-850w.png',             1, 1),
  (@p_ch370,    'CASE-CH370-BLK',     'Màu Đen',                1390000.00, NULL,        1050000.00, 2, 'assets/images/products/case-deepcool-ch370-matx-black.webp',     1, 1),
  (@p_ch370,    'CASE-CH370-WHT',     'Màu Trắng',              1450000.00, NULL,        1100000.00, 2, 'assets/images/products/case-deepcool-ch370-matx-white.webp',     0, 1),
  (@p_velox,    'CASE-VELOX-BLK',     'Màu Đen',                2590000.00, NULL,        2000000.00, 2, 'assets/images/products/case-msi-mpg-velox-100p.png',             1, 1),
  (@p_ak400,    'COOLER-AK400-BLK',   'Màu Đen Digital',         890000.00, NULL,         650000.00, 2, 'assets/images/products/cooler-deepcool-ak400-digital.png',       1, 1),
  (@p_assassin, 'COOLER-ASSASSIN4',   'Màu Đen',                2290000.00, NULL,        1800000.00, 2, 'assets/images/products/cooler-deepcool-assassin-iv.webp',        1, 1),
  (@p_mon200,   'MON-GS25F2',         '24.5 inch FHD 200Hz',    2990000.00,  2690000.00, 2100000.00, 2, 'assets/images/products/man-hinh-gigabyte-gs25f2-200hz.jpg',      1, 1),
  (@p_kb104,    'KB-EK104-RED',       'Đen / Red Switch',        890000.00, NULL,         600000.00, 3, 'assets/images/products/ban-phim-co-dareu-ek104-black.png',       1, 1),
  (@p_kb104,    'KB-EK104-BRN',       'Trắng / Brown Switch',    920000.00, NULL,         620000.00, 2, 'assets/images/products/ban-phim-co-dareu-ek104-white.png',       0, 1),
  (@p_g304,     'MS-G304-BLK',        'Màu Đen',                 990000.00,   790000.00,  550000.00, 5, 'assets/images/products/chuot-logitech-g304-lightspeed-black.png',1, 1),
  (@p_g304,     'MS-G304-WHT',        'Màu Trắng',               990000.00,   790000.00,  550000.00, 2, 'assets/images/products/chuot-logitech-g304-lightspeed-white.jpg',0, 1),
  (@p_pad,      'ACC-PAD-XXL-BLK',    'Đen 900x400mm',           190000.00, NULL,          90000.00, 2, 'assets/images/products/lot-chuot-gaming-xxl-900x400.png',        1, 1),
  (@p_pc1,      'PC-NCPC-14400F-16G', 'Tiêu chuẩn (RAM 16GB / SSD 500GB)', 26520000.00, 24990000.00, 0.00, 0, 'assets/images/products/pc-gaming-i5-14400f-rtx-5060ti.png', 1, 1),
  (@p_pc1,      'PC-NCPC-14400F-32G', 'Nâng cấp (RAM 32GB / SSD 1TB)',     28710000.00, 26990000.00, 0.00, 0, 'assets/images/products/pc-gaming-i5-14400f-rtx-5060ti.png', 0, 1);

SET @v_i5_tray  = (SELECT id FROM product_variants WHERE sku = 'CPU-I5-14400F-TRAY');
SET @v_i5_box   = (SELECT id FROM product_variants WHERE sku = 'CPU-I5-14400F-BOX');
SET @v_r7       = (SELECT id FROM product_variants WHERE sku = 'CPU-R7-7800X3D-BOX');
SET @v_b760m    = (SELECT id FROM product_variants WHERE sku = 'MAIN-B760M-D4');
SET @v_b650     = (SELECT id FROM product_variants WHERE sku = 'MAIN-B650-ATX');
SET @v_ram_d4   = (SELECT id FROM product_variants WHERE sku = 'RAM-KF-16G-D4');
SET @v_ram_d5   = (SELECT id FROM product_variants WHERE sku = 'RAM-CV-32G-D5');
SET @v_5060ti   = (SELECT id FROM product_variants WHERE sku = 'VGA-5060TI-8G');
SET @v_5080     = (SELECT id FROM product_variants WHERE sku = 'VGA-5080-16G');
SET @v_ssd500   = (SELECT id FROM product_variants WHERE sku = 'SSD-990PRO-500G');
SET @v_ssd1tb   = (SELECT id FROM product_variants WHERE sku = 'SSD-990PRO-1TB');
SET @v_psu650   = (SELECT id FROM product_variants WHERE sku = 'PSU-CX650');
SET @v_psu850   = (SELECT id FROM product_variants WHERE sku = 'PSU-A850GL');
SET @v_ch370_b  = (SELECT id FROM product_variants WHERE sku = 'CASE-CH370-BLK');
SET @v_ch370_w  = (SELECT id FROM product_variants WHERE sku = 'CASE-CH370-WHT');
SET @v_velox    = (SELECT id FROM product_variants WHERE sku = 'CASE-VELOX-BLK');
SET @v_ak400    = (SELECT id FROM product_variants WHERE sku = 'COOLER-AK400-BLK');
SET @v_assassin = (SELECT id FROM product_variants WHERE sku = 'COOLER-ASSASSIN4');
SET @v_mon200   = (SELECT id FROM product_variants WHERE sku = 'MON-GS25F2');
SET @v_kb_red   = (SELECT id FROM product_variants WHERE sku = 'KB-EK104-RED');
SET @v_kb_brn   = (SELECT id FROM product_variants WHERE sku = 'KB-EK104-BRN');
SET @v_g304_b   = (SELECT id FROM product_variants WHERE sku = 'MS-G304-BLK');
SET @v_g304_w   = (SELECT id FROM product_variants WHERE sku = 'MS-G304-WHT');
SET @v_pad      = (SELECT id FROM product_variants WHERE sku = 'ACC-PAD-XXL-BLK');
SET @v_pc1_16g  = (SELECT id FROM product_variants WHERE sku = 'PC-NCPC-14400F-16G');
SET @v_pc1_32g  = (SELECT id FROM product_variants WHERE sku = 'PC-NCPC-14400F-32G');

-- Anh dai dien (thumbnail) va thu vien anh (gallery) cho tung san pham & bien the mau sac
INSERT INTO `product_images` (`product_id`, `variant_id`, `image_url`, `is_thumbnail`, `sort_order`) VALUES
  (@p_i5,       NULL,       'assets/images/products/cpu-intel-core-i5-14400f.png',             1, 1),
  (@p_r7,       NULL,       'assets/images/products/cpu-amd-ryzen-7-7800x3d.png',              1, 1),
  (@p_b760m,    NULL,       'assets/images/products/mainboard-asus-prime-b760m-a-d4.png',      1, 1),
  (@p_b650,     NULL,       'assets/images/products/mainboard-msi-pro-b650-s-wifi.webp',       1, 1),
  (@p_ram_d4,   NULL,       'assets/images/products/ram-kingston-fury-16gb-ddr4.jpg',          1, 1),
  (@p_ram_d5,   NULL,       'assets/images/products/ram-corsair-vengeance-32gb-ddr5.png',      1, 1),
  (@p_ram_d5,   NULL,       'assets/images/extra/ram-corsair-ddr5-white.png',                  0, 2),
  (@p_5060ti,   NULL,       'assets/images/products/vga-msi-rtx-5060-ti-8gb-shadow.png',       1, 1),
  (@p_5080,     NULL,       'assets/images/products/vga-asus-rog-rtx-5080-16gb.png',           1, 1),
  (@p_5080,     NULL,       'assets/images/extra/vga-asus-prime-rtx5080.png',                  0, 2),
  (@p_ssd990,   NULL,       'assets/images/products/ssd-samsung-990-pro-nvme.png',             1, 1),
  (@p_psu650,   NULL,       'assets/images/products/psu-corsair-cx650-650w.png',               1, 1),
  (@p_psu850,   NULL,       'assets/images/products/psu-msi-mag-a850gl-850w.png',              1, 1),
  (@p_ch370,    @v_ch370_b, 'assets/images/products/case-deepcool-ch370-matx-black.webp',      1, 1),
  (@p_ch370,    @v_ch370_w, 'assets/images/products/case-deepcool-ch370-matx-white.webp',      0, 2),
  (@p_velox,    NULL,       'assets/images/products/case-msi-mpg-velox-100p.png',              1, 1),
  (@p_ak400,    NULL,       'assets/images/products/cooler-deepcool-ak400-digital.png',        1, 1),
  (@p_assassin, NULL,       'assets/images/products/cooler-deepcool-assassin-iv.webp',         1, 1),
  (@p_mon200,   NULL,       'assets/images/products/man-hinh-gigabyte-gs25f2-200hz.jpg',       1, 1),
  (@p_kb104,    @v_kb_red,  'assets/images/products/ban-phim-co-dareu-ek104-black.png',        1, 1),
  (@p_kb104,    @v_kb_brn,  'assets/images/products/ban-phim-co-dareu-ek104-white.png',        0, 2),
  (@p_g304,     @v_g304_b,  'assets/images/products/chuot-logitech-g304-lightspeed-black.png', 1, 1),
  (@p_g304,     @v_g304_w,  'assets/images/products/chuot-logitech-g304-lightspeed-white.jpg', 0, 2),
  (@p_pad,      NULL,       'assets/images/products/lot-chuot-gaming-xxl-900x400.png',         1, 1),
  (@p_pad,      NULL,       'assets/images/extra/mousepad-akko-xxl.png',                       0, 2),
  (@p_pc1,      NULL,       'assets/images/products/pc-gaming-i5-14400f-rtx-5060ti.png',       1, 1),
  (@p_pc1,      NULL,       'assets/images/extra/pc-gaming-msi-dragon.png',                    0, 2),
  (@p_pc1,      NULL,       'assets/images/extra/pc-gaming-asus-btf.png',                      0, 3);

-- Cau thanh 2 bien the PC rap san (pc_prebuilt_items gan theo SKU cha)
INSERT INTO `pc_prebuilt_items` (`prebuilt_variant_id`, `component_variant_id`, `slot_type`, `quantity`, `sort_order`) VALUES
  -- Ban Tieu chuan: 16GB RAM (1 kit) + SSD 500GB
  (@v_pc1_16g, @v_i5_tray, 'cpu',       1, 1),
  (@v_pc1_16g, @v_b760m,   'mainboard', 1, 2),
  (@v_pc1_16g, @v_ram_d4,  'ram',       1, 3),
  (@v_pc1_16g, @v_5060ti,  'vga',       1, 4),
  (@v_pc1_16g, @v_ssd500,  'ssd',       1, 5),
  (@v_pc1_16g, @v_psu650,  'psu',       1, 6),
  (@v_pc1_16g, @v_ch370_b, 'case',      1, 7),
  (@v_pc1_16g, @v_ak400,   'cooler',    1, 8),
  -- Ban Nang cap: 32GB RAM (2 kit) + SSD 1TB
  (@v_pc1_32g, @v_i5_tray, 'cpu',       1, 1),
  (@v_pc1_32g, @v_b760m,   'mainboard', 1, 2),
  (@v_pc1_32g, @v_ram_d4,  'ram',       2, 3),
  (@v_pc1_32g, @v_5060ti,  'vga',       1, 4),
  (@v_pc1_32g, @v_ssd1tb,  'ssd',       1, 5),
  (@v_pc1_32g, @v_psu650,  'psu',       1, 6),
  (@v_pc1_32g, @v_ch370_b, 'case',      1, 7),
  (@v_pc1_32g, @v_ak400,   'cooler',    1, 8);

-- Thong so ky thuat (EAV) day du de test Loc + Build PC (Xanh / Do / Vang)
INSERT INTO `product_attributes` (`product_id`, `variant_id`, `attribute_id`, `value_text`, `value_number`) VALUES
  -- CPU
  (@p_i5, NULL, @attr_socket, 'LGA 1700', NULL),
  (@p_i5, NULL, @attr_tdp,    '65',       65.00),
  (@p_r7, NULL, @attr_socket, 'AM5',      NULL),
  (@p_r7, NULL, @attr_tdp,    '120',      120.00),
  -- Mainboard
  (@p_b760m, NULL, @attr_socket,      'LGA 1700', NULL),
  (@p_b760m, NULL, @attr_ram_type,    'DDR4',     NULL),
  (@p_b760m, NULL, @attr_ram_slots,   '4',        4.00),
  (@p_b760m, NULL, @attr_ram_max,     '128',      128.00),
  (@p_b760m, NULL, @attr_form_factor, 'mATX',     NULL),
  (@p_b760m, NULL, @attr_m2_slots,    '2',        2.00),
  (@p_b760m, NULL, @attr_m2_if,       'PCIe 4.0 x4 NVMe', NULL),
  (@p_b760m, NULL, @attr_m2_len,      '2280',     NULL),
  (@p_b760m, NULL, @attr_m2_lane,     'Độc lập (không chia sẻ lane)', NULL),
  (@p_b650,  NULL, @attr_socket,      'AM5',      NULL),
  (@p_b650,  NULL, @attr_ram_type,    'DDR5',     NULL),
  (@p_b650,  NULL, @attr_ram_slots,   '4',        4.00),
  (@p_b650,  NULL, @attr_ram_max,     '192',      192.00),
  (@p_b650,  NULL, @attr_form_factor, 'ATX',      NULL),
  (@p_b650,  NULL, @attr_m2_slots,    '2',        2.00),
  (@p_b650,  NULL, @attr_m2_if,       'PCIe 4.0 x4 NVMe', NULL),
  (@p_b650,  NULL, @attr_m2_len,      '2280',     NULL),
  (@p_b650,  NULL, @attr_m2_lane,     'Độc lập (không chia sẻ lane)', NULL),
  -- RAM
  (@p_ram_d4, NULL, @attr_ram_type,    'DDR4', NULL),
  (@p_ram_d4, NULL, @attr_ram_mod_kit, '2',    2.00),
  (@p_ram_d4, NULL, @attr_ram_cap,     '16',   16.00),
  (@p_ram_d4, NULL, @attr_ram_speed,   '3200', 3200.00),
  (@p_ram_d5, NULL, @attr_ram_type,    'DDR5', NULL),
  (@p_ram_d5, NULL, @attr_ram_mod_kit, '2',    2.00),
  (@p_ram_d5, NULL, @attr_ram_cap,     '32',   32.00),
  (@p_ram_d5, NULL, @attr_ram_speed,   '6000', 6000.00),
  -- VGA
  (@p_5060ti, NULL, @attr_vram,    '8',   8.00),
  (@p_5060ti, NULL, @attr_tdp,     '180', 180.00),
  (@p_5060ti, NULL, @attr_gpu_len, '247', 247.00),
  (@p_5080,   NULL, @attr_vram,    '16',  16.00),
  (@p_5080,   NULL, @attr_tdp,     '360', 360.00),
  (@p_5080,   NULL, @attr_gpu_len, '358', 358.00),
  -- SSD (demo variant-level attribute cho dung luong 500GB vs 1000GB)
  (@p_ssd990, NULL,      @attr_stor_if,  'M.2 NVMe', NULL),
  (@p_ssd990, NULL,      @attr_stor_len, '2280',     NULL),
  (@p_ssd990, @v_ssd500, @attr_stor_cap, '500',      500.00),
  (@p_ssd990, @v_ssd1tb, @attr_stor_cap, '1000',     1000.00),
  -- PSU
  (@p_psu650, NULL, @attr_psu_watt, '650', 650.00),
  (@p_psu850, NULL, @attr_psu_watt, '850', 850.00),
  -- Case (demo thuoc tinh da tri supported_form_factor)
  (@p_ch370, NULL, @attr_sup_form_factor, 'mATX', NULL),
  (@p_ch370, NULL, @attr_sup_form_factor, 'ITX',  NULL),
  (@p_ch370, NULL, @attr_gpu_max_len,     '320',  320.00),
  (@p_ch370, NULL, @attr_cooler_max_h,    '165',  165.00),
  (@p_velox, NULL, @attr_sup_form_factor, 'ATX',  NULL),
  (@p_velox, NULL, @attr_sup_form_factor, 'mATX', NULL),
  (@p_velox, NULL, @attr_sup_form_factor, 'ITX',  NULL),
  (@p_velox, NULL, @attr_gpu_max_len,     '380',  380.00),
  (@p_velox, NULL, @attr_cooler_max_h,    '175',  175.00),
  -- Cooler (demo thuoc tinh da tri supported_socket)
  (@p_ak400,    NULL, @attr_sup_socket, 'LGA 1700', NULL),
  (@p_ak400,    NULL, @attr_sup_socket, 'AM4',      NULL),
  (@p_ak400,    NULL, @attr_sup_socket, 'AM5',      NULL),
  (@p_ak400,    NULL, @attr_cooler_h,   '156',      156.00),
  (@p_assassin, NULL, @attr_sup_socket, 'LGA 1700', NULL),
  (@p_assassin, NULL, @attr_sup_socket, 'AM4',      NULL),
  (@p_assassin, NULL, @attr_sup_socket, 'AM5',      NULL),
  (@p_assassin, NULL, @attr_cooler_h,   '170',      170.00),
  -- Monitor & Gear
  (@p_mon200, NULL, @attr_scr_size, '24.5',           24.50),
  (@p_mon200, NULL, @attr_res,      '1920x1080 (FHD)',NULL),
  (@p_mon200, NULL, @attr_hz,       '200',            200.00),
  (@p_mon200, NULL, @attr_panel,    'IPS',            NULL),
  (@p_kb104,  NULL, @attr_conn,     'Có dây USB-C',   NULL),
  (@p_g304,   NULL, @attr_conn,     'Wireless 2.4GHz',NULL);

-- ============================================================================
-- 4. PHIEU NHAP KHO TU 2 NCC, SERIAL & SO CHI NHAP HANG
-- ============================================================================

-- Phieu nhap #1 (NCC Viet Son): Tong = 113,740,000d
INSERT INTO `inventory_receipts` (`receipt_code`, `receipt_type`, `reason`, `supplier_id`, `created_by`, `total_amount`, `note`, `receipt_date`) VALUES
  ('PN-20261201-001', 'import', 'supplier_import', @sup_vietson, @u_qly, 113740000.00, 'Nhập lô linh kiện Intel / ASUS / MSI / Kingston / Samsung đầu tháng 12', '2026-12-01 08:30:00');
SET @pn1 = LAST_INSERT_ID();

INSERT INTO `inventory_receipt_items` (`receipt_id`, `variant_id`, `quantity`, `unit_cost`, `line_total`) VALUES
  (@pn1, @v_i5_tray, 3,  3800000.00, 11400000.00),
  (@pn1, @v_i5_box,  2,  4200000.00,  8400000.00),
  (@pn1, @v_b760m,   3,  2600000.00,  7800000.00),
  (@pn1, @v_ram_d4,  5,   900000.00,  4500000.00),
  (@pn1, @v_5060ti,  3, 10500000.00, 31500000.00),
  (@pn1, @v_5080,    1, 33000000.00, 33000000.00),
  (@pn1, @v_ssd500,  3,  1350000.00,  4050000.00),
  (@pn1, @v_ssd1tb,  2,  2150000.00,  4300000.00),
  (@pn1, @v_psu850,  2,  2350000.00,  4700000.00),
  (@pn1, @v_velox,   2,  2000000.00,  4000000.00),
  (@pn1, @v_pad,     1,    90000.00,    90000.00);

-- Phieu nhap #2 (NCC Thuy Linh): Tong = 60,470,000d
INSERT INTO `inventory_receipts` (`receipt_code`, `receipt_type`, `reason`, `supplier_id`, `created_by`, `total_amount`, `note`, `receipt_date`) VALUES
  ('PN-20261201-002', 'import', 'supplier_import', @sup_thuylinh, @u_qly, 60470000.00, 'Nhập lô AMD / Corsair / DeepCool / Gigabyte / Gear', '2026-12-01 09:15:00');
SET @pn2 = LAST_INSERT_ID();

INSERT INTO `inventory_receipt_items` (`receipt_id`, `variant_id`, `quantity`, `unit_cost`, `line_total`) VALUES
  (@pn2, @v_r7,       2, 9800000.00, 19600000.00),
  (@pn2, @v_b650,     2, 3700000.00,  7400000.00),
  (@pn2, @v_ram_d5,   2, 2600000.00,  5200000.00),
  (@pn2, @v_psu650,   3, 1150000.00,  3450000.00),
  (@pn2, @v_ch370_b,  3, 1050000.00,  3150000.00),
  (@pn2, @v_ch370_w,  2, 1100000.00,  2200000.00),
  (@pn2, @v_ak400,    3,  650000.00,  1950000.00),
  (@pn2, @v_assassin, 2, 1800000.00,  3600000.00),
  (@pn2, @v_mon200,   3, 2100000.00,  6300000.00),
  (@pn2, @v_kb_red,   3,  600000.00,  1800000.00),
  (@pn2, @v_kb_brn,   2,  620000.00,  1240000.00),
  (@pn2, @v_g304_b,   5,  550000.00,  2750000.00),
  (@pn2, @v_g304_w,   3,  550000.00,  1650000.00),
  (@pn2, @v_pad,      2,   90000.00,   180000.00);

-- Ghi 2 dong CHI vao so financial_transactions tuong ung 2 phieu nhap
INSERT INTO `financial_transactions` (`transaction_code`, `event_key`, `type`, `category`, `amount`, `inventory_receipt_id`, `created_by`, `description`, `transaction_date`)
SELECT 'TC-20261201-001', CONCAT('import:', id), 'expense', 'stock_import', total_amount, id, @u_qly, 'Thanh toán phiếu nhập PN-20261201-001 (NCC Viết Sơn)', '2026-12-01 08:35:00'
FROM `inventory_receipts` WHERE `id` = @pn1;

INSERT INTO `financial_transactions` (`transaction_code`, `event_key`, `type`, `category`, `amount`, `inventory_receipt_id`, `created_by`, `description`, `transaction_date`)
SELECT 'TC-20261201-002', CONCAT('import:', id), 'expense', 'stock_import', total_amount, id, @u_qly, 'Thanh toán phiếu nhập PN-20261201-002 (NCC Thủy Linh)', '2026-12-01 09:20:00'
FROM `inventory_receipts` WHERE `id` = @pn2;

-- Sinh ma Serial cho toan bo hang has_serial = 1 cua PN1 & PN2
INSERT INTO `product_serials` (`serial_code`, `variant_id`, `supplier_id`, `import_receipt_id`, `status`) VALUES
  -- PN1 (NCC Viet Son)
  ('SN-I514400F-T-001', @v_i5_tray, @sup_vietson, @pn1, 'in_stock'),
  ('SN-I514400F-T-002', @v_i5_tray, @sup_vietson, @pn1, 'in_stock'),
  ('SN-I514400F-T-003', @v_i5_tray, @sup_vietson, @pn1, 'in_stock'),
  ('SN-I514400F-B-001', @v_i5_box,  @sup_vietson, @pn1, 'in_stock'),
  ('SN-I514400F-B-002', @v_i5_box,  @sup_vietson, @pn1, 'in_stock'),
  ('SN-B760MD4-001',    @v_b760m,   @sup_vietson, @pn1, 'in_stock'),
  ('SN-B760MD4-002',    @v_b760m,   @sup_vietson, @pn1, 'in_stock'),
  ('SN-B760MD4-003',    @v_b760m,   @sup_vietson, @pn1, 'in_stock'),
  ('SN-RAMD4-001',      @v_ram_d4,  @sup_vietson, @pn1, 'in_stock'),
  ('SN-RAMD4-002',      @v_ram_d4,  @sup_vietson, @pn1, 'in_stock'),
  ('SN-RAMD4-003',      @v_ram_d4,  @sup_vietson, @pn1, 'in_stock'),
  ('SN-RAMD4-004',      @v_ram_d4,  @sup_vietson, @pn1, 'in_stock'),
  ('SN-RAMD4-005',      @v_ram_d4,  @sup_vietson, @pn1, 'in_stock'),
  ('SN-RTX5060TI-001',  @v_5060ti,  @sup_vietson, @pn1, 'in_stock'),
  ('SN-RTX5060TI-002',  @v_5060ti,  @sup_vietson, @pn1, 'in_stock'),
  ('SN-RTX5060TI-003',  @v_5060ti,  @sup_vietson, @pn1, 'in_stock'),
  ('SN-RTX5080-001',    @v_5080,    @sup_vietson, @pn1, 'in_stock'),
  ('SN-SSD500-001',     @v_ssd500,  @sup_vietson, @pn1, 'in_stock'),
  ('SN-SSD500-002',     @v_ssd500,  @sup_vietson, @pn1, 'in_stock'),
  ('SN-SSD500-003',     @v_ssd500,  @sup_vietson, @pn1, 'in_stock'),
  ('SN-SSD1TB-001',     @v_ssd1tb,  @sup_vietson, @pn1, 'in_stock'),
  ('SN-SSD1TB-002',     @v_ssd1tb,  @sup_vietson, @pn1, 'in_stock'),
  ('SN-PSU850-001',     @v_psu850,  @sup_vietson, @pn1, 'in_stock'),
  ('SN-PSU850-002',     @v_psu850,  @sup_vietson, @pn1, 'in_stock'),
  ('SN-VELOX-001',      @v_velox,   @sup_vietson, @pn1, 'in_stock'),
  ('SN-VELOX-002',      @v_velox,   @sup_vietson, @pn1, 'in_stock'),
  -- PN2 (NCC Thuy Linh)
  ('SN-R77800X3D-001',  @v_r7,       @sup_thuylinh, @pn2, 'in_stock'),
  ('SN-R77800X3D-002',  @v_r7,       @sup_thuylinh, @pn2, 'in_stock'),
  ('SN-B650ATX-001',    @v_b650,     @sup_thuylinh, @pn2, 'in_stock'),
  ('SN-B650ATX-002',    @v_b650,     @sup_thuylinh, @pn2, 'in_stock'),
  ('SN-RAMD5-001',      @v_ram_d5,   @sup_thuylinh, @pn2, 'in_stock'),
  ('SN-RAMD5-002',      @v_ram_d5,   @sup_thuylinh, @pn2, 'in_stock'),
  ('SN-PSU650-001',     @v_psu650,   @sup_thuylinh, @pn2, 'in_stock'),
  ('SN-PSU650-002',     @v_psu650,   @sup_thuylinh, @pn2, 'in_stock'),
  ('SN-PSU650-003',     @v_psu650,   @sup_thuylinh, @pn2, 'in_stock'),
  ('SN-CH370B-001',     @v_ch370_b,  @sup_thuylinh, @pn2, 'in_stock'),
  ('SN-CH370B-002',     @v_ch370_b,  @sup_thuylinh, @pn2, 'in_stock'),
  ('SN-CH370B-003',     @v_ch370_b,  @sup_thuylinh, @pn2, 'in_stock'),
  ('SN-CH370W-001',     @v_ch370_w,  @sup_thuylinh, @pn2, 'in_stock'),
  ('SN-CH370W-002',     @v_ch370_w,  @sup_thuylinh, @pn2, 'in_stock'),
  ('SN-AK400-001',      @v_ak400,    @sup_thuylinh, @pn2, 'in_stock'),
  ('SN-AK400-002',      @v_ak400,    @sup_thuylinh, @pn2, 'in_stock'),
  ('SN-AK400-003',      @v_ak400,    @sup_thuylinh, @pn2, 'in_stock'),
  ('SN-ASSASSIN4-001',  @v_assassin, @sup_thuylinh, @pn2, 'in_stock'),
  ('SN-ASSASSIN4-002',  @v_assassin, @sup_thuylinh, @pn2, 'in_stock'),
  ('SN-MON200-001',     @v_mon200,   @sup_thuylinh, @pn2, 'in_stock'),
  ('SN-MON200-002',     @v_mon200,   @sup_thuylinh, @pn2, 'in_stock'),
  ('SN-MON200-003',     @v_mon200,   @sup_thuylinh, @pn2, 'in_stock'),
  ('SN-KBRED-001',      @v_kb_red,   @sup_thuylinh, @pn2, 'in_stock'),
  ('SN-KBRED-002',      @v_kb_red,   @sup_thuylinh, @pn2, 'in_stock'),
  ('SN-KBRED-003',      @v_kb_red,   @sup_thuylinh, @pn2, 'in_stock'),
  ('SN-KBBRN-001',      @v_kb_brn,   @sup_thuylinh, @pn2, 'in_stock'),
  ('SN-KBBRN-002',      @v_kb_brn,   @sup_thuylinh, @pn2, 'in_stock'),
  ('SN-G304B-001',      @v_g304_b,   @sup_thuylinh, @pn2, 'in_stock'),
  ('SN-G304B-002',      @v_g304_b,   @sup_thuylinh, @pn2, 'in_stock'),
  ('SN-G304B-003',      @v_g304_b,   @sup_thuylinh, @pn2, 'in_stock'),
  ('SN-G304B-004',      @v_g304_b,   @sup_thuylinh, @pn2, 'in_stock'),
  ('SN-G304B-005',      @v_g304_b,   @sup_thuylinh, @pn2, 'in_stock'),
  ('SN-G304W-001',      @v_g304_w,   @sup_thuylinh, @pn2, 'in_stock'),
  ('SN-G304W-002',      @v_g304_w,   @sup_thuylinh, @pn2, 'in_stock'),
  ('SN-G304W-003',      @v_g304_w,   @sup_thuylinh, @pn2, 'in_stock');

-- Ghi vet lich su nhap cho tat ca serial vao inventory_receipt_item_serials
INSERT INTO `inventory_receipt_item_serials` (`receipt_item_id`, `serial_id`, `variant_id`)
SELECT iri.id, ps.id, ps.variant_id
FROM `product_serials` ps
JOIN `inventory_receipt_items` iri
  ON iri.receipt_id = ps.import_receipt_id AND iri.variant_id = ps.variant_id;

-- ============================================================================
-- 5. KHUYEN MAI & FLASH SALE DANG CHAY
-- ============================================================================

INSERT INTO `promotions` (`code`, `name`, `discount_type`, `discount_value`, `max_discount_amount`, `min_order_amount`, `applicable_role_id`, `is_auto_apply`, `usage_limit`, `used_count`, `start_at`, `end_at`, `created_by`, `is_active`) VALUES
  ('GIAM500K', 'Giảm ngay 500.000đ cho đơn PC từ 15 triệu', 'fixed', 500000.00, NULL, 15000000.00, NULL, 0, 50, 1, '2026-12-01 00:00:00', '2026-12-31 23:59:59', @u_qly, 1);
SET @promo_500k = LAST_INSERT_ID();

INSERT INTO `flash_sales` (`name`, `start_at`, `end_at`, `created_by`, `is_active`) VALUES
  ('Flash Sale Cyber Week — Săn Gear & Màn Hình Giá Sốc', '2026-12-01 00:00:00', '2026-12-31 23:59:59', @u_qly, 1);
SET @fs1 = LAST_INSERT_ID();

INSERT INTO `flash_sale_items` (`flash_sale_id`, `variant_id`, `flash_price`, `quantity_limit`, `sold_count`, `max_per_user`) VALUES
  (@fs1, @v_g304_b,  590000.00, 5, 0, 1),
  (@fs1, @v_mon200, 2390000.00, 3, 0, 1);

-- ============================================================================
-- 6. DON HANG MAU (4 KICH BAN: ONLINE HOAN TAT PC, POS VANG LAI, CONFIRMED, PENDING)
-- ============================================================================

-- ---- DON #1: KH1 mua 1 bo PC rap san (Online, completed + paid, da xuat kho & thu tien) ----
INSERT INTO `orders` (`order_code`, `order_channel`, `customer_id`, `staff_id`, `promotion_id`, `subtotal`, `discount_amount`, `shipping_fee`, `total_amount`, `payment_method`, `payment_status`, `order_status`, `customer_name`, `customer_phone`, `shipping_address`, `paid_at`, `completed_at`, `created_at`) VALUES
  ('ORD-20261201-0001', 'online', @u_kh1, @u_nv1, @promo_500k, 24990000.00, 500000.00, 0.00, 24490000.00, 'bank_transfer', 'paid', 'completed', 'Hoàng Quốc Bảo', '0912345678', '268 Lý Thường Kiệt, P.14, Q.10, TP.HCM', '2026-12-01 14:05:00', '2026-12-01 17:30:00', '2026-12-01 14:00:00');
SET @ord1 = LAST_INSERT_ID();

INSERT INTO `order_items` (`order_id`, `variant_id`, `product_type_snapshot`, `product_name_snapshot`, `sku_snapshot`, `quantity`, `unit_price`, `line_total`, `warranty_months`) VALUES
  (@ord1, @v_pc1_16g, 'prebuilt_pc', 'Bộ PC Gaming Core i5-14400F / VGA RTX 5060 Ti 8GB (Tiêu chuẩn)', 'PC-NCPC-14400F-16G', 1, 24990000.00, 24990000.00, 0);
SET @oi1_pc = LAST_INSERT_ID();

INSERT INTO `order_item_components` (`order_item_id`, `component_variant_id`, `slot_type`, `component_name_snapshot`, `sku_snapshot`, `quantity`, `warranty_months`) VALUES
  (@oi1_pc, @v_i5_tray, 'cpu',       'CPU Intel Core i5-14400F (Bản Tray)',            'CPU-I5-14400F-TRAY', 1, 36),
  (@oi1_pc, @v_b760m,   'mainboard', 'Mainboard ASUS PRIME B760M-A DDR4',              'MAIN-B760M-D4',      1, 36),
  (@oi1_pc, @v_ram_d4,  'ram',       'RAM Kingston Fury Beast 16GB (2x8GB) DDR4',      'RAM-KF-16G-D4',      1, 36),
  (@oi1_pc, @v_5060ti,  'vga',       'VGA MSI GeForce RTX 5060 Ti 8GB SHADOW 2X OC',   'VGA-5060TI-8G',      1, 36),
  (@oi1_pc, @v_ssd500,  'ssd',       'SSD Samsung 990 PRO 500GB NVMe Gen 4',           'SSD-990PRO-500G',    1, 60),
  (@oi1_pc, @v_psu650,  'psu',       'Nguồn Corsair CX650 650W Bronze',                'PSU-CX650',          1, 60),
  (@oi1_pc, @v_ch370_b, 'case',      'Vỏ Case DeepCool CH370 mATX Đen',                'CASE-CH370-BLK',     1, 12),
  (@oi1_pc, @v_ak400,   'cooler',    'Tản nhiệt khí DeepCool AK400 Digital Black',     'COOLER-AK400-BLK',   1, 24);

SET @oic1_cpu    = (SELECT id FROM order_item_components WHERE order_item_id = @oi1_pc AND component_variant_id = @v_i5_tray);
SET @oic1_main   = (SELECT id FROM order_item_components WHERE order_item_id = @oi1_pc AND component_variant_id = @v_b760m);
SET @oic1_ram    = (SELECT id FROM order_item_components WHERE order_item_id = @oi1_pc AND component_variant_id = @v_ram_d4);
SET @oic1_vga    = (SELECT id FROM order_item_components WHERE order_item_id = @oi1_pc AND component_variant_id = @v_5060ti);
SET @oic1_ssd    = (SELECT id FROM order_item_components WHERE order_item_id = @oi1_pc AND component_variant_id = @v_ssd500);
SET @oic1_psu    = (SELECT id FROM order_item_components WHERE order_item_id = @oi1_pc AND component_variant_id = @v_psu650);
SET @oic1_case   = (SELECT id FROM order_item_components WHERE order_item_id = @oi1_pc AND component_variant_id = @v_ch370_b);
SET @oic1_cooler = (SELECT id FROM order_item_components WHERE order_item_id = @oi1_pc AND component_variant_id = @v_ak400);

-- Phieu xuat PX1 cho Don #1 (8 linh kien trong bo PC)
INSERT INTO `inventory_receipts` (`receipt_code`, `receipt_type`, `reason`, `order_id`, `created_by`, `total_amount`, `note`, `receipt_date`) VALUES
  ('PX-20261201-001', 'export', 'order_sale', @ord1, @u_nv1, 22000000.00, 'Xuất 8 linh kiện lắp bộ PC đơn ORD-20261201-0001', '2026-12-01 15:00:00');
SET @px1 = LAST_INSERT_ID();

INSERT INTO `inventory_receipt_items` (`receipt_id`, `variant_id`, `order_item_component_id`, `quantity`, `unit_cost`, `line_total`) VALUES
  (@px1, @v_i5_tray, @oic1_cpu,    1,  3800000.00,  3800000.00),
  (@px1, @v_b760m,   @oic1_main,   1,  2600000.00,  2600000.00),
  (@px1, @v_ram_d4,  @oic1_ram,    1,   900000.00,   900000.00),
  (@px1, @v_5060ti,  @oic1_vga,    1, 10500000.00, 10500000.00),
  (@px1, @v_ssd500,  @oic1_ssd,    1,  1350000.00,  1350000.00),
  (@px1, @v_psu650,  @oic1_psu,    1,  1150000.00,  1150000.00),
  (@px1, @v_ch370_b, @oic1_case,   1,  1050000.00,  1050000.00),
  (@px1, @v_ak400,   @oic1_cooler, 1,   650000.00,   650000.00);

-- Gan 8 serial cho 8 linh kien cua bo PC da ban (chiec VGA dang warranty_processing cho phieu BH ben duoi)
UPDATE `product_serials` SET `status` = 'sold', `order_item_component_id` = @oic1_cpu,    `warranty_start_date` = '2026-12-01', `warranty_end_date` = '2029-12-01' WHERE `serial_code` = 'SN-I514400F-T-001';
UPDATE `product_serials` SET `status` = 'sold', `order_item_component_id` = @oic1_main,   `warranty_start_date` = '2026-12-01', `warranty_end_date` = '2029-12-01' WHERE `serial_code` = 'SN-B760MD4-001';
UPDATE `product_serials` SET `status` = 'sold', `order_item_component_id` = @oic1_ram,    `warranty_start_date` = '2026-12-01', `warranty_end_date` = '2029-12-01' WHERE `serial_code` = 'SN-RAMD4-001';
UPDATE `product_serials` SET `status` = 'warranty_processing', `order_item_component_id` = @oic1_vga, `warranty_start_date` = '2026-12-01', `warranty_end_date` = '2029-12-01' WHERE `serial_code` = 'SN-RTX5060TI-001';
UPDATE `product_serials` SET `status` = 'sold', `order_item_component_id` = @oic1_ssd,    `warranty_start_date` = '2026-12-01', `warranty_end_date` = '2031-12-01' WHERE `serial_code` = 'SN-SSD500-001';
UPDATE `product_serials` SET `status` = 'sold', `order_item_component_id` = @oic1_psu,    `warranty_start_date` = '2026-12-01', `warranty_end_date` = '2031-12-01' WHERE `serial_code` = 'SN-PSU650-001';
UPDATE `product_serials` SET `status` = 'sold', `order_item_component_id` = @oic1_case,   `warranty_start_date` = '2026-12-01', `warranty_end_date` = '2027-12-01' WHERE `serial_code` = 'SN-CH370B-001';
UPDATE `product_serials` SET `status` = 'sold', `order_item_component_id` = @oic1_cooler, `warranty_start_date` = '2026-12-01', `warranty_end_date` = '2028-12-01' WHERE `serial_code` = 'SN-AK400-001';

-- Ghi lich su xuat 8 serial vao inventory_receipt_item_serials
INSERT INTO `inventory_receipt_item_serials` (`receipt_item_id`, `serial_id`, `variant_id`)
SELECT iri.id, ps.id, ps.variant_id
FROM `inventory_receipt_items` iri
JOIN `product_serials` ps
  ON ps.order_item_component_id = iri.order_item_component_id AND ps.variant_id = iri.variant_id
WHERE iri.receipt_id = @px1;

-- Ghi Thu cho Don #1
INSERT INTO `financial_transactions` (`transaction_code`, `event_key`, `type`, `category`, `amount`, `order_id`, `created_by`, `description`, `transaction_date`) VALUES
  ('TC-20261201-003', CONCAT('sale:', @ord1), 'income', 'order_sale', 24490000.00, @ord1, @u_nv1, 'Thu tiền đơn hàng Online ORD-20261201-0001', '2026-12-01 14:05:00');

-- ---- DON #2: POS Offline khach vang lai (mua chuot co serial + lot chuot khong serial tu lo A) ----
-- Ma bi mat in tren hoa don POS vang lai: POS-DEMO-SECRET-0002
INSERT INTO `orders` (`order_code`, `order_channel`, `customer_id`, `staff_id`, `subtotal`, `discount_amount`, `shipping_fee`, `total_amount`, `payment_method`, `payment_status`, `order_status`, `customer_name`, `customer_phone`, `pos_claim_token_hash`, `paid_at`, `completed_at`, `created_at`) VALUES
  ('ORD-20261202-0002', 'offline_pos', NULL, @u_nv1, 980000.00, 0.00, 0.00, 980000.00, 'cash', 'paid', 'completed', 'Nguyễn Khách Lẻ', '0933112233', SHA2('POS-DEMO-SECRET-0002', 256), '2026-12-02 10:15:00', '2026-12-02 10:15:00', '2026-12-02 10:15:00');
SET @ord2 = LAST_INSERT_ID();

INSERT INTO `order_items` (`order_id`, `variant_id`, `product_type_snapshot`, `product_name_snapshot`, `sku_snapshot`, `quantity`, `unit_price`, `line_total`, `warranty_months`) VALUES
  (@ord2, @v_g304_w, 'gear',      'Chuột Gaming không dây Logitech G304 Lightspeed (Trắng)', 'MS-G304-WHT',     1, 790000.00, 790000.00, 24),
  (@ord2, @v_pad,    'accessory', 'Lót chuột Gaming XXL chống trượt 900x400mm',              'ACC-PAD-XXL-BLK', 1, 190000.00, 190000.00, 6);

SET @oi2_mouse = (SELECT id FROM order_items WHERE order_id = @ord2 AND variant_id = @v_g304_w);
SET @oi2_pad   = (SELECT id FROM order_items WHERE order_id = @ord2 AND variant_id = @v_pad);
SET @lot_pad_a = (SELECT id FROM inventory_receipt_items WHERE receipt_id = @pn1 AND variant_id = @v_pad);

INSERT INTO `inventory_receipts` (`receipt_code`, `receipt_type`, `reason`, `order_id`, `created_by`, `total_amount`, `note`, `receipt_date`) VALUES
  ('PX-20261202-002', 'export', 'order_sale', @ord2, @u_nv1, 640000.00, 'Xuất bán tại quầy POS đơn ORD-20261202-0002', '2026-12-02 10:15:00');
SET @px2 = LAST_INSERT_ID();

INSERT INTO `inventory_receipt_items` (`receipt_id`, `variant_id`, `origin_item_id`, `order_item_id`, `quantity`, `unit_cost`, `line_total`) VALUES
  (@px2, @v_g304_w, NULL,       @oi2_mouse, 1, 550000.00, 550000.00),
  (@px2, @v_pad,    @lot_pad_a, @oi2_pad,   1,  90000.00,  90000.00);

UPDATE `product_serials`
SET `status` = 'sold', `order_item_id` = @oi2_mouse, `warranty_start_date` = '2026-12-02', `warranty_end_date` = '2028-12-02'
WHERE `serial_code` = 'SN-G304W-001';

INSERT INTO `inventory_receipt_item_serials` (`receipt_item_id`, `serial_id`, `variant_id`)
SELECT iri.id, ps.id, ps.variant_id
FROM `inventory_receipt_items` iri
JOIN `product_serials` ps ON ps.order_item_id = iri.order_item_id AND ps.variant_id = iri.variant_id
WHERE iri.receipt_id = @px2;

INSERT INTO `financial_transactions` (`transaction_code`, `event_key`, `type`, `category`, `amount`, `order_id`, `created_by`, `description`, `transaction_date`) VALUES
  ('TC-20261202-004', CONCAT('sale:', @ord2), 'income', 'order_sale', 980000.00, @ord2, @u_nv1, 'Thu tiền mặt POS đơn ORD-20261202-0002', '2026-12-02 10:15:00');

-- ---- DON #3: KH2 Online dang CONFIRMED (da giu hang reserved, CHUA xuat kho -> test huy confirmed) ----
INSERT INTO `orders` (`order_code`, `order_channel`, `customer_id`, `staff_id`, `subtotal`, `discount_amount`, `shipping_fee`, `total_amount`, `payment_method`, `payment_status`, `order_status`, `customer_name`, `customer_phone`, `shipping_address`, `created_at`) VALUES
  ('ORD-20261202-0003', 'online', @u_kh2, @u_nv1, 2690000.00, 0.00, 30000.00, 2720000.00, 'cod', 'unpaid', 'confirmed', 'Đỗ Minh Anh', '0987654321', '105 Trần Thái Tông, Cầu Giấy, Hà Nội', '2026-12-02 11:00:00');
SET @ord3 = LAST_INSERT_ID();

INSERT INTO `order_items` (`order_id`, `variant_id`, `product_type_snapshot`, `product_name_snapshot`, `sku_snapshot`, `quantity`, `unit_price`, `line_total`, `warranty_months`) VALUES
  (@ord3, @v_mon200, 'gear', 'Màn hình Gaming Gigabyte GS25F2 24.5" IPS FHD 200Hz 1ms', 'MON-GS25F2', 1, 2690000.00, 2690000.00, 36);
SET @oi3_mon = LAST_INSERT_ID();

UPDATE `product_serials`
SET `status` = 'reserved', `order_item_id` = @oi3_mon
WHERE `serial_code` = 'SN-MON200-001';

-- ---- DON #4: KH2 Online dang PENDING (CHUA giu hang, CHUA tru ton -> test huy pending) ----
INSERT INTO `orders` (`order_code`, `order_channel`, `customer_id`, `subtotal`, `discount_amount`, `shipping_fee`, `total_amount`, `payment_method`, `payment_status`, `order_status`, `customer_name`, `customer_phone`, `shipping_address`, `created_at`) VALUES
  ('ORD-20261202-0004', 'online', @u_kh2, 890000.00, 0.00, 25000.00, 915000.00, 'cod', 'unpaid', 'pending', 'Đỗ Minh Anh', '0987654321', '105 Trần Thái Tông, Cầu Giấy, Hà Nội', '2026-12-02 11:30:00');
SET @ord4 = LAST_INSERT_ID();

INSERT INTO `order_items` (`order_id`, `variant_id`, `product_type_snapshot`, `product_name_snapshot`, `sku_snapshot`, `quantity`, `unit_price`, `line_total`, `warranty_months`) VALUES
  (@ord4, @v_kb_red, 'gear', 'Bàn phím cơ DareU EK104 RGB PBT (Đen / Red Switch)', 'KB-EK104-RED', 1, 890000.00, 890000.00, 24);

-- ============================================================================
-- 7. PHIEU BAO HANH 3 BEN (DANG O BUOC SENT_TO_SUPPLIER CHO NCC VIET SON XU LY)
-- ============================================================================

SET @iri1_vga = (SELECT id FROM inventory_receipt_items WHERE receipt_id = @px1 AND variant_id = @v_5060ti);
SET @sn1_vga  = (SELECT id FROM product_serials WHERE serial_code = 'SN-RTX5060TI-001');

INSERT INTO `warranty_claims` (`claim_code`, `sale_receipt_item_id`, `variant_id`, `serial_id`, `customer_id`, `customer_name`, `customer_phone`, `received_by_staff_id`, `supplier_id`, `issue_description`, `status`, `staff_note`, `created_at`) VALUES
  ('BH-20261202-001', @iri1_vga, @v_5060ti, @sn1_vga, @u_kh1, 'Hoàng Quốc Bảo', '0912345678', @u_nv1, @sup_vietson, 'Quạt VGA kêu lớn bất thường và sọc màn hình nhẹ khi chơi game nặng.', 'sent_to_supplier', 'Đã test tại quầy xác nhận lỗi quạt/VRAM, đóng gói gửi NCC Viết Sơn kiểm tra.', '2026-12-02 09:00:00');
SET @wc1 = LAST_INSERT_ID();

INSERT INTO `warranty_logs` (`warranty_claim_id`, `actor_id`, `old_status`, `new_status`, `note`, `created_at`) VALUES
  (@wc1, @u_kh1, NULL,                'submitted',         'Khách hàng tạo yêu cầu bảo hành theo mã serial SN-RTX5060TI-001', '2026-12-02 09:00:00'),
  (@wc1, @u_nv1, 'submitted',         'received_by_staff', 'Nhân viên Lê Minh tiếp nhận card tại cửa hàng',                  '2026-12-02 09:30:00'),
  (@wc1, @u_nv1, 'received_by_staff', 'sent_to_supplier',  'Đã gửi chuyển phát qua trung tâm bảo hành NCC Viết Sơn',         '2026-12-02 10:00:00');

-- ============================================================================
-- 8. BUILD PC DA LUU, TIN TUC, DANH GIA DA MUA, HOI DAP & BONG BONG CHAT
-- ============================================================================

INSERT INTO `pc_builds` (`user_id`, `name`) VALUES
  (@u_kh1, 'Cấu hình Gaming 2K dự kiến');
SET @build1 = LAST_INSERT_ID();

INSERT INTO `pc_build_items` (`build_id`, `slot_type`, `variant_id`, `quantity`) VALUES
  (@build1, 'cpu',       @v_i5_tray, 1),
  (@build1, 'mainboard', @v_b760m,   1),
  (@build1, 'ram',       @v_ram_d4,  1),
  (@build1, 'vga',       @v_5060ti,  1),
  (@build1, 'ssd',       @v_ssd500,  1),
  (@build1, 'psu',       @v_psu650,  1),
  (@build1, 'case',      @v_ch370_b, 1),
  (@build1, 'cooler',    @v_ak400,   1);

INSERT INTO `posts` (`author_id`, `title`, `slug`, `thumbnail_url`, `summary`, `content`, `status`, `view_count`, `published_at`) VALUES
  (@u_nv1, 'Hướng dẫn chọn nguồn PSU chuẩn cho cấu hình RTX 5000 Series', 'huong-dan-chon-nguon-psu-rtx-5000',
   'assets/images/products/psu-msi-mag-a850gl-850w.png',
   'Cách tính công suất thực tế và chọn nguồn chuẩn ATX 3.1 để PC vận hành bền bỉ.',
   '<p>Khi build PC dùng VGA RTX 5060 Ti hoặc RTX 5080, bạn nên dự phòng tối thiểu 150W ngoài tổng TDP của CPU + VGA để đảm bảo hiệu suất nguồn tối ưu.</p>',
   'published', 128, '2026-12-01 10:00:00'),
  (@u_nv1, 'So sánh RAM DDR4 vs DDR5 năm 2026: Nên chọn nền tảng nào?', 'so-sanh-ram-ddr4-vs-ddr5-2026',
   'assets/images/products/ram-corsair-vengeance-32gb-ddr5.png',
   'Phân tích hiệu năng trên giá thành giữa nền tảng B760M DDR4 và AM5 DDR5.',
   '<p>Nếu ngân sách dưới 25 triệu, Intel i5-14400F kết hợp DDR4 vẫn cực kỳ tối ưu. Từ phân khúc 35 triệu trở lên, nền tảng AM5 DDR5 cho khả năng nâng cấp lâu dài hơn.</p>',
   'published', 95, '2026-12-02 08:00:00');

-- Danh gia hop le cua KH1 cho bo PC da mua o Don #1
INSERT INTO `product_reviews` (`product_id`, `user_id`, `order_item_id`, `rating`, `comment`, `status`) VALUES
  (@p_pc1, @u_kh1, @oi1_pc, 5, 'Máy ráp gọn đẹp, đi dây sạch sẽ, chiến mượt VALORANT và Cyberpunk 2077 2K!', 'visible');

-- Hoi dap tu van san pham tren trang bo PC
INSERT INTO `product_questions` (`product_id`, `user_id`, `parent_id`, `content`, `status`) VALUES
  (@p_pc1, @u_kh2, NULL, 'Cho mình hỏi bộ PC này sau này gắn thêm 1 thanh SSD M.2 nữa được không shop?', 'visible');
SET @q1 = LAST_INSERT_ID();

INSERT INTO `product_questions` (`product_id`, `user_id`, `parent_id`, `content`, `status`) VALUES
  (@p_pc1, @u_nv1, @q1, 'Chào bạn, Mainboard ASUS PRIME B760M-A có sẵn 2 khe M.2 NVMe nên bạn còn trống 1 khe để nâng cấp thêm SSD thoải mái nhé!', 'visible');

-- Bong bong chat: 1 hoi thoai da gan NV + 1 hoi thoai khach vang lai dang cho NV nhan
INSERT INTO `chat_conversations` (`customer_id`, `assigned_staff_id`, `status`, `last_message_at`) VALUES
  (@u_kh1, @u_nv1, 'open', '2026-12-02 10:05:00');
SET @conv1 = LAST_INSERT_ID();

INSERT INTO `chat_messages` (`conversation_id`, `sender_id`, `sender_type`, `message`, `is_read`, `created_at`) VALUES
  (@conv1, @u_kh1, 'customer', 'Shop ơi phiếu bảo hành BH-20261202-001 của mình đã gửi qua hãng chưa ạ?', 1, '2026-12-02 10:02:00'),
  (@conv1, @u_nv1, 'staff',    'Dạ bên mình vừa gửi qua trung tâm bảo hành NCC Viết Sơn lúc 10h rồi ạ, khi hãng phản hồi hệ thống sẽ cập nhật ngay trên phiếu cho anh nhé!', 0, '2026-12-02 10:05:00');

INSERT INTO `chat_conversations` (`guest_token`, `guest_name`, `guest_phone`, `assigned_staff_id`, `status`, `last_message_at`) VALUES
  ('guest_demo_token_001', 'Khách hỏi Build PC', '0909888777', NULL, 'open', '2026-12-02 11:45:00');
SET @conv2 = LAST_INSERT_ID();

INSERT INTO `chat_messages` (`conversation_id`, `sender_id`, `sender_type`, `message`, `is_read`, `created_at`) VALUES
  (@conv2, NULL, 'customer', 'Chào shop, mình có tầm 25 triệu muốn build PC chơi game AAA và edit video nhẹ, tư vấn giúp mình nhé!', 0, '2026-12-02 11:45:00');
