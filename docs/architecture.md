# Kiến Trúc Hệ Thống, Mô Hình & Chuẩn Clean Code — `nhfnpC` (PHP Thuần + MySQL)

Tài liệu này khóa chuẩn **Kiến trúc phần mềm (Layered MVC + Service Layer + Thin Entrypoints)**, **cây thư mục sạch**, **hợp đồng dữ liệu FE ↔ BE** và **quy chuẩn Clean Code** để Codex (và mọi AI Agent/lập trình viên) phát triển đồng bộ, dễ bảo trì và dễ nâng cấp từ UI tĩnh sang Backend PDO thật mà không cần đập đi làm lại.

---

## 1. Mô Hình Kiến Trúc Tổng Thể: Layered MVC + Service Layer + Thin Entrypoints

### Tại sao chọn mô hình này cho PHP thuần trên XAMPP?
1. **Không lỗi `.htaccess` / subfolder trên XAMPP:** Mỗi URL nghiệp vụ có 1 file entrypoint cực mỏng (~5–10 dòng, VD: `index.php`, `catalog.php`, `admin/login.php`, `api/products.php`) gọi vào Controller — chạy ổn định 100% ở cả `http://localhost/nhfnpc/` lẫn `http://localhost/1.LTWNC/`, không phụ thuộc `mod_rewrite`.
2. **Tách biệt trách nhiệm tuyệt đối (Clean Separation of Concerns):**
   * **Thin Entrypoints** → chỉ nạp `app/bootstrap.php` và ủy quyền cho `Controller`.
   * **Controllers** → nhận `Request`, kiểm tra Auth/RBAC/CSRF, gọi `Service` hoặc `Model` (hoặc `MockData` trong giai đoạn FE), trả `View` hoặc `JSON`. **Không viết SQL, không viết HTML.**
   * **Services** → xử lý toàn bộ nghiệp vụ phức tạp & Transaction PDO (`READ COMMITTED`, `FOR UPDATE`, Flash Sale quota, POS, FIFO kho, Bảo hành 3 bên, Build PC compatibility).
   * **Models (Repositories)** → chỉ chứa truy vấn SQL PDO (`Prepared Statements` 100%), trả mảng chuẩn hóa.
   * **Views (Layouts + Partials + Pages)** → chỉ hiển thị HTML5 + Bootstrap 5.3 từ mảng `$data` nhận được, mọi output thoát XSS qua `e()`. **Không gọi SQL, không chứa logic nghiệp vụ.**
3. **Cầu nối mượt từ UI-First sang Backend PDO (`MockData` Contract):**
   * Ở giai đoạn dựng giao diện trước, Controller lấy dữ liệu từ `app/Data/MockData.php` với **cấu trúc khóa mảng y hệt tên cột trong `pc_store_schema.sql`** (`id`, `slug`, `sku`, `price`, `sale_price`, `image_url`, `order_status`...).
   * Khi ghép Backend thật, **không phải sửa HTML trong `app/Views/`** — chỉ đổi nguồn gọi trong Controller sang `Model` / `Service`!

### Sơ đồ luồng xử lý Request

```mermaid
flowchart LR
    Browser["Chrome (Desktop / Mobile)"] --> Entry["Thin Entrypoint<br/>(*.php / admin/*.php / api/*.php)"]
    Entry --> Boot["app/bootstrap.php<br/>(PSR-4 Autoload, Session, Helpers)"]
    Boot --> Ctrl["Controller<br/>(Storefront / Admin / Api)"]
    Ctrl -->|Kiểm tra| Core["app/Core<br/>(Auth, Csrf, Validator, Request)"]
    Ctrl -->|GĐ1 UI-First| Mock["app/Data/MockData.php"]
    Ctrl -->|GĐ2 Backend| Svc["app/Services<br/>(Business Rules & PDO Transactions)"]
    Svc --> Model["app/Models<br/>(SQL PDO Prepared Statements)"]
    Model --> DB[("MySQL nhanphanpc<br/>35 Bảng v3")]
    Ctrl -->|HTML| View["app/Views<br/>(layouts + partials + page)"]
    Ctrl -->|AJAX JSON| Resp["app/Core/Response::json()"]
    View --> Browser
    Resp --> Browser
```

---

## 2. Cây Thư Mục Chuẩn Của Dự Án

