# Bộ 11 Prompt Dựng Giao Diện `nhfnpC` Cho Codex (Chuẩn Layered MVC + Clean Code → Figma MCP)

Bộ prompt này đã đồng bộ 100% với **kiến trúc Layered MVC + Service Layer + Thin Entrypoints** tại [docs/architecture.md](architecture.md) và bộ nền `app/bootstrap.php` + `app/Core/*` đã dựng sẵn trong repo:

> **Dựng Code Giao Diện Sạch Chuẩn MVC (Thin Entrypoint → Controller → `App\Data\MockData` → `App\Core\View` Layouts/Partials + Bootstrap 5.3 Local + Apple CSS Light/Dark + 35 Ảnh Thật) → Duyệt Chrome/XAMPP → Đẩy Thẳng Lên Figma Qua Figma MCP (`generate_figma_design`) Lấy File `.fig` (`+1đ`).**

### Tài nguyên & nền tảng đã sẵn sàng trong repo
* Luật dự án: [AGENTS.md](../AGENTS.md) | Kiến trúc & Clean Code: [docs/architecture.md](architecture.md)
* CSDL 35 bảng & 5 vai trò: [database_design.md](../database_design.md), [pc_store_schema.sql](../pc_store_schema.sql), [seed_demo.sql](../seed_demo.sql)
* Bộ Core PHP đã kiểm thử trên XAMPP PHP 8.3: `app/bootstrap.php`, `config/{app,database}.php`, `app/Core/{Database,View,Request,Response,Csrf}.php`, `uploads/.htaccess`
* **35 ảnh phần cứng nền sạch:** [assets/images/manifest.json](../assets/images/manifest.json)

---

## Cách Gọi Codex Siêu Gọn

Mở Codex tại `/Users/nhfnphnn/1.LTWNC` và nhắn lần lượt:
* **Lượt 1:** `Đọc AGENTS.md, docs/architecture.md và thực hiện Prompt 1 trong docs/ui_prompts.md.`
* Mở Chrome duyệt kỹ Trang chủ (`index.php`) ở cả **Light Mode, Dark Mode & Mobile 390px**.
* **Lượt 2 → Lượt 10:** `Tiếp tục thực hiện Prompt X trong docs/ui_prompts.md, giữ đúng chuẩn MVC trong docs/architecture.md.`
* **Lượt 11:** `Thực hiện Prompt 11 trong docs/ui_prompts.md để kiểm định sạch toàn site và đẩy giao diện sang file Figma <DÁN_LINK_FIGMA>.`

---

## Bản Đồ Kiến Trúc Từng Lượt Prompt

| Lượt | Entrypoints (5–8 dòng) | Controllers (`App\Controllers\*`) | Views (`app/Views/*`) & Assets |
| :--- | :--- | :--- | :--- |
| **Prompt 1** | `index.php` | `Storefront\HomeController` | `app/Data/MockData.php`, `assets/vendor/bootstrap/*`, `assets/fonts/*`, `assets/css/{tokens,custom,print}.css`, `assets/js/core/{theme,api,ui}.js`, `assets/js/storefront/{header,chat}.js`, `layouts/storefront.php`, `partials/{header,mega_menu,search_curtain,footer,chat_widget,product_card,pagination,flash_toast}.php`, `storefront/home.php` |
| **Prompt 2** | `catalog.php`, `product.php` | `Storefront\CatalogController`, `Storefront\ProductController` | `storefront/{catalog,product_detail}.php`, `assets/js/storefront/{catalog,product}.js` |
| **Prompt 3** | `auth.php`, `cart.php`, `checkout.php`, `invoice.php` | `Storefront\{Auth,Cart,Checkout,Invoice}Controller` | `layouts/checkout.php`, `storefront/{auth,cart,checkout,invoice}.php`, `assets/js/storefront/{auth,cart,checkout}.js` |
| **Prompt 4** | `account.php`, `build-pc.php` | `Storefront\{Account,BuildPc}Controller` | `storefront/{account,build_pc}.php`, `assets/js/storefront/build-pc.js` |
| **Prompt 5** | `warranty.php`, `news.php`, `news-detail.php` | `Storefront\{Warranty,News}Controller` | `storefront/{warranty,news_list,news_detail}.php`, `assets/js/storefront/warranty.js` |
| **Prompt 6** | `admin/login.php`, `admin/index.php` | `Admin\{AdminAuth,Dashboard}Controller` | `assets/vendor/chartjs/*`, `layouts/{admin,blank}.php`, `partials/{admin_sidebar,admin_topbar}.php`, `admin/{login,dashboard}.php`, `assets/js/admin/dashboard.js` |
| **Prompt 7** | `admin/products.php`, `admin/product-form.php` | `Admin\ProductAdminController` | `admin/{products_list,product_form}.php`, `assets/js/admin/{products,product-form}.js` |
| **Prompt 8** | `admin/orders.php`, `admin/users.php` | `Admin\{OrderAdmin,UserAdmin}Controller` | `admin/{orders,users}.php`, `assets/js/admin/{orders,users}.js` |
| **Prompt 9** | `admin/pos.php`, `admin/inventory.php`, `admin/promotions.php` | `Admin\{Pos,Inventory,Promotion}Controller` | `admin/{pos,inventory,promotions}.php`, `assets/js/admin/{pos,inventory,promotions}.js` |
| **Prompt 10** | `admin/warranty.php`, `admin/ncc-portal.php`, `admin/support.php` | `Admin\{WarrantyAdmin,NccPortal,Support}Controller` | `layouts/ncc.php`, `admin/{warranty,ncc_portal,support}.php`, `assets/js/admin/{warranty,support}.js` |
| **Prompt 11** | Rà soát tổng thể + Đẩy Figma MCP | Kiểm định `php -l`, 0 link chết, Responsive, Light/Dark | Capture 4 Pages vào file `.fig` (`+1đ`) |

