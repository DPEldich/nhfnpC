# AGENTS.md — Quy Chuẩn Phát Triển Dự Án `nhfnpC` (PC, Linh Kiện & Gaming Gear)

Tài liệu này là bộ quy tắc bắt buộc cho mọi phiên làm việc AI Agent (Codex CLI/App, Antigravity, v.v.) trong dự án **`nhfnpC`** — đồ án môn *Lập trình web ứng dụng nâng cao*.

---

## 1. Tài Liệu Tham Chiếu Chính Trong Repo

Luôn đọc và đối chiếu các file gốc sau trước khi thiết kế UI, đặt tên trường form hay viết SQL/PHP:
- **Kiến trúc Layered MVC, Service Layer & Clean Code:** `docs/architecture.md`
- **Thiết kế CSDL & Quy tắc Transaction (35 bảng, v3):** `database_design.md`
- **Schema MySQL và dữ liệu demo tiếng Việt (Database `nhanphanpc`, mật khẩu tài khoản demo `123456`):** `database/install.sql`
- **Hướng dẫn import XAMPP và nâng cấp database cũ:** `database/README.md`
- **Bộ 11 Prompt dựng UI Apple (Code-First → Figma MCP):** `docs/ui_prompts.md`

---

## 2. Tech Stack & Ràng Buộc Môi Trường Chấm Bài

- **Backend:** PHP thuần (PDO, chuẩn bị sẵn `SET time_zone = '+07:00';` sau `new PDO(...)`) + MySQL 8.0.16+ / MariaDB 10.4+ chạy trên **XAMPP** (chấm trên **Chrome**). **Tuyệt đối không dùng CMS** (WordPress, Joomla, Drupal...).
- **Frontend:** **HTML5 + Bootstrap 5.3 (bản local) + `assets/css/custom.css` + Vanilla JS (`fetch` / AJAX)**.
  - **Không dùng React / Vue / Tailwind build step** (chạy trực tiếp bằng Apache của XAMPP, sửa là F5 thấy ngay).
  - **Tải toàn bộ CSS, JS, Font (`Be Vietnam Pro`), Icon (Bootstrap Icons / SVG) về local** trong `assets/` để trang tải nhanh và không bao giờ vỡ font tiếng Việt khi chấm offline/mạng yếu.
- **Font Stack chuẩn Apple + Tiếng Việt an toàn:**
  ```css
  font-family: -apple-system, BlinkMacSystemFont, "SF Pro Text", "Be Vietnam Pro", sans-serif;
  ```
  - Dùng `font-variant-numeric: tabular-nums;` cho mọi con số giá tiền VNĐ (`24.990.000 ₫`), tồn kho, bảng thống kê.

---

## 3. Ngôn Ngữ Thiết Kế Apple (`apple.com` + Apple Store + App Store Connect)

Mọi giao diện (cả trên Figma lẫn HTML/CSS) phải tuân thủ tuyệt đối **Apple Design Language**:
- **Triết lý:** Tối giản, khoảng trắng hào phóng, sản phẩm phần cứng sắc nét làm trung tâm, không banner chói mắt hay nút đỏ lòe loẹt.
- **Hỗ trợ song song Light Mode & Apple Pro Dark Mode** qua thuộc tính gốc Bootstrap 5.3 `<html data-bs-theme="light|dark">` (lưu lựa chọn vào `localStorage`, nút chuyển `☀️ / 🌙` đặt ở Header Storefront & Topbar Admin).

| Token CSS (`assets/css/custom.css`) | Light Mode (`light`) | Dark Mode (`dark`) | Mục đích |
| :--- | :--- | :--- | :--- |
| `--bg-canvas` (`--bs-body-bg`) | `#FFFFFF` | `#000000` | Nền trang chính |
| `--bg-secondary` | `#F5F5F7` | `#161617` | Bento card, section xen kẽ, Admin Sidebar |
| `--bg-surface` (`--bs-tertiary-bg`) | `#FFFFFF` | `#1C1C1E` | Card nổi, Modal, Dropdown |
| `--bg-elevated` | `#E8E8ED` | `#2C2C2E` | Input phụ, spec chip, hover state |
| `--bg-frosted-nav` | `rgba(251, 251, 253, 0.80)` | `rgba(22, 22, 23, 0.80)` | Header kính mờ (`backdrop-filter: saturate(180%) blur(20px)`) |
| `--border-hairline` | `rgba(0, 0, 0, 0.08)` | `rgba(255, 255, 255, 0.12)` | Đường viền siêu mảnh 1px |
| `--border-input` | `#D2D2D7` | `#424245` | Viền input & thẻ tùy chọn |
| `--text-primary` (`--bs-body-color`) | `#1D1D1F` | `#F5F5F7` | Tiêu đề & nội dung chính |
| `--text-secondary` | `#6E6E73` | `#A1A1A6` | Phụ đề, metadata |
| `--accent-blue` (`--bs-primary`) | `#0071E3` (hover `#0077ED`) | `#0071E3` (hover `#0077ED`) | Nút CTA chính (dạng viên thuốc `border-radius: 999px`) |
| `--accent-link` | `#0066CC` | `#2997FF` | Liên kết kèm dấu `›` |
| `--accent-orange` | `#BF4800` | `#FF9F0A` | Nhãn tinh tế `Mới` / `Flash Sale` |
| `--status-success / warning / danger` | `#157F3D` / `#B25000` / `#D70015` | `#30D158` / `#FF9F0A` / `#FF453A` | Tồn kho, tương thích Build PC, badge |