```text
1.LTWNC/
├── AGENTS.md                         # Bộ luật dự án cho Codex & AI Agent
├── docs/
│   ├── architecture.md               # Tài liệu kiến trúc & Clean Code (file này)
│   └── ui_prompts.md                 # 11 lượt prompt dựng UI Apple + đẩy Figma
├── database_design.md                # Thiết kế CSDL v3 & quy tắc Transaction
├── pc_store_schema.sql               # DDL tạo 35 bảng MySQL
├── seed_demo.sql                     # Dữ liệu demo tiếng Việt + đường dẫn ảnh local
├── update_demo_images.sql            # Script idempotent cập nhật ảnh vào DB có sẵn
│
├── config/
│   ├── app.php                       # Tên app, múi giờ +07:00, tự nhận BASE_URL XAMPP
│   └── database.php                  # Cấu hình kết nối PDO (host, dbname=nhanphanpc, charset)
│
├── app/
│   ├── bootstrap.php                 # PSR-4 Autoloader (App\ -> app/), Session, Helpers (e, url, asset, format_vnd)
│   ├── Core/
│   │   ├── Database.php              # PDO Singleton (SET time_zone='+07:00', helper transaction READ COMMITTED)
│   │   ├── View.php                  # Render View + Layout + Partial sạch
│   │   ├── Request.php               # Đọc GET/POST/JSON/FILES an toàn
│   │   ├── Response.php              # Redirect, Abort HTTP, JSON API Envelope chuẩn
│   │   ├── Csrf.php                  # Sinh & xác thực CSRF token cho Form và AJAX Fetch
│   │   ├── Auth.php                  # (GĐ2) Session Auth + RBAC Priority (ADMIN>QLY>NV>NCC>KH)
│   │   └── Validator.php             # (GĐ2) Bộ kiểm tra dữ liệu đầu vào dùng chung
│   │
│   ├── Data/
│   │   └── MockData.php              # Dữ liệu mẫu khớp 100% schema DB & assets/images/manifest.json (dùng ở GĐ1 UI)
│   │
│   ├── Models/                       # (GĐ2) Truy vấn SQL PDO theo từng cụm nghiệp vụ
│   │   ├── UserModel.php             # users, roles, user_addresses
│   │   ├── SupplierModel.php         # suppliers
│   │   ├── CategoryModel.php         # categories, brands, attributes, category_attributes
│   │   ├── ProductModel.php          # products, product_variants, product_images, product_attributes, pc_prebuilt_items
│   │   ├── BuildPcModel.php          # pc_builds, pc_build_items
│   │   ├── PromotionModel.php        # promotions, flash_sales, flash_sale_items
│   │   ├── CartModel.php             # carts, cart_items
│   │   ├── OrderModel.php            # orders, order_items, order_item_components
│   │   ├── InventoryModel.php        # inventory_receipts, inventory_receipt_items, inventory_receipt_item_serials
│   │   ├── SerialModel.php           # product_serials
│   │   ├── FinanceModel.php          # financial_transactions + truy vấn báo cáo Thu/Chi & Top 5 KH
│   │   ├── WarrantyModel.php         # warranty_claims, warranty_logs
│   │   ├── ContentModel.php          # posts, product_reviews, product_questions
│   │   └── ChatModel.php             # chat_conversations, chat_messages
│   │
│   ├── Services/                     # (GĐ2) Quy tắc nghiệp vụ & Transaction PDO khớp database_design.md
│   │   ├── PricingService.php        # Giá thường, Flash Sale quota, tự áp ưu đãi NV theo customer_id, voucher
│   │   ├── CheckoutService.php       # Đặt đơn, pending->confirmed (giữ serial), confirmed->shipping (xuất kho), hủy 2 nhánh & trả hàng
│   │   ├── PosService.php            # POS Offline (1 transaction READ COMMITTED + pos_claim_token_hash)
│   │   ├── InventoryService.php      # Nhập kho NCC, phân bổ lô FIFO origin_item_id, kiểm tra serial
│   │   ├── WarrantyService.php       # Mở phiếu qua sale_receipt_item_id, luồng 3 bên, đổi mới kế thừa hạn BH
│   │   ├── BuildPcService.php        # Kiểm tra tương thích 3 mức (Đỏ / Vàng / Xanh) từ EAV
│   │   ├── FinanceService.php        # Ghi sổ Thu/Chi chống trùng 2 lớp, thống kê Thu/Chi & Top 5 KH
│   │   ├── ProductService.php        # Thêm/Sửa SP + chuẩn hóa EAV + upload ảnh an toàn + Xóa/Ẩn thông minh
│   │   └── ChatService.php           # Claim hội thoại nguyên tử, gửi tin, hợp nhất hội thoại khi đăng nhập
│   │
│   ├── Controllers/
│   │   ├── Storefront/               # Home, Catalog, Product, Auth, Cart, Checkout, Invoice, Account, BuildPc, Warranty, News
│   │   ├── Admin/                    # AdminAuth, Dashboard, ProductAdmin, OrderAdmin, UserAdmin, Pos, Inventory, Promotion, WarrantyAdmin, NccPortal, Support
│   │   └── Api/                      # SearchApi, ProductApi, AuthApi, CartApi, BuildPcApi, ChatApi, AdminApi
│   │
│   └── Views/
│       ├── layouts/                  # storefront.php, checkout.php, admin.php, ncc.php, blank.php
│       ├── partials/                 # header.php, mega_menu.php, search_curtain.php, footer.php, chat_widget.php, product_card.php, pagination.php, admin_sidebar.php, admin_topbar.php, flash_toast.php
│       ├── storefront/               # home.php, catalog.php, product_detail.php, auth.php, cart.php, checkout.php, invoice.php, account.php, build_pc.php, warranty.php, news_list.php, news_detail.php
│       └── admin/                    # login.php, dashboard.php, products_list.php, product_form.php, orders.php, users.php, pos.php, inventory.php, promotions.php, warranty.php, ncc_portal.php, support.php
│
├── assets/
│   ├── vendor/                       # bootstrap/ (5.3 local), chartjs/ (local)
│   ├── fonts/                        # Be Vietnam Pro (.woff2 local)
│   ├── images/                       # products/ (23 ảnh), extra/ (12 ảnh), manifest.json
│   ├── css/
│   │   ├── tokens.css                # Biến màu Apple Light/Dark [data-bs-theme] & Typography
│   │   ├── custom.css                # Component styles (Frosted Nav, Bento, OptionCard, Admin Mac Shell)
│   │   └── print.css                 # Style in hóa đơn @media print
│   └── js/
│       ├── core/                     # theme.js, api.js (Fetch + CSRF), ui.js (toast, modal, formatVnd)
│       ├── storefront/               # header.js, catalog.js, product.js, auth.js, cart.js, checkout.js, build-pc.js, warranty.js, chat.js
│       └── admin/                    # dashboard.js, products.js, product-form.js, orders.js, users.js, pos.js, inventory.js, promotions.js, warranty.js, support.js
│
├── uploads/                          # Ảnh người dùng/QLY upload mới (có .htaccess chặn chạy PHP)
│   ├── .htaccess
│   ├── products/
│   └── posts/
│
├── api/                              # Thin JSON API Entrypoints (5–8 dòng/file)
├── admin/                            # Thin Admin Page Entrypoints (login.php, index.php, products.php, ...)
└── *.php                             # Thin Storefront Entrypoints (index.php, catalog.php, product.php, ...)
```