---

# GIAI ĐOẠN 1: STOREFRONT END-USER (PROMPT 1 → PROMPT 5)

## Prompt 1 — Nền Tảng Apple Design System, `MockData`, Layouts/Partials & Trang Chủ (`index.php`)

```text
Đọc kỹ `AGENTS.md`, `docs/architecture.md`, `database_design.md` và `assets/images/manifest.json`.
NHIỆM VỤ: Xây dựng nền tảng Frontend Apple Design Language (Light Mode & Apple Pro Dark Mode) trên đúng kiến trúc Layered MVC đã tạo sẵn (`app/bootstrap.php` + `app/Core/View.php`) và hoàn thiện Trang chủ `index.php`.

1. TÀI NGUYÊN LOCAL (tuyệt đối không phụ thuộc CDN khi chấm offline):
   - Tải Bootstrap 5.3 (`bootstrap.min.css`, `bootstrap.bundle.min.js`) vào `assets/vendor/bootstrap/` và font `Be Vietnam Pro` (400, 500, 600, 700 `.woff2`) vào `assets/fonts/`.
   - Tách CSS sạch thành 3 file:
     * `assets/css/tokens.css`: Khai báo `@font-face` local cho `Be Vietnam Pro`, font-stack `-apple-system, BlinkMacSystemFont, "SF Pro Text", "Be Vietnam Pro", sans-serif`, biến màu `[data-bs-theme="light"]` (`#FFFFFF`, `#F5F5F7`, `#1D1D1F`, `#6E6E73`, `#0071E3`, `#0066CC`, `#BF4800`, hairline `rgba(0,0,0,0.08)`) và `[data-bs-theme="dark"]` (`#000000`, `#161617`, `#1C1C1E`, `#2C2C2E`, `#F5F5F7`, `#A1A1A6`, `#2997FF`, `#FF9F0A`), `tabular-nums` cho giá tiền.
     * `assets/css/custom.css`: Component chuẩn `apple.com` (Frosted Nav `backdrop-filter: saturate(180%) blur(20px)`, Curtain Mega-Menu, `.btn-apple` dạng pill, `.bento-card` radius `20px`, `.apple-option-card`, Admin Mac Shell, Chat Bubble kính mờ).
     * `assets/css/print.css`: Quy tắc `@media print` cho hóa đơn.
   - Tách JS core sạch:
     * `assets/js/core/theme.js`: Bật/tắt `data-bs-theme="light|dark"` lưu `localStorage`.
     * `assets/js/core/api.js`: Wrapper `fetch` tự gắn `X-CSRF-Token` và đọc chuẩn JSON Envelope `{ok, message, data, meta, errors}`.
     * `assets/js/core/ui.js`: Helper `formatVnd()`, `showToast()`, `escapeHtml()`.

2. LỚP DỮ LIỆU MẪU ĐỒNG BỘ SCHEMA DB (`app/Data/MockData.php`, namespace `App\Data`):
   - Khai báo dữ liệu mẫu đầy đủ cho 20 sản phẩm, 26 biến thể SKU (cùng tên cột y hệt `pc_store_schema.sql` và `seed_demo.sql`: `id`, `slug`, `product_type`, `sku`, `variant_name`, `price`, `sale_price`, `stock_quantity`, `image_url`, `attributes`, `components`), danh mục 2 cấp (`parent_id`, `component_slot`), thương hiệu, Flash Sale Cyber Week, khuyến mãi (`GIAM500K` + ưu đãi NV 10%), 4 đơn hàng mẫu kèm serial, phiếu bảo hành `BH-20261202-001` kèm `warranty_logs`, 2 bài tin tức, 5 vai trò & 8 user mẫu, 2 NCC, và hội thoại chat.
   - 100% ảnh dùng đường dẫn local thật từ `assets/images/manifest.json`.