- **Pattern đặc trưng bắt buộc giữ đồng bộ:**
  - **Logo `nhfnpC`:** Đơn sắc tinh tế (`--text-primary`), icon chip hình học tối giản.
  - **Storefront Header:** Thanh kính mờ mỏng (`52px`), menu 2 cấp dạng **Apple Curtain Dropdown** toàn chiều rộng, tìm kiếm AJAX dạng thanh/rèm mượt.
  - **Product Detail & Checkout:** Dùng thẻ lựa chọn **Apple Option Card** (bo `14px`, viền `#D2D2D7`, active `2px solid #0071E3`).
  - **Admin & NCC Portal (`/admin/*`):** Phong cách **macOS System Settings / App Store Connect** (sidebar sáng `#F5F5F7` ở Light Mode / `#161617` ở Dark Mode, mục active nền xanh nhạt `rgba(0,113,227,0.12)` chữ `#0071E3`, bảng dữ liệu thoáng có đường hairline).

---

## 4. Ràng Buộc Chấm Điểm & Chống Trừ Điểm (Bắt Buộc Tuân Thủ)

1. **KHÔNG LINK CHẾT (`-0.5đ`):** Tuyệt đối không tạo `href="#"` hay vẽ tính năng ngoài phạm vi CSDL (cấm thêm: *Wishlist/Yêu thích, So sánh sản phẩm, Đổi ngôn ngữ/tiền tệ, Login Google/Facebook, Quên mật khẩu giả, Đăng ký Newsletter*). Mọi nút/link hiển thị đều phải gắn chức năng thật (nút chuyển Light/Dark được phép vì hoạt động thật).
2. **BẮT BUỘC RESPONSIVE (`-0.5đ`):** Kiểm tra chuẩn trên cả Desktop (`1440px`, container `1200px–1320px`) và Mobile (`390px`: Offcanvas menu 2 cấp, Offcanvas/Bottom-sheet bộ lọc, `.table-responsive`, touch target ≥ `44px`).
3. **Đủ đầu mục End-user (5đ):**
   - Menu 2 cấp (*Chủng loại → Thể loại*).
   - Chi tiết sản phẩm (biến thể SKU, cấu hình PC ráp sẵn, thông số EAV, đánh giá đã mua, hỏi đáp).
   - Tìm kiếm cơ bản (AJAX), Tìm kiếm nâng cao (Tên + Phân loại + Khoảng giá + EAV, AJAX), Phân trang theo thể loại (AJAX).
   - Đăng ký người mua hàng ở end-user (AJAX/Fetch).
   - Giỏ hàng & Thanh toán (yêu cầu đăng nhập, tự điền thông tin user, chọn sổ địa chỉ `user_addresses` HOẶC nhập địa chỉ mới đủ Tỉnh/Quận/Phường, chọn hình thức trả Tiền mặt COD hoặc Trực tuyến).
   - Hiển thị & lưu hóa đơn sau giao dịch (`@media print` in đẹp) + Lịch sử mua hàng & Xem chi tiết.
4. **Đủ đầu mục Web-Admin (5đ):**
   - Đăng nhập & đăng xuất ở **URL riêng** (`/admin/login.php`), tự phân quyền 4 vai trò (`ADMIN`, `QLY`, `NV`, `NCC`).
   - Quản lý User: thêm, đăng ký, sửa, **khóa/mở** (`active`/`blocked` + `blocked_reason`), xóa mềm (`ADMIN` priority `100` xử lý `<100`; `QLY` priority `80` chỉ khóa/mở `NV` và `KH`).
   - Quản lý Sản phẩm: Thêm có **preview ảnh trước khi lưu**; Sửa hiển thị đúng phân loại & ảnh hiện có; Xóa kiểm tra **đã bán → chỉ ẩn (`is_active = 0`), chưa bán → hỏi xác nhận và xóa**.
   - Quản lý Đơn hàng: **Cập nhật trạng thái 1 chiều xuôi (không ngược)**; Lọc theo Tình trạng / Khoảng thời gian (Từ ngày → Đến ngày) / Địa điểm giao hàng (Tỉnh/TP, Quận/Huyện) / Kênh bán.
   - **Thống kê Top 5 khách hàng mua cao nhất (`1.0đ`):** Chọn khoảng thời gian, liệt kê từng đơn hàng (có link xem chi tiết hóa đơn), tính tổng mua, sắp xếp tăng/giảm dần theo tổng tiền mua.