---

## 3. Mẫu Code Chuẩn Cho Từng Tầng (Codex Bắt Buộc Tuân Thủ)

### 3.1. Thin Entrypoint (Mọi file `*.php`, `admin/*.php`, `api/*.php` chỉ 5–8 dòng)
```php
<?php
declare(strict_types=1);

require_once __DIR__ . '/app/bootstrap.php';

(new App\Controllers\Storefront\HomeController())->index();
```
*(Với file trong `admin/` hoặc `api/`, dùng `require_once dirname(__DIR__) . '/app/bootstrap.php';`).*

### 3.2. Controller Chuẩn (Ngắn gọn, không chứa SQL hay HTML)
```php
<?php
declare(strict_types=1);

namespace App\Controllers\Storefront;

use App\Core\View;
use App\Data\MockData;

final class HomeController
{
    public function index(): void
    {
        View::render('storefront/home', [
            'pageTitle'   => 'nhfnpC — PC Gaming, Linh Kiện & Gaming Gear Chính Hãng',
            'activeNav'   => 'home',
            'categories'  => MockData::categories(),
            'flashSale'   => MockData::flashSale(),
            'prebuiltPcs' => MockData::featuredPrebuiltPcs(),
            'featured'    => MockData::featuredComponents(),
            'latestPosts' => MockData::posts(),
        ], 'storefront');
    }
}
```