3. LAYOUTS & PARTIALS DÙNG CHUNG (`app/Views/`):
   - `app/Views/layouts/storefront.php`: Khung HTML5 hoàn chỉnh (inline anti-flash theme init, load `bootstrap.min.css`, `tokens.css`, `custom.css`, `print.css`, nhúng `partials/header`, in `$content`, nhúng `partials/footer`, `partials/chat_widget`, `partials/flash_toast`, load JS core + `$pageScripts`).
   - `app/Views/partials/header.php` + `mega_menu.php` + `search_curtain.php`: Thanh kính mờ `52px` (`Logo nhfnpC`, menu chính, nút `Tìm kiếm`, nút `Sáng/Tối ☀️/🌙`, `Giỏ hàng [2]`, `Tài khoản`), **Apple Curtain Mega-Menu 2 cấp** (Chủng loại → Thể loại) + **Offcanvas Mobile 2 cấp**, và **Apple Search Curtain (AJAX Live Search)** lọc tức thì theo tên sản phẩm (tách logic vào `assets/js/storefront/header.js`).
   - `app/Views/partials/footer.php`: Nền `--bg-secondary`, 3 cột gọn, 100% link thật qua `url(...)`, 0 link `#`.
   - `app/Views/partials/product_card.php`, `pagination.php`, `flash_toast.php`, `chat_widget.php` (`assets/js/storefront/chat.js`).

4. CONTROLLER, VIEW & THIN ENTRYPOINT TRANG CHỦ:
   - `app/Controllers/Storefront/HomeController.php` (`index()` truyền dữ liệu từ `MockData` vào `View::render('storefront/home', ..., 'storefront')`).
   - `app/Views/storefront/home.php`: Dải thông báo mã `GIAM500K`, Hero Spotlight `nhfnpC Gaming Pro.` (`24.990.000 ₫`, ảnh `pc-gaming-i5-14400f-rtx-5060ti.png`), Dải danh mục trượt ngang kiểu Apple Store, Flash Sale Cyber Week (countdown JS thật + tiến độ `Đã bán 2/5`), Bento 2 khối (PC Gaming nền đen Pro & Build PC Studio), Linh Kiện & Gear nổi bật (segmented tabs JS), Tin tức công nghệ.
   - `index.php`: Thin Entrypoint đúng 6 dòng gọi `HomeController::index()`.

KIỂM TRA: Chạy `php -l` tất cả file vừa tạo, xác nhận 0 lỗi, 0 ảnh thiếu, 0 link `#`, không có nút Wishlist/Compare.
```

---

## Prompt 2 — Danh Sách SP & Tìm Kiếm Nâng Cao AJAX (`catalog.php`) + Chi Tiết Sản Phẩm (`product.php`)

```text
Tuân thủ đúng kiến trúc `docs/architecture.md` (Thin Entrypoint → Controller → View + JS tách file riêng, giữ nguyên `tokens.css` & `custom.css`).
NHIỆM VỤ: Xây dựng 2 trang cốt lõi `catalog.php` và `product.php`:

1. DANH SÁCH & TÌM KIẾM NÂNG CAO AJAX (`catalog.php`):
   - Entrypoint `catalog.php` (6 dòng) → `App\Controllers\Storefront\CatalogController::index()` → View `app/Views/storefront/catalog.php` + JS `assets/js/storefront/catalog.js`.
   - Đáp ứng trọn `1.0đ` (Tìm kiếm nâng cao AJAX + Hiển thị theo thể loại & Phân trang AJAX):
     * Thanh lọc nâng cao ngay đầu trang: `Tên sản phẩm`, `Danh mục 2 cấp (optgroup)`, `Thương hiệu`, `Giá từ – Giá đến`, nút pill `Áp dụng` & `Đặt lại`.
     * Sidebar lọc trái (Desktop 3 cột / Mobile 390px dùng Bootstrap Offcanvas Bottom Sheet): Cây danh mục 2 cấp, Preset giá, Thương hiệu, **Thông số kỹ thuật EAV động** (`Socket`, `Loại RAM`, `VRAM`, `Chuẩn kết nối`).
     * Khu vực kết quả: Dải chip lọc đang bật (`×`), sắp xếp (`Mới nhất / Giá tăng / Giá giảm`), lưới thẻ dùng lại `partials/product_card.php`, thanh phân trang `partials/pagination.php`.
     * Trong `catalog.js`, tách riêng hàm `fetchProducts(params)` (đang lọc trên dataset JSON) để bước ghép BE chỉ cần trỏ sang `api/products.php`.