5. **Đủ tính năng Sáng tạo (`+1đ`) & 35 bảng DB:**
   - **Build PC** kiểm tra tương thích 3 mức (Đỏ xung đột / Vàng cảnh báo / Xanh tương thích) + lưu cấu hình (`pc_builds`).
   - **POS Offline (`NV`)** nhập SKU/Serial, tự áp ưu đãi nhân viên theo người mua (`customer_id`), sinh `pos_claim_token_hash` cho khách vãng lai.
   - **Bảo hành 3 bên (`KH ↔ NV ↔ NCC`)** + **Cổng NCC riêng** + kế thừa hạn bảo hành khi đổi serial mới.
   - **Kho (`supplier_import`, `order_sale`, `customer_return`), Serial (`product_serials`), Thu Chi (`financial_transactions`), Flash Sale (`max_per_user`), Tin tức (`posts`), Bong bóng Chat AJAX Polling (`chat_conversations`).**

---

## 5. Kiến Trúc Thư Mục, Mô Hình MVC & Quy Chuẩn Clean Code

> **Đọc bắt buộc trước khi code:** `docs/architecture.md` (định nghĩa chi tiết mô hình **Layered MVC + Service Layer + Thin Entrypoints**, sơ đồ luồng Request, hợp đồng JSON API, phân quyền RBAC và quy chuẩn bảo mật).

### Nền tảng đã dựng sẵn trong repo (dùng trực tiếp, không tạo trùng)
- **Autoloader & Helpers:** `app/bootstrap.php` (PSR-4 `App\` → `app/`, session an toàn, `e()`, `url()`, `asset()`, `format_vnd()`, `csrf_token()`, `csrf_field()`).
- **Config & Core:** `config/app.php` (tự nhận diện `BASE_URL` XAMPP), `config/database.php`, `app/Core/{Database,View,Request,Response,Csrf}.php`.
- **Bảo mật upload:** `uploads/.htaccess` đã chặn chạy PHP trong thư mục `uploads/`.
- **35 ảnh thật local:** `assets/images/manifest.json` (`assets/images/products/` 23 ảnh khớp 26 SKU + `assets/images/extra/` 12 ảnh). **Tuyệt đối không dùng ảnh placeholder URL ngoài.**

### Ranh giới bắt buộc giữa các tầng (Clean Code)
- **Thin Entrypoints (`*.php`, `admin/*.php`, `api/*.php`):** Chỉ 5–8 dòng (`require_once app/bootstrap.php` rồi gọi `Controller`). **Cấm viết SQL, cấm viết HTML.**
- **Controllers (`app/Controllers/{Storefront,Admin,Api}/`):** Mỗi method ≤ 50 dòng; kiểm tra Auth/RBAC/CSRF, lấy dữ liệu từ `App\Data\MockData` (GĐ1 FE) hoặc `App\Services` / `App\Models` (GĐ2 BE), rồi trả `View::render(...)` hoặc `Response::json(...)`.
- **Views (`app/Views/{layouts,partials,storefront,admin}/`):** Chỉ chứa HTML5 + Bootstrap 5.3; mọi biến in ra bắt buộc dùng `<?= e(...) ?>`, mọi link dùng `<?= url(...) ?>`, mọi ảnh/tài nguyên dùng `<?= asset(...) ?>`. **Không viết `<script>` hay `<style>` dài trong View.**
- **CSS & JS tách module sạch:**
  - CSS: `assets/css/tokens.css` (Light/Dark `[data-bs-theme]`), `assets/css/custom.css` (Apple components), `assets/css/print.css` (`@media print` hóa đơn).
  - JS: `assets/js/core/{theme,api,ui}.js`, `assets/js/storefront/*.js`, `assets/js/admin/*.js`.

### Quy trình thực thi chuẩn trên Codex (`Code-First → Push to Figma`)
1. Thực hiện tuần tự **Prompt 1 → Prompt 10** trong `docs/ui_prompts.md` (chốt kỹ **Prompt 1** cho Storefront và **Prompt 6** cho Admin Shell trước khi làm tiếp).
2. Kiểm tra trên Chrome (Light Mode, Dark Mode, Mobile `390px`), chạy `php -l` mọi file `.php` sau mỗi lượt, đảm bảo **0 link `#` chết, 0 ảnh vỡ, 0 lỗi tiếng Việt**.
3. Cuối cùng chạy **Prompt 11** để kiểm định tổng thể và đẩy sang Figma qua **Figma MCP (`generate_figma_design`)** lấy file `.fig` (`+1đ`).