### 3.3. Chuẩn API JSON Envelope (Cho toàn bộ AJAX / Fetch ở `api/*.php`)
Mọi endpoint AJAX trả về cùng 1 cấu trúc qua `App\Core\Response::json(...)`:
```json
{
  "ok": true,
  "message": "Thành công",
  "data": { "items": [] },
  "meta": { "page": 1, "per_page": 12, "total": 48, "total_pages": 4 },
  "errors": {}
}
```

---

## 4. Ma Trận Phân Quyền RBAC (5 Actor Theo `roles.priority`)

| Actor | Priority | Trang đăng nhập | Phạm vi màn hình được phép truy cập |
| :--- | :---: | :--- | :--- |
| **`ADMIN`** | `100` | `/admin/login.php` | Toàn hệ thống; khóa/mở/xóa mềm mọi user có `priority < 100` |
| **`QLY`** | `80` | `/admin/login.php` | Dashboard Thu/Chi & Top 5 KH, Sản phẩm, Đơn hàng, Kho/Serial, Khuyến mãi/Flash Sale, Đối tác NCC, khóa/mở `NV` & `KH` (không khóa `NCC`/`ADMIN`) |
| **`NV`** | `50` | `/admin/login.php` | POS Offline, xử lý Đơn hàng, Bảo hành 3 bên, Trung tâm Chat, Tin tức & Hỏi đáp *(đồng thời đăng nhập mua hàng ở Storefront sẽ tự động hưởng ưu đãi giảm % cho NV)* |
| **`NCC`** | `30` | `/admin/login.php` | **Chỉ** vào `admin/ncc-portal.php` (layout riêng `ncc.php`, chỉ thấy phiếu bảo hành có `supplier_id` của chính mình đã qua bước `sent_to_supplier`) |
| **`KH`** | `10` | `/auth.php` | Toàn bộ Storefront, Giỏ hàng, Checkout, Hóa đơn, Lịch sử đơn, Build PC, Đánh giá đã mua, Hỏi đáp, Chat, Tra cứu & gửi Bảo hành |

---

## 5. Quy Chuẩn Clean Code & Bảo Mật Bắt Buộc

1. **Quy ước đặt tên nhất quán:**
   * Class / Namespace PHP: `PascalCase` (`ProductAdminController`, `App\Services\CheckoutService`).
   * Hàm / biến PHP & JS: `camelCase` (`calculateBuildCompatibility()`, `$orderItems`).
   * Khóa mảng dữ liệu / cột DB / query param: `snake_case` (`product_type`, `sale_price`, `category_id`).
   * Tên file URL / CSS class / ảnh: `kebab-case` (`build-pc.php`, `.apple-option-card`, `cpu-intel-core-i5-14400f.png`).
2. **Kích thước hàm & file gọn gàng:**
   * Mỗi method trong Controller **≤ 50 dòng**; tách logic dài vào Service/Helper hoặc JS module riêng.
   * **Không nhúng `<script>` hay `<style>` dài trong file View PHP** — toàn bộ CSS đặt trong `assets/css/` (`tokens.css`, `custom.css`, `print.css`), toàn bộ JS đặt trong `assets/js/` (`core/`, `storefront/`, `admin/`).
3. **Bảo mật web cơ bản (ăn điểm cao lúc bảo vệ):**
   * **Chống XSS:** Mọi biến in ra HTML bắt buộc dùng `<?= e($value) ?>` (chỉ ngoại lệ nội dung bài viết HTML đã lọc khi hiển thị chi tiết tin tức).
   * **Chống SQL Injection:** 100% PDO Prepared Statements (`PDO::ATTR_EMULATE_PREPARES => false`).
   * **Chống CSRF:** Mọi form `POST` gắn `<?= App\Core\Csrf::field() ?>` và mọi AJAX Fetch gửi header `X-CSRF-Token`.
   * **Upload an toàn:** Kiểm tra MIME thực (`finfo`), giới hạn ≤ 5MB, chỉ nhận `jpg/jpeg/png/webp`, lưu trong `uploads/` đã chặn thực thi PHP bằng `uploads/.htaccess`.
   * **Link sạch 100%:** Dùng `url('catalog.php')`, `asset('assets/css/custom.css')` để chạy đúng ở mọi thư mục con trên XAMPP và **tuyệt đối không để `href="#"`**.