2. CHI TIẾT SẢN PHẨM KIỂU APPLE CONFIGURATOR (`product.php`):
   - Entrypoint `product.php` (6 dòng) → `App\Controllers\Storefront\ProductController::show()` (đọc `Request::string('slug')`, mặc định `pc-gaming-i5-14400f-rtx-5060ti`) → View `app/Views/storefront/product_detail.php` + JS `assets/js/storefront/product.js`.
   - Sticky Sub-bar mảnh + Hero 2 cột (Gallery Sticky đổi ảnh theo thumbnail & theo biến thể màu Đen/Trắng; Phải là bộ chọn **Biến thể SKU** dùng `.apple-option-card`, cập nhật giá/SKU/tồn kho tức thì).
   - Bảng cấu hình 8 linh kiện `pc_prebuilt_items` (tự cập nhật khi đổi bản 16GB/500GB ↔ 32GB/1TB), Bảng thông số kỹ thuật EAV 2 cột chuẩn Apple Tech Specs, Đánh giá đã mua (`product_reviews`) + Form gửi đánh giá, và Hỏi đáp tư vấn (`product_questions`).

Chạy `php -l` trên tất cả file mới/sửa.
```

---

## Prompt 3 — Auth AJAX (`auth.php`), Giỏ Hàng (`cart.php`), Checkout (`checkout.php`) & Hóa Đơn (`invoice.php`)

```text
Tuân thủ đúng kiến trúc `docs/architecture.md`.
NHIỆM VỤ: Xây dựng trọn luồng mua hàng End-user gồm 4 màn hình:

1. `auth.php` → `Storefront\AuthController` → `storefront/auth.php` + `assets/js/storefront/auth.js`:
   - Phong cách Apple Account căn giữa (`max-width: 500px`), Segmented Control chuyển `Đăng nhập` | `Tạo tài khoản mới`.
   - Form Đăng ký AJAX/Fetch (`0.5đ`) có validate inline realtime (`Họ tên`, `Email`, `SĐT`, `Mật khẩu`, `Xác nhận mật khẩu`, nút ẩn/hiện mật khẩu, vùng Alert AJAX, gắn `csrf_field()`). KHÔNG có login MXH hay link Quên mật khẩu chết.

2. `cart.php` → `Storefront\CartController` → `storefront/cart.php` + `assets/js/storefront/cart.js`:
   - Giao diện Apple Bag đường hairline, stepper `- 1 +` cập nhật tức thì, badge Flash Sale (`Tối đa 1/khách`), ô nhập mã giảm giá (test ngay `GIAM500K` giảm `500.000 ₫` đơn ≥ 15tr), chú thích quy tắc tối đa 1 ưu đãi & tự động giảm 10% cho tài khoản `NV`, nút pill `Thanh toán` (`url('checkout.php')`).

3. `checkout.php` → `Storefront\CheckoutController` → Layout `layouts/checkout.php` + View `storefront/checkout.php` + `assets/js/storefront/checkout.js`:
   - Đáp ứng đủ `0.75đ`: (1) Tự hiển thị thông tin người đăng nhập (`Hoàng Quốc Bảo`, kèm công tắc test nhanh vai trò `NV` tự giảm 10%); (2) Chọn địa chỉ trong sổ địa chỉ `user_addresses` bằng `.apple-option-card` HOẶC bật form `Giao đến địa chỉ mới` (đủ Tỉnh/TP, Quận/Huyện, Phường/Xã, Số nhà); (3) Chọn hình thức chi trả `Tiền mặt (COD)` hoặc `Trực tuyến (Chuyển khoản QR / MoMo - VNPay)`.
   - Mobile `390px`: Accordion tóm tắt đơn đầu trang + Sticky bottom CTA bar `Đặt hàng`.

4. `invoice.php` → `Storefront\InvoiceController` → `storefront/invoice.php`:
   - Banner xác nhận đặt hàng thành công + nút `In hóa đơn` (`window.print()`, tận dụng `assets/css/print.css`) + nút `Xem lịch sử đơn hàng` (`url('account.php')`).
   - Hóa đơn bán hàng sạch sẽ gồm 8 dòng `order_item_components` & hạn bảo hành từng linh kiện cho bộ PC.

Chạy `php -l` trên mọi file tạo mới.
```

---

## Prompt 4 — Tài Khoản & Lịch Sử Đơn (`account.php`) + Build PC Studio (`build-pc.php`)

```text
Tuân thủ đúng kiến trúc `docs/architecture.md`.
NHIỆM VỤ: Xây dựng 2 trang `account.php` và `build-pc.php`:

1. `account.php` → `Storefront\AccountController` → `storefront/account.php`:
   - Sidebar tài khoản kiểu macOS với đúng 5 mục thật (`Thông tin cá nhân`, `Sổ địa chỉ nhận hàng`, `Lịch sử đơn hàng [Active]`, `Yêu cầu bảo hành`, `Cấu hình PC đã lưu` + `Đăng xuất`). KHÔNG có Wishlist/Điểm thưởng.
   - Lịch sử mua hàng (`0.5đ`): Lọc theo trạng thái đơn, thẻ đơn hàng từ `MockData`, nút `Xem hóa đơn`, `Hủy đơn` (`pending`/`confirmed`), `Đánh giá` (`completed + paid`), `Yêu cầu bảo hành`, và Modal/Panel chi tiết đơn hiện đầy đủ **Mã Serial đã mua & hạn bảo hành**.

2. `build-pc.php` → `Storefront\BuildPcController` → `storefront/build_pc.php` + `assets/js/storefront/build-pc.js`:
   - Phong cách **Mac Pro Configurator** (`+1đ` sáng tạo): Quản lý nhiều cấu hình (`pc_builds`), 10 khe linh kiện, Modal chọn linh kiện (`#componentPickerModal`) hiển thị ảnh thật + thông số EAV + giá + tồn kho.
   - Viết thuật toán kiểm tra tương thích 3 mức THẬT trong `assets/js/storefront/build-pc.js` bám sát 100% mục 3.6 `database_design.md`:
     * **Đỏ (Xung đột):** lệch Socket CPU–Mainboard/Cooler, lệch DDR4/DDR5, vượt khe/dung lượng RAM, lệch Form Factor Main–Case, VGA dài hơn Case (`358mm > 320mm`), Cooler cao hơn Case, vượt khe M.2.
     * **Vàng (Cảnh báo):** `psu_wattage < cpu.tdp + vga.tdp + 150`, RAM tốc độ cao cần XMP/EXPO.
     * **Xanh (Tương thích):** Thanh đo công suất `TDP ước tính / Nguồn PSU`.
   - Mobile `390px`: Accordion tương thích đầu trang + Frosted Sticky Bottom Bar tính tổng tiền & nút `Thêm tất cả vào giỏ`.

Chạy `php -l` kiểm tra sạch lỗi.
```

---

## Prompt 5 — Tra Cứu Bảo Hành (`warranty.php`) & Tin Tức Công Nghệ (`news.php`, `news-detail.php`)

```text
Tuân thủ đúng kiến trúc `docs/architecture.md`.
NHIỆM VỤ: Hoàn tất 3 trang cuối của Storefront:

1. `warranty.php` → `Storefront\WarrantyController` → `storefront/warranty.php` + `assets/js/storefront/warranty.js`:
   - Phong cách Apple Check Coverage: Segmented Control 2 chế độ (`Theo Mã Serial` — test ngay `SN-RTX5060TI-001` & `SN-I514400F-T-001`; và `Hóa đơn POS vãng lai` — test `ORD-20261202-0002` + `POS-DEMO-SECRET-0002`).
   - Kết quả chia 5/7: Trái là thông tin thiết bị, hạn bảo hành, NCC & Form `"Gửi yêu cầu bảo hành mới"`; Phải là Stepper 6 mốc Bảo hành 3 bên (`BH-20261202-001`) + Timeline `warranty_logs`.

2. `news.php` & `news-detail.php` → `Storefront\NewsController` → `storefront/news_list.php` & `storefront/news_detail.php`:
   - Phong cách Apple Newsroom (chỉ xem cho KH): Featured Hero Card, lưới bài viết dùng ảnh local, trang chi tiết dễ đọc (`max-width: 780px`), bài viết liên quan. KHÔNG form comment hay nút like/bookmark thừa.

Chạy `php -l` trên các file vừa tạo.
```

---

# GIAI ĐOẠN 2: CỔNG QUẢN TRỊ & ĐỐI TÁC `/admin/*` (PROMPT 6 → PROMPT 10)

## Prompt 6 — Admin Shell (macOS / App Store Connect), Đăng Nhập URL Riêng (`admin/login.php`) & Dashboard Top 5 KH (`admin/index.php`)

```text
Tuân thủ đúng kiến trúc `docs/architecture.md`.
NHIỆM VỤ: Xây dựng Admin Shell chuẩn **macOS System Settings / App Store Connect** (dùng chung `tokens.css`, `custom.css`, `theme.js`), tải Chart.js local, và hoàn thiện `admin/login.php` + `admin/index.php`.

1. CHART.JS LOCAL & ADMIN LAYOUTS/PARTIALS:
   - Tải Chart.js về `assets/vendor/chartjs/chart.umd.min.js`.
   - `app/Views/layouts/blank.php` (cho `admin/login.php`), `app/Views/layouts/admin.php` (nhúng `partials/admin_sidebar.php` + `partials/admin_topbar.php` + `$content` + `partials/flash_toast.php`).
   - `partials/admin_sidebar.php`: Sidebar 256px (Mobile Offcanvas), nền `--bg-secondary`, viền phải hairline, active pill xanh nhạt `rgba(0,113,227,0.12)` chữ `#0071E3`, đủ 5 nhóm link thật trỏ đúng các file `admin/*.php`.
   - `partials/admin_topbar.php`: Tiêu đề trang, nút chuyển `☀️/🌙`, pill user (`Trần Thị Quản Lý • QLY`), link `Xem cửa hàng ›`, nút `Đăng xuất`.

2. `admin/login.php` → `Admin\AdminAuthController` → `admin/login.php` (URL riêng `0.5đ`, layout `blank`):
   - Giao diện đăng nhập quản trị tách biệt hoàn toàn end-user, thẻ trắng bo `24px`, Email + Mật khẩu + `csrf_field()` + link `‹ Quay lại cửa hàng nhfnpC` + badge `ADMIN • QLY • NV • NCC`. KHÔNG có nút đăng ký.

3. `admin/index.php` → `Admin\DashboardController` → `admin/dashboard.php` + `assets/js/admin/dashboard.js`:
   - 4 KPI Cards (`Tổng Thu`, `Tổng Chi`, `Dòng tiền ròng`, `Đơn chờ duyệt / Bảo hành mở`).
   - **Thống kê Thu Chi (`financial_transactions`)**: Segmented kỳ (`Ngày | Tuần | Tháng | Quý | Năm`), chọn ngày, nút `"+ Ghi phiếu Thu / Chi khác"` (Modal), biểu đồ cột đôi Thu vs Chi vẽ thật bằng **Chart.js local** (tự cập nhật màu chữ/lưới khi đổi Light/Dark!), và nhật ký giao dịch.
   - **Thống kê Top 5 Khách hàng mua nhiều nhất (`1.0đ`):** Chọn `Từ ngày – Đến ngày`, nút/select đảo **Sắp xếp tổng mua (Giảm dần ↓ / Tăng dần ↑)** chạy mượt bằng JS, bảng liệt kê từng đơn hàng có link bấm xem chi tiết hóa đơn (`../invoice.php?code=...`) và tổng tiền mua.

Chạy `php -l` trên toàn bộ file mới tạo.
```

---

## Prompt 7 — Quản Lý Sản Phẩm (`admin/products.php`) & Form Thêm/Sửa Preview Ảnh, EAV, BOM PC (`admin/product-form.php`)

```text
Tuân thủ đúng kiến trúc `docs/architecture.md`.
NHIỆM VỤ: Xây dựng quản lý sản phẩm đáp ứng trọn `1.75đ`:

1. `admin/products.php` → `Admin\ProductAdminController::index()` → `admin/products_list.php` + `assets/js/admin/products.js`:
   - Bộ lọc (Tên/SKU, Danh mục 2 cấp, Thương hiệu, Loại SP, Trạng thái), bảng sản phẩm dùng ảnh local thật, nút `Sửa` (`admin/product-form.php?slug=...`) và nút `Xóa / Ẩn`.
   - **Modal Xóa / Ẩn thông minh (`0.75đ`):** Đọc `data-has-sold="1|0"` — sản phẩm đã bán hiển thị cảnh báo bảo toàn hóa đơn & nút `"Xác nhận Ẩn sản phẩm"`; sản phẩm chưa bán hỏi xác nhận & hiện nút đỏ `"Xác nhận Xóa vĩnh viễn"`.

2. `admin/product-form.php` → `Admin\ProductAdminController::form()` → `admin/product_form.php` + `assets/js/admin/product-form.js`:
   - Hỗ trợ cả Thêm mới lẫn Sửa (`?slug=...` tự điền đúng phân loại, ảnh hiện có, SKU, EAV và BOM PC).
   - Bố cục 8/4:
     * Trái: Thông tin cơ bản, bảng **Biến thể SKU** thêm/xóa dòng động, bảng **Thông số EAV** tự thay đổi theo danh mục chọn, và **Cấu hình PC Ráp Sẵn (BOM)** tự hiện khi `product_type = prebuilt_pc`.
     * Phải: Phân loại (Danh mục 2 cấp, Thương hiệu, Loại SP, Tháng BH, iOS Toggle Switches) và **Upload nhiều ảnh + Live Preview trực tiếp (`FileReader`) trước khi lưu** (`0.5đ`, chọn ảnh đại diện, xóa preview, giữ ảnh cũ khi Sửa `0.5đ`).

Chạy `php -l` kiểm tra sạch lỗi.
```

---

## Prompt 8 — Quản Lý Đơn Hàng 1 Chiều (`admin/orders.php`) & Quản Lý User / Nhà Cung Cấp (`admin/users.php`)

```text
Tuân thủ đúng kiến trúc `docs/architecture.md`.
NHIỆM VỤ: Xây dựng 2 trang `admin/orders.php` (`1.25đ`) và `admin/users.php` (`0.5đ` + Đối tác NCC):

1. `admin/orders.php` → `Admin\OrderAdminController` → `admin/orders.php` + `assets/js/admin/orders.js`:
   - **Bộ lọc đa điều kiện (`0.75đ`):** Mã đơn/Tên/SĐT, Tình trạng đơn, `Từ ngày – Đến ngày`, **Địa điểm giao hàng (`Tỉnh / Thành phố` + `Quận / Huyện` phụ thuộc)**, Kênh bán (`Online / POS`).
   - Bảng đơn hàng + Panel/Modal xử lý đơn có **Stepper cập nhật 1 chiều xuôi (`0.5đ`)**: khóa các bước đã qua, chỉ bật nút chuyển đúng bước tiếp theo hợp lệ (`Chờ xác nhận → Xác nhận & Giữ Serial → Xuất kho & Đang giao → Hoàn thành`), KHÔNG có dropdown nhảy ngược; kèm nút `Xác nhận thu tiền`, nhánh `Hủy đơn` / `Trả hàng hoàn kho` và link `In hóa đơn`.

2. `admin/users.php` → `Admin\UserAdminController` → `admin/users.php` + `assets/js/admin/users.js`:
   - 2 Tabs: **Tài khoản người dùng** (`ADMIN/QLY`) & **Đối tác Nhà cung cấp (`suppliers`)** (`QLY`).
   - Tab User: Lọc Vai trò (`ADMIN 100`, `QLY 80`, `NV 50`, `NCC 30`, `KH 10`) & Trạng thái, Modal Thêm/Sửa user, nút **Khóa / Mở khóa** (mở Modal nhập `blocked_reason`), nút `Xóa mềm` kèm chú thích phân quyền priority.
   - Tab Nhà cung cấp: Bảng `suppliers` + Modal `"+ Thêm Nhà cung cấp"`.

Chạy `php -l` trên các file vừa tạo.
```

---

## Prompt 9 — POS Offline (`admin/pos.php`), Kho & Serial (`admin/inventory.php`), Khuyến Mãi & Flash Sale (`admin/promotions.php`)

```text
Tuân thủ đúng kiến trúc `docs/architecture.md`.
NHIỆM VỤ: Xây dựng 3 trang vận hành cửa hàng:

1. `admin/pos.php` → `Admin\PosController` → `admin/pos.php` + `assets/js/admin/pos.js`:
   - Giao diện Apple Retail 7/5: Quét/nhập mã `Serial` hoặc `SKU` bấm Enter thêm nhanh vào giỏ POS, lưới chọn SP dùng ảnh thật; cột phải chọn `Khách vãng lai` (tự sinh Mã bí mật bảo hành POS) vs `Khách có tài khoản / Nhân viên` (chọn `NV` tự giảm 10% theo người mua), chọn mã Serial giao thật cho từng món (hoặc tag `FIFO theo lô`), PT thanh toán (`Tiền mặt / Thẻ / Chuyển khoản / MoMo`), tính tiền thừa và Modal preview hóa đơn POS.

2. `admin/inventory.php` → `Admin\InventoryController` → `admin/inventory.php` + `assets/js/admin/inventory.js`:
   - 3 Tabs: (1) Danh sách Phiếu Nhập/Xuất kho lọc theo Loại/Lý do + nút `Ghi sổ Chi nhập kho`; (2) Form Lập Phiếu Nhập từ NCC (thêm dòng SKU, SL, đơn giá, ô dán danh sách mã Serial); (3) Tra cứu **7 trạng thái Serial** (`in_stock`, `reserved`, `sold`, `warranty_processing`, `quarantine`, `returned_to_supplier`, `defective`) + hạn bảo hành.

3. `admin/promotions.php` → `Admin\PromotionController` → `admin/promotions.php` + `assets/js/admin/promotions.js`:
   - Quản lý Đợt **Flash Sale** (`flash_sales` + bảng SKU `flash_sale_items` có giới hạn SL, tiến độ, `max_per_user`) và bảng **Khuyến mãi & Ưu đãi NV tự động** (`promotions`) kèm Modal tạo mới.

Chạy `php -l` trên các file vừa tạo.
```

---

## Prompt 10 — Bảo Hành 3 Bên (`admin/warranty.php`), Cổng NCC (`admin/ncc-portal.php`) & Chat/Tin Tức/Hỏi Đáp (`admin/support.php`)

```text
Tuân thủ đúng kiến trúc `docs/architecture.md`.
NHIỆM VỤ: Xây dựng 3 trang cuối của khu vực quản trị & đối tác:

1. `admin/warranty.php` → `Admin\WarrantyAdminController` → `admin/warranty.php` + `assets/js/admin/warranty.js`:
   - Nút `"+ Tiếp nhận bảo hành tại quầy"`, lọc trạng thái, chia 7/5: Bảng phiếu bảo hành + Panel xử lý chứng từ xuất gốc (`PX-20261201-001`), phản hồi NCC, 2 `.apple-option-card` chọn hướng bàn giao (**Trả chiếc cũ đã sửa** hoặc **Đổi mới sang Serial thay thế** kế thừa cả `warranty_start_date` & `warranty_end_date`) và Timeline `warranty_logs`.

2. `admin/ncc-portal.php` → `Admin\NccPortalController` → Layout riêng `app/Views/layouts/ncc.php` + `admin/ncc_portal.php`:
   - Sidebar tinh gọn chỉ 2 mục (`Phiếu bảo hành từ Store`, `Thông tin đối tác`), 3 KPI, bảng phiếu Store gửi sang NCC Viết Sơn, Stepper 4 mốc của NCC, form cập nhật `supplier_note` & Serial đổi mới từ hãng.

3. `admin/support.php` → `Admin\SupportController` → `admin/support.php` + `assets/js/admin/support.js`:
   - 3 Tabs: (1) **Chat KH ↔ NV** phong cách macOS Messages 3 cột có nút `"Nhận hội thoại"`, `"Đóng hội thoại"`, gửi tin demo & hồ sơ khách bên phải; (2) **Quản lý Tin tức (`posts`)** có preview thumbnail & trạng thái `draft/published/hidden`; (3) **Hỏi đáp (`product_questions`) & Đánh giá (`product_reviews`)**.

Chạy `php -l` trên toàn bộ file vừa tạo.
```

---

# GIAI ĐOẠN 3: KIỂM ĐỊNH CLEAN CODE & ĐẨY SANG FIGMA (`+1Đ`)

## Prompt 11 — Kiểm Định Tổng Thể & Đẩy Giao Diện Sang Figma MCP (`generate_figma_design`)

```text
NHIỆM VỤ: Kiểm định toàn diện Clean Code + UI `nhfnpC` và đẩy các màn hình thật sang Figma lấy file `.fig` (`+1đ`).

PHẦN 1 — KIỂM ĐỊNH KỸ THUẬT & CHỐNG TRỪ ĐIỂM:
1. Chạy `php -l` trên TẤT CẢ file `.php` trong gốc, `admin/`, `api/`, `config/`, `app/`.
2. Kiểm tra kiến trúc sạch: mọi file entrypoint `*.php` & `admin/*.php` đều mỏng (không chứa HTML/SQL), mọi View đều dùng `e()` thoát XSS, không nhúng `<script>`/`<style>` dài.
3. Quét toàn bộ Views & JS xác nhận:
   - 0 link chết `href="#"` hay đường dẫn hỏng.
   - 0 ảnh vỡ và 0 tài nguyên CSS/JS/Font gọi CDN ngoài (tất cả tải local).
   - 0 tính năng thừa (Wishlist, Compare, Đổi ngôn ngữ, Login MXH).
   - Light Mode, Apple Pro Dark Mode và Mobile `390px` hiển thị chuẩn đẹp.
4. Sửa dứt điểm nếu phát hiện bất kỳ lỗi nhỏ nào.

PHẦN 2 — ĐẨY GIAO DIỆN SANG FIGMA QUA FIGMA MCP:
- FILE FIGMA ĐÍCH: [DÁN_LINK_FILE_FIGMA_CỦA_BẠN]
- Chạy server PHP tạm (`php -S 127.0.0.1:8080`) nếu cần và dùng Figma MCP (`generate_figma_design`) đẩy toàn bộ màn hình đã render vào 4 Pages gọn gàng:
  1. `00 — Design System`: Bảng token Light/Dark từ `assets/css/tokens.css` & các component chính.
  2. `01 — Storefront (Desktop 1440px)`: `index.php`, `catalog.php`, `product.php`, `auth.php`, `cart.php`, `checkout.php`, `invoice.php`, `account.php`, `build-pc.php`, `warranty.php`, `news.php`.
  3. `02 — Admin & NCC Portal (1440px)`: `admin/login.php`, `admin/index.php`, `admin/products.php`, `admin/product-form.php`, `admin/orders.php`, `admin/users.php`, `admin/pos.php`, `admin/inventory.php`, `admin/promotions.php`, `admin/warranty.php`, `admin/ncc-portal.php`, `admin/support.php`.
  4. `03 — Dark Mode & Mobile (390px)`: 2 bản Apple Pro Dark Mode (`index.php`, `admin/index.php` ở `1440px`) + 4 bản Mobile Responsive (`index.php`, `catalog.php`, `build-pc.php`, `checkout.php` ở `390px`).
- Tắt server PHP tạm và báo cáo tổng kết kiểm định + danh sách Frame trong Figma.
```
