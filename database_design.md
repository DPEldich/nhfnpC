# Thiết Kế Cơ Sở Dữ Liệu (v3) — Website Bán PC, Linh Kiện & Gaming Gear (PHP Thuần)

Tài liệu thiết kế CSDL **phiên bản v3** cho đồ án cá nhân bằng **PHP thuần (PDO) + MySQL 8.0.16+ / MariaDB 10.4+ (XAMPP/Laragon)**, đã đồng bộ chặt giữa **ràng buộc ở tầng CSDL** và **quy tắc transaction ở tầng PHP**.

> [!TIP]
> [database/install.sql](./database/install.sql) tạo database `nhanphanpc`, 35 bảng và nạp dữ liệu demo trong một lượt import. Hướng dẫn cài mới và các script dành cho database v3 đã có dữ liệu nằm trong [database/README.md](./database/README.md).
>
> **Cấu hình bắt buộc trên mỗi kết nối PDO:** Chạy `SET time_zone = '+07:00';` ngay sau `new PDO(...)` để mọi mốc `NOW()`, Flash Sale và báo cáo Thu Chi dùng đúng giờ Việt Nam.

### Phạm vi nghiệp vụ chốt cho đồ án cá nhân
* **1 kho cửa hàng**, **1 lần xuất bán (`order_sale`) cho mỗi đơn**, **trả hàng toàn phần** (tạo đúng 1 phiếu nhập đảo `customer_return`).
* **1 lần thu tiền** (`order_sale`) và tối đa **1 lần hoàn tiền toàn phần** (`order_refund`) cho mỗi đơn; tối đa **1 lần chi** cho mỗi phiếu nhập (`stock_import`).
* **Tối đa 1 ưu đãi cấp đơn** (`promotions`); **tối đa 1 hội thoại chat đang mở** cho mỗi tài khoản khách hàng.

---

## 1. Sơ Đồ ERD Tổng Quan (v3)

### Cụm A: Danh mục, Sản phẩm, Biến thể, PC ráp sẵn (theo SKU), Thông số & Build PC

```mermaid
erDiagram
    categories |o--o{ categories : "danh muc con"
    categories ||--o{ products : "chua"
    brands |o--o{ products : "thuoc hang"
    products ||--|{ product_variants : "co bien the SKU"
    products ||--o{ product_images : "co anh"
    product_variants |o--o{ product_images : "anh rieng cung SP"

    product_variants ||--o{ pc_prebuilt_items : "SKU bo PC cha"
    product_variants ||--o{ pc_prebuilt_items : "SKU linh kien le"

    categories ||--o{ category_attributes : "bo loc danh muc"
    attributes ||--o{ category_attributes : "gan danh muc"
    products ||--o{ product_attributes : "thong so SP"
    product_variants |o--o{ product_attributes : "thong so bien the"
    attributes ||--o{ product_attributes : "dinh nghia"

    users |o--o{ pc_builds : "luu cau hinh"
    pc_builds ||--o{ pc_build_items : "gom linh kien"
    product_variants ||--o{ pc_build_items : "duoc chon"

    categories {
        int id PK
        int parent_id FK
        varchar slug UK
        enum component_slot
    }
    products {
        bigint id PK
        int category_id FK
        enum product_type
        smallint warranty_months
        tinyint has_serial
        tinyint is_active
        timestamp deleted_at
    }
    product_variants {
        bigint id PK
        bigint product_id FK
        varchar sku UK
        decimal price
        decimal sale_price
        int stock_quantity
    }
    pc_prebuilt_items {
        bigint id PK
        bigint prebuilt_variant_id FK
        bigint component_variant_id FK
        enum slot_type
        int quantity
    }
    attributes {
        int id PK
        varchar code UK
        enum data_type
        tinyint is_multi_value
        tinyint is_compatibility_key
    }
    product_attributes {
        bigint id PK
        bigint product_id FK
        bigint variant_id FK
        int attribute_id FK
        varchar value_text
        decimal value_number
    }
    pc_build_items {
        bigint id PK
        bigint build_id FK
        enum slot_type
        bigint variant_id FK
        int quantity
        varchar single_slot "UK voi build_id"
    }
```

### Cụm B: Người dùng, Đơn hàng (Online + POS), Kho, Serial, Thu Chi, Bảo hành & Tương tác

```mermaid
erDiagram
    roles ||--o{ users : "phan cap priority"
    users ||--o{ user_addresses : "so dia chi"
    users ||--o| suppliers : "tai khoan NCC"
    roles |o--o{ promotions : "uu dai theo role"

    users |o--o{ orders : "khach dat mua"
    promotions |o--o{ orders : "ap dung 1 uu dai"
    orders ||--|{ order_items : "chi tiet don"
    order_items ||--o{ order_item_components : "snapshot PC"
    flash_sales ||--o{ flash_sale_items : "san pham sale"
    flash_sale_items |o--o{ order_items : "gia flash cung SKU"

    suppliers |o--o{ inventory_receipts : "nhap tu NCC"
    orders |o--o{ inventory_receipts : "xuat va hoan kho"
    inventory_receipts |o--o| inventory_receipts : "phieu dao reversal"
    inventory_receipts ||--|{ inventory_receipt_items : "chi tiet phieu"
    inventory_receipt_items |o--o{ inventory_receipt_items : "lo nhap goc cung SKU"
    inventory_receipt_items ||--o{ inventory_receipt_item_serials : "lich su serial"
    product_serials ||--o{ inventory_receipt_item_serials : "xuat nhap serial"

    suppliers ||--o{ product_serials : "nguon goc NCC"
    order_items |o--o{ product_serials : "serial ban le"
    order_item_components |o--o{ product_serials : "serial trong PC"

    orders |o--o{ financial_transactions : "thu va hoan tien"
    inventory_receipts |o--o{ financial_transactions : "chi nhap kho"

    inventory_receipt_items ||--o{ warranty_claims : "chung tu xuat ban"
    product_serials |o--o{ warranty_claims : "serial bao hanh"
    suppliers ||--o{ warranty_claims : "NCC xu ly"
    warranty_claims ||--o{ warranty_logs : "lich su trang thai"

    users ||--o{ posts : "NV viet tin"
    order_items ||--o| product_reviews : "bang chung mua"
    users ||--o{ product_questions : "hoi dap cung SP"
    users |o--o{ chat_conversations : "khach chat"
    chat_conversations ||--o{ chat_messages : "tin nhan"

    roles {
        int id PK
        varchar code UK
        int priority
    }
    users {
        bigint id PK
        int role_id FK
        varchar active_email UK
        enum status
        timestamp deleted_at
    }
    orders {
        bigint id PK
        varchar order_code UK
        enum order_channel
        decimal total_amount
        enum payment_status
        enum order_status
        varchar shipping_province
        varchar shipping_district
        datetime completed_at
        char pos_claim_token_hash UK
    }
    inventory_receipts {
        bigint id PK
        enum receipt_type
        enum reason
        bigint reversal_of_id UK
        bigint sale_order_once UK
    }
    inventory_receipt_items {
        bigint id PK
        bigint variant_id FK
        bigint origin_item_id FK
        bigint order_item_id FK
        bigint order_item_component_id FK
    }
    product_serials {
        bigint id PK
        varchar serial_code UK
        bigint variant_id FK
        bigint supplier_id FK
        enum status
    }
    financial_transactions {
        bigint id PK
        varchar event_key UK
        enum category "UK voi order_id/receipt_id"
        decimal amount
    }
    warranty_claims {
        bigint id PK
        bigint sale_receipt_item_id FK
        bigint variant_id FK
        bigint serial_id FK
        bigint open_serial_id UK
        bigint replacement_serial_id UK
        enum status
    }
```

---

## 2. Phân Tách Trách Nhiệm: Ràng Buộc CSDL vs Quy Tắc Transaction PDO

Để tránh hiểu nhầm phần nào DB tự chặn và phần nào code PHP **bắt buộc phải kiểm tra**, bảng dưới phân tách rõ 2 tầng:

| Nghiệp vụ | Ràng buộc khóa cứng ở CSDL (DDL) | Quy tắc bắt buộc trong Transaction PDO (PHP) |
| :--- | :--- | :--- |
| **Miền giá trị & Tiền** | `CHECK` giá/tồn/SL `>= 0` (`> 0`), `rating 1..5`, `end_at > start_at`, `line_total`, `total_amount`, `sold_count <= quantity_limit` | Tính lại `orders.subtotal = SUM(order_items.line_total)` từ các dòng đã chốt giá; tính tiền bằng số nguyên đồng hoặc `DECIMAL` trong SQL |
| **Phân quyền & Soft delete** | Cột sinh `active_email` / `active_phone` `UNIQUE` khi `deleted_at IS NULL`; `suppliers.user_id UNIQUE` | `ADMIN` block/xóa mềm `priority < 100`; `QLY` chỉ block `NV`/`KH` (không block `NCC`); kiểm tra lại `users.status = 'active' AND deleted_at IS NULL` trên mọi request; kiểm tra `role = 'NCC'` khi tạo đối tác |
| **PC ráp sẵn (BOM) & Vòng đời SP** | `pc_prebuilt_items` gắn `prebuilt_variant_id`, `CHECK (prebuilt_variant_id <> component_variant_id)`, `quantity > 0`; `products.deleted_at` | Kiểm tra **1 cấp**: SKU cha `prebuilt_pc` mới/chuyển loại/đổi SKU/đổi BOM bắt buộc có linh kiện đang bán `is_active = 1` và không cho xóa trắng BOM đã có (riêng SKU cũ thiếu BOM được sửa metadata/ảnh nhưng `stock_quantity` bị ép `0`, không bán online). Gỡ sản phẩm kiểm tra lại dưới khóa theo thứ tự: đã có trong đơn (kể cả chờ/hủy) $\rightarrow$ chỉ ẩn `is_active = 0`; đang Flash Sale mở hoặc nằm trong BOM PC đang bán $\rightarrow$ chặn; có lịch sử kho/serial/Flash Sale cũ/BOM đã ẩn $\rightarrow$ xác nhận xóa mềm (`deleted_at`); sạch phụ thuộc $\rightarrow$ xóa cứng |
| **Phiếu kho & Serial** | `ck_receipt_sources` (đúng chiều import/export & nguồn), `sale_order_once UNIQUE` (1 phiếu xuất/đơn), `reversal_of_id UNIQUE`, FK kép `(origin_item_id, variant_id)` & trên `inventory_receipt_item_serials`, `ck_serial_links` | Khóa & xác thực `reversal_of_id` đúng là phiếu `export` + `order_sale` của cùng đơn trước khi lập `customer_return`; khóa các lô nhập theo `id ASC` dưới `READ COMMITTED` để kiểm tra số dư từng lô trước khi gắn `origin_item_id` (tách dòng nếu lấy từ nhiều lô); kiểm tra đơn header khớp dòng bán và số serial bằng SL bán |
| **Flash Sale & Ưu đãi** | FK kép `(flash_sale_item_id, variant_id)` trên `order_items`, `fk_promotions_role` `ON DELETE RESTRICT`, `ck_promotions_valid` | Đặt `READ COMMITTED` trước `beginTransaction()`, khóa `flash_sale_items ... FOR UPDATE` rồi mới đọc `SELECT SUM(...)` theo `customer_id`; chặn 2 đợt flash trùng giờ trên cùng SKU; chỉ 1 ưu đãi NV `is_auto_apply = 1` hiệu lực cùng lúc; ưu đãi NV xét theo **người mua (`customer_id`)**, không xét thu ngân POS |
| **Thu Chi** | `event_key UNIQUE`, `UNIQUE(category, order_id)`, `UNIQUE(category, inventory_receipt_id)`, `ck_fin_direction`, `ck_fin_src`, FK `ON DELETE RESTRICT` | Ghi sổ và đổi `payment_status` trong **cùng transaction** sau khi xác nhận tiền thực thu/thực hoàn; bỏ qua ghi dòng thu cho đơn 0đ; phiếu nhập đã chốt không sửa số cũ mà lập chứng từ điều chỉnh |
| **Bảo hành 3 bên** | `sale_receipt_item_id NOT NULL`, FK kép theo `variant_id` cho cả `sale_receipt_item_id`, `serial_id`, `replacement_serial_id`; `open_serial_id UNIQUE`; `replacement_serial_id UNIQUE`; `ck_warranty_replace` | Đặt `READ COMMITTED`, xác thực chủ đơn (hoặc `pos_claim_token_hash`), đơn `completed` + `paid`, còn hạn; hàng có serial bắt buộc `status = 'sold'` và đang gắn đúng dòng bán; hàng không serial khóa `inventory_receipt_items` rồi đếm số phiếu mở hiện hành; sửa xong cùng chiếc chuyển `warranty_processing -> sold`; đổi mới sao chép **cả `warranty_start_date` và `warranty_end_date`**; kiểm tra trạng thái cũ + quyền NCC và ghi `warranty_logs` |
| **Build PC & EAV** | FK kép `(variant_id, product_id)`, `UNIQUE(product_id, attribute_id, variant_scope, value_text)`, `single_slot UNIQUE(build_id, single_slot)`, `ck_build_single_qty` | Khóa `product` khi cập nhật EAV để thuộc tính đơn (`is_multi_value = 0`) chỉ có 1 giá trị/phạm vi và thuộc tính số dùng `value_number` làm nguồn chuẩn; kiểm tra SKU đúng loại khe trong `categories.component_slot` |
| **Giỏ hàng, Địa chỉ & Checkout Online** | `carts.version`, `carts.coupon_code`, `UNIQUE(customer_id, checkout_token)` và `UNIQUE(customer_id, cart_version_snapshot)` trên `orders`; `orders.shipping_province`, `orders.shipping_district` & `idx_orders_location`; `revision` tăng đơn điệu trên `users`, `products`, `pc_builds` | Khóa chủ sở hữu `users` (`FOR UPDATE`) **trước tiên** cho mọi thao tác địa chỉ (`add`/`edit`/`default`/`delete`), giỏ hàng (kể cả giỏ đầu tiên chưa có dòng `carts`) và đặt đơn Online; thứ tự khóa cố định: `users` $\rightarrow$ `carts` $\rightarrow$ `user_addresses` $\rightarrow$ `orders`; kiểm tra quote/tồn/quota trên trạng thái đã khóa, chuẩn hóa đồng nhất snapshot `shipping_province` / `shipping_district` cho đơn Online (giữ `NULL` cho POS và nguyên chuỗi in `shipping_address`), lưu địa chỉ (nếu chọn) + xóa giỏ & tăng `carts.version` trong **cùng 1 transaction** |
| **Đánh giá & Chat** | `UNIQUE(order_item_id)` trên `product_reviews`; `ck_chat_owner`, `open_customer_id UNIQUE` trên `chat_conversations` | Ghi review bằng `INSERT ... SELECT` xác thực chủ đơn + `completed` + `paid` + đúng `product_id`; xác thực quyền trên hội thoại chat và khóa `chat_conversations` trước khi ghi tin nhắn |

---

## 3. Quy Trình Nghiệp Vụ & Transaction Chuẩn (PHP PDO)

### 3.1. Luồng Giá, Flash Sale & Ưu Đãi NV (Chống cộng dồn sai & chống vượt `max_per_user`)
1. Giá thường của SKU = `COALESCE(sale_price, price)`.
2. **Flash Sale** chỉ áp dụng cho kênh `online`, đang trong khung `[start_at, end_at)`, còn hạn mức và `flash_price < giá thường`.
   * **Bắt buộc đặt mức cô lập `READ COMMITTED` trước khi mở transaction checkout** để tránh trường hợp `REPEATABLE READ` (mặc định của InnoDB) đọc snapshot cũ ở câu `SELECT SUM(...)` dẫn tới vượt `max_per_user`:
     ```php
     $pdo->exec('SET TRANSACTION ISOLATION LEVEL READ COMMITTED');
     $pdo->beginTransaction();
     ```
   * Khóa dòng `SELECT id FROM flash_sale_items WHERE id = ? FOR UPDATE`.
   * Sau khi đã giữ khóa, gộp tổng số lượng cùng SKU trong đơn và đọc tổng đã mua hiện hành của `customer_id` (từ các đơn chưa hủy, trạng thái đã chiếm quota) $\rightarrow$ kiểm tra `da_mua + moi <= max_per_user` (bắt buộc đăng nhập khi mua Flash Sale giới hạn theo người).
   * Cập nhật có điều kiện: `UPDATE flash_sale_items SET sold_count = sold_count + ? WHERE id = ? AND CAST(sold_count AS SIGNED) + ? <= quantity_limit`.
3. Sau khi chốt `unit_price` và `subtotal = SUM(line_total)`, áp tối đa **1 ưu đãi cấp đơn (`promotions`)**:
   * Nếu `customer_id` có role `NV` $\rightarrow$ tự áp chương trình `applicable_role_id = NV` và `is_auto_apply = 1` *(lưu ý: luôn kiểm tra role của **người mua**, không lấy role của thu ngân POS `staff_id`)*.
   * Nếu không thuộc diện ưu đãi NV $\rightarrow$ khách có thể nhập tối đa 1 voucher hợp lệ (`code`).
   * Cập nhật `UPDATE promotions SET used_count = used_count + 1 WHERE id = ? AND is_active = 1 AND start_at <= NOW() AND NOW() < end_at AND (usage_limit IS NULL OR used_count < usage_limit)`.
   * Giới hạn `discount_amount <= subtotal`, cộng `shipping_fee` sau cùng.

### 3.2. Luồng 3 Mốc Kho: Chờ duyệt (`pending`) $\rightarrow$ Giữ hàng (`confirmed`) $\rightarrow$ Xuất kho / Hủy / Trả

> [!IMPORTANT]
> **Quy ước trạng thái bắt buộc:**
> * `pending`: Đơn mới tạo, **chưa** trừ `stock_quantity`, **chưa** giữ `product_serials`, **chưa** tăng quota `flash_sale_items.sold_count` / `promotions.used_count`.
> * `confirmed`: **Đã** trừ tồn, **đã** giữ serial (`reserved`) và **đã** chiếm quota trong cùng một transaction chuyển `pending -> confirmed`.
> * **Hủy `pending`**, **Hủy `confirmed` trước khi xuất kho** và **Trả hàng sau khi đã xuất kho** là **3 nhánh xử lý riêng biệt**.

#### Mốc 1 — Xác nhận đơn Online (`pending -> confirmed`: Giữ hàng & chiếm quota)
Trong 1 transaction PDO (`SET TRANSACTION ISOLATION LEVEL READ COMMITTED`), khóa đơn (`FOR UPDATE`, xác nhận `order_status = 'pending'`), khóa tất cả `variant_id` theo thứ tự `id ASC` (gom chung nhu cầu nếu 1 SKU vừa xuất hiện ở dòng lẻ vừa nằm trong `pc_prebuilt_items`):
1. Với mỗi dòng `prebuilt_pc`, khóa SKU cha, kiểm tra cấu hình 1 cấp hợp lệ (`is_active = 1`), ghi snapshot vào `order_item_components` (đã nhân số bộ).
2. Chiếm quota Flash Sale / Promotion theo mục 3.1.
3. Trừ tồn bán được & giữ serial có điều kiện (kiểm tra `rowCount() === 1`, thiếu là `rollBack()`):
   ```sql
   UPDATE product_variants
   SET stock_quantity = stock_quantity - ?
   WHERE id = ? AND stock_quantity >= ?;

   -- Voi dong ban le (doi thanh order_item_component_id neu la linh kien trong PC)
   -- Dong thoi noi them su kien {'event':'reserved','order_id':...,'order_item_id':...,'order_item_component_id':...,'at':DB NOW(),'actor_id':...} vao `reservation_history` tren dong da khoa FOR UPDATE
   UPDATE product_serials
   SET status = 'reserved', order_item_id = ?, reservation_history = ?
   WHERE id = ? AND variant_id = ? AND status = 'in_stock'
     AND order_item_id IS NULL AND order_item_component_id IS NULL;
   ```
4. Đổi `orders.order_status = 'confirmed'`. *(Chưa lập phiếu xuất kho `inventory_receipts` ở bước này; cột JSON `product_serials.reservation_history` giữ nguyên `NULL` với dữ liệu demo cũ và chỉ ghi nhận các lần giữ/giải phóng mới theo transaction, được bổ sung an toàn qua [upgrade_serial_reservation_history.sql](./database/migrations/upgrade_serial_reservation_history.sql)).*

#### Mốc 2 — Xuất kho & Bàn giao (Online khi chuyển `confirmed -> shipping/completed`)
Trong transaction `READ COMMITTED`:
1. Lập **đúng 1 phiếu xuất** `inventory_receipts` (`receipt_type = 'export'`, `reason = 'order_sale'`, `order_id = ?` — được `sale_order_once UNIQUE` bảo vệ).
2. Ghi `inventory_receipt_items` cho từng dòng bán lẻ / dòng linh kiện bộ:
   * **Với SKU `has_serial = 0` có bảo hành (truy nguồn theo lô nhập):**
     1. Khóa các dòng lô nhập (`ir.reason = 'supplier_import'`) của `variant_id` theo thứ tự `iri.id ASC` (`FOR UPDATE`).
     2. Tính số dư hiện hành của từng lô:
        $$\text{Số dư lô} = \text{SL nhập của lô} - \sum \text{SL đã xuất từ lô} + \sum \text{SL hàng trả đạt kiểm tra gắn lại lô}$$
     3. Phân bổ FIFO theo các lô còn số dư `> 0`; nếu lô đầu không đủ thì **tách nhiều dòng `inventory_receipt_items`** tương ứng với từng `origin_item_id` (tuyệt đối không xuất vượt số lượng của một lô).
3. Chuyển các serial đã giữ (`reserved`) sang `status = 'sold'`, cập nhật `warranty_start_date = CURDATE()`, `warranty_end_date = DATE_ADD(CURDATE(), INTERVAL warranty_months MONTH)` và ghi vết vào `inventory_receipt_item_serials`.
4. **Không trừ `stock_quantity` lần 2** vì tồn bán được đã giảm ở Mốc 1.

#### Kênh POS Offline (Gộp Mốc 1 + Mốc 2 + Thu tiền trong cùng 1 transaction `READ COMMITTED`)
* NV nhập `serial_code` (khớp chiếc đang `in_stock`) hoặc nhập `sku` (chọn serial còn hàng bằng `FOR UPDATE` theo thứ tự ID và xác nhận mã chiếc giao thật; với hàng `has_serial = 0` có bảo hành thì phân bổ số dư lô như Mốc 2).
* Trong cùng 1 transaction: tạo `orders` (`order_channel = 'offline_pos'`, `staff_id = NV`, `payment_status = 'paid'`, `order_status = 'completed'`) $\rightarrow$ trừ `stock_quantity` $\rightarrow$ tạo phiếu xuất `order_sale` + `inventory_receipt_items` + `inventory_receipt_item_serials` $\rightarrow$ chuyển thẳng serial `in_stock -> sold` kèm ngày bắt đầu & hết hạn bảo hành $\rightarrow$ ghi dòng Thu `sale:<order_id>` vào `financial_transactions`.
* Nếu là khách vãng lai (`customer_id IS NULL`), sinh mã bí mật ngẫu nhiên in lên hóa đơn và lưu `SHA-256` vào `orders.pos_claim_token_hash`.

#### Nhánh A — Hủy đơn TRƯỚC khi xuất kho (Online chưa có phiếu `order_sale`)
Khóa đơn (`SELECT order_status FROM orders WHERE id = ? FOR UPDATE`) và kiểm tra trạng thái hiện tại — **KHÔNG tạo phiếu nhập đảo (`customer_return`)**:
* **Đã là `cancelled`:** Idempotent — trả kết quả đã xử lý, sửa **0 dòng**.
* **`pending -> cancelled`:** **Chỉ đổi `order_status = 'cancelled'`** (tuyệt đối **không** cộng `stock_quantity`, không giải phóng serial, không trả quota vì `pending` chưa hề giữ).
* **`confirmed -> cancelled` (xác nhận chưa có phiếu `order_sale`):** Đổi `order_status = 'cancelled'`, chuyển các serial đang `reserved` về `in_stock` (set `order_item_id = NULL`, `order_item_component_id = NULL` và nối thêm sự kiện `released` kèm `order_id`, dòng/thành phần, `NOW()` từ DB vào `reservation_history` trong cùng cập nhật có điều kiện trên dòng đã khóa `FOR UPDATE`; hủy lặp lại là idempotent nên không nhân bản lịch sử), cộng lại `stock_quantity` từ snapshot `order_items` / `order_item_components`, và trả quota `flash_sale_items.sold_count` + `promotions.used_count` đúng 1 lần trong cùng transaction.

#### Nhánh B — Trả hàng SAU khi đã xuất kho (Đơn đã có phiếu `order_sale`)
1. **Bắt buộc khóa & xác thực đúng phiếu xuất bán của cùng đơn trước khi tạo phiếu đảo** (chặn trỏ nhầm `reversal_of_id` sang phiếu `supplier_import` hoặc phiếu đơn khác):
   ```sql
   SELECT id FROM inventory_receipts
   WHERE id = ? AND order_id = ? AND receipt_type = 'export' AND reason = 'order_sale'
   FOR UPDATE;
   ```
   *(Nếu trả về 0 dòng $\rightarrow$ `rollBack()` và dừng transaction).*
2. Lập phiếu nhập đảo `inventory_receipts` (`receipt_type = 'import'`, `reason = 'customer_return'`, `order_id = ?`, `reversal_of_id = <export_receipt_id>`) dựa trên **snapshot `order_items` / `order_item_components` và phiếu xuất gốc** (tuyệt đối không đọc từ `pc_prebuilt_items` hiện tại).
3. Serial trả về đưa vào `quarantine` để kiểm tra kỹ thuật và ghi vào `inventory_receipt_item_serials`; **chỉ cộng lại `stock_quantity` bán được** cho hàng đạt kiểm tra sau khi nhận hàng thật. Với hàng không serial đạt kiểm tra, gắn lại đúng `origin_item_id` của lô xuất gốc để chỉ cộng lại đúng số dư lô đó.
4. Đơn đã giao rồi trả lại vẫn tính vào quota Flash Sale / Promotion; review liên quan chuyển sang `hidden` ngay trong cùng transaction trả hàng thành công (thao tác hoàn tiền tiếp theo giữ bước ẩn review ở dạng idempotent; trả hàng thất bại sẽ rollback toàn bộ và giữ nguyên review).

#### Thứ tự khóa chuẩn (Lock Order) chống Deadlock
* **Nhánh tài khoản / giỏ hàng / sổ địa chỉ / Checkout Online:** `users (id)` $\rightarrow$ `carts (user_id)` $\rightarrow$ `user_addresses (user_id, id ASC)` $\rightarrow$ `orders`.
* **Nhánh vận hành kho / đơn hàng / POS / sản phẩm / khuyến mãi / bảo hành:** `orders (id)` $\rightarrow$ `products (id ASC)` $\rightarrow$ `product_variants (id ASC)` $\rightarrow$ `inventory_receipts (id ASC)` $\rightarrow$ `inventory_receipt_items (id ASC)` $\rightarrow$ `product_serials (id ASC)` $\rightarrow$ `promotions (id ASC)` $\rightarrow$ `flash_sale_items (id ASC)` (riêng tạo Flash Sale khóa `product_variants` theo `id ASC` trước khi kiểm tra trùng giờ; tạo ưu đãi tự động theo role khóa `roles (id)`).

---

### 3.3. Quy Trình Bảo Hành 3 Bên (`KH` $\rightarrow$ `NV` $\rightarrow$ `NCC`)

Nguồn chứng minh duy nhất của mọi phiếu bảo hành là **`warranty_claims.sale_receipt_item_id`** (trỏ tới dòng phiếu xuất bán gốc). Mọi transaction mở phiếu chạy dưới **`READ COMMITTED`**:
```php
$pdo->exec('SET TRANSACTION ISOLATION LEVEL READ COMMITTED');
$pdo->beginTransaction();
```

1. **Mở phiếu bảo hành (KH gửi online hoặc NV lập tại quầy):**
   * **Xác thực quyền:** Nếu đơn có `customer_id`, phải khớp tài khoản đang đăng nhập (hoặc NV đang đứng quầy); nếu là đơn POS vãng lai (`customer_id IS NULL`), phải khớp `pos_claim_token_hash` từ mã bí mật in trên hóa đơn.
   * **Xác thực điều kiện & khóa dòng xuất:**
     ```sql
     SELECT iri.id, iri.variant_id, iri.quantity, iri.origin_item_id,
            iri.order_item_id, iri.order_item_component_id,
            ir.order_id, o.customer_id, o.order_status, o.payment_status
     FROM inventory_receipt_items iri
     JOIN inventory_receipts ir ON ir.id = iri.receipt_id
     JOIN orders o ON o.id = ir.order_id
     WHERE iri.id = ? AND ir.reason = 'order_sale'
     FOR UPDATE;
     ```
     Kiểm tra `order_status = 'completed'`, `payment_status = 'paid'`, còn trong hạn bảo hành.
   * **Trường hợp hàng có serial (`has_serial = 1`):**
     * **Chứng minh nguồn gốc:** `serial_id` thuộc lần xuất `sale_receipt_item_id` (tồn tại trong `inventory_receipt_item_serials`) **hoặc** là `replacement_serial_id` của một phiếu bảo hành trước cùng `sale_receipt_item_id`.
     * **Kiểm tra điều kiện hiện hành:** Khóa dòng `product_serials ... FOR UPDATE` và bắt buộc thỏa đồng thời:
       * `status = 'sold'` *(chặn tuyệt đối serial cũ đã `returned_to_supplier`, `defective`, `quarantine` hoặc đang xử lý)*.
       * Liên kết bán hiện tại của serial (`order_item_id` hoặc `order_item_component_id`) **khớp đúng** dòng bán của `sale_receipt_item_id` đang xác thực.
       * `CURDATE() <= warranty_end_date`.
     * Lấy `supplier_id` từ `product_serials.supplier_id`, chuyển serial sang `warranty_processing`, tạo `warranty_claims` (`open_serial_id` UNIQUE tự chặn mở trùng) + ghi dòng đầu vào `warranty_logs`.
   * **Trường hợp hàng không serial (`has_serial = 0`):**
     * Sau khi đã giữ khóa `FOR UPDATE` trên `sale_receipt_item_id` (dưới `READ COMMITTED`), đếm số phiếu chưa đóng hiện hành (`status NOT IN ('completed','rejected')`) của `sale_receipt_item_id`; chỉ cho mở nếu `open_count < quantity`.
     * Lấy `supplier_id` từ phiếu nhập của lô nguồn `origin_item_id`; lấy hạn bảo hành từ snapshot `order_items` / `order_item_components`.
2. **Luồng chuyển trạng thái & Phân quyền (mọi bước đều kiểm tra `WHERE id = ? AND status = :old_status` và ghi `warranty_logs` cùng transaction):**
   * **NV tiếp nhận & gửi hãng:** `submitted` $\rightarrow$ `received_by_staff` (gán `received_by_staff_id`) $\rightarrow$ `sent_to_supplier`. Hàng tiếp nhận nằm ở trạng thái xử lý bảo hành, **không cộng vào `stock_quantity`**.
   * **NCC đăng nhập xử lý:** Chỉ cho phép user role `NCC` cập nhật các phiếu thỏa `supplier_id = :current_supplier_id` và phiếu đã qua bước `sent_to_supplier`:
     `sent_to_supplier` $\rightarrow$ `supplier_received` $\rightarrow$ `supplier_processing` $\rightarrow$ `supplier_returned` (ghi `supplier_note`).
   * **NV trả khách (`ready_for_pickup -> completed`):**
     * **Ca sửa xong trả lại cùng chiếc:** Đổi `product_serials.status`: `warranty_processing -> sold` trong cùng transaction hoàn tất phiếu.
     * **Ca đổi mới sang serial khác:** Thực hiện theo mục 3 ngay bên dưới.
3. **Luồng đổi mới sang Serial khác (`replacement_serial_id`):**
   * Khóa cả `serial_id` (cũ) và `replacement_serial_id` (mới); kiểm tra cùng `variant_id`, serial mới chưa từng gắn đơn khác.
   * Lập phiếu nhập đổi bảo hành (`reason = 'warranty_replacement'`) — **KHÔNG tăng `stock_quantity` bán được**.
   * Chuyển serial cũ sang `returned_to_supplier` hoặc `defective` (giữ hoặc tháo liên kết bán nhưng trạng thái khác `'sold'` nên không bao giờ mở lại bảo hành được).
   * Serial mới nhập vào `quarantine` (2 ngày bảo hành ban đầu rỗng); khi bàn giao cho khách, gắn sang `order_item_id` / `order_item_component_id` gốc với trạng thái `sold` và **sao chép CẢ `warranty_start_date` LẪN `warranty_end_date` từ serial cũ** (bắt buộc chép cả 2 cột để thỏa `ck_serial_dates`).

---

### 3.4. Quy Tắc Ghi Sổ & Báo Cáo Thu Chi (`financial_transactions`)

| Sự kiện | `type` | `category` | `event_key` | Chứng từ liên kết | Quy tắc transaction PDO |
| :--- | :--- | :--- | :--- | :--- | :--- |
| Thu tiền đơn hàng | `income` | `order_sale` | `sale:<order_id>` | `order_id` | Chỉ ghi sau khi xác nhận tiền thực nhận; đổi `orders.payment_status = 'paid'` trong **cùng transaction**; đơn `total_amount = 0` không ghi dòng tiền (`amount > 0`) |
| Hoàn tiền đơn hàng | `expense` | `order_refund` | `refund:<order_id>` | `order_id` | Chỉ ghi khi đơn từng `paid` và tiền đã thực hoàn; đổi `payment_status = 'refunded'` cùng transaction (độc lập thời điểm với nhập hàng trả) |
| Thanh toán phiếu nhập NCC | `expense` | `stock_import` | `import:<receipt_id>` | `inventory_receipt_id` | Ghi khi xác nhận thanh toán phiếu `supplier_import`; phiếu đã ghi sổ không sửa trực tiếp số tiền mà lập chứng từ điều chỉnh |
| Thu/Chi khác của cửa hàng | `income` / `expense` | `other_income` / `operating_expense` | `manual:<uuid>` | Cả 2 đều `NULL` | QLY nhập chi phí điện, mặt bằng, lương... |

* **Hủy đơn chưa thu tiền (`payment_status = 'unpaid'`):** Không ghi dòng nào vào `financial_transactions`, chỉ xử lý đơn, kho và quota.
* **Khóa chống ghi trùng 2 lớp:** `event_key UNIQUE` chặn retry lặp; `UNIQUE(category, order_id)` và `UNIQUE(category, inventory_receipt_id)` chặn 2 luồng code khác nhau đặt tên `event_key` khác nhau ghi đúp cho cùng chứng từ.
* **Truy vấn thống kê theo kỳ** (tính `[start_dt, end_dt)` ở PHP theo múi giờ `+07:00` để ăn trọn `idx_fin_tx_date_type`; lưu ý `tổng thu - tổng chi` là **dòng tiền ròng**, khác với báo cáo doanh thu / lợi nhuận gộp):
  ```sql
  SELECT type, SUM(amount) AS total
  FROM financial_transactions
  WHERE transaction_date >= ? AND transaction_date < ?
  GROUP BY type;
  ```

---

### 3.5. Đánh Giá Sau Mua (`product_reviews`)
Luôn ghi đánh giá bằng 1 câu `INSERT ... SELECT` lấy `user_id` từ session (cột `order_item_id` đóng vai trò bằng chứng đã mua):
```sql
INSERT INTO product_reviews (product_id, user_id, order_item_id, rating, comment)
SELECT pv.product_id, o.customer_id, oi.id, ?, ?
FROM order_items oi
JOIN orders o ON o.id = oi.order_id
JOIN product_variants pv ON pv.id = oi.variant_id
WHERE oi.id = ?
  AND o.customer_id = ?
  AND o.order_status = 'completed'
  AND o.payment_status = 'paid'
  AND pv.product_id = ?;
```
* **Chính sách nhất quán:** Mua bộ PC ráp sẵn $\rightarrow$ đánh giá bộ PC; đơn POS có gắn `customer_id` $\rightarrow$ đánh giá như Online; đơn POS vãng lai chỉ được đánh giá sau khi khách nhận đơn về tài khoản qua `pos_claim_token_hash` (nếu triển khai); khi trả hàng thành công $\rightarrow$ chuyển review tương ứng sang `hidden` ngay trong cùng transaction (hoàn tiền vẫn giữ bước ẩn review idempotent, và truy vấn hiển thị chỉ cho hiện review thuộc đơn `completed` + `paid` chưa trả hàng).

---

### 3.6. Build PC Kiểm Tra Tương Thích & Chuẩn Hóa EAV
* **Chuẩn hóa khi QLY lưu EAV:** Khóa dòng `products` (`FOR UPDATE`), đọc `attributes.data_type` và `is_multi_value`:
  * `is_multi_value = 0` $\rightarrow$ mỗi phạm vi `(product_id, attribute_id, variant_scope)` chỉ giữ đúng 1 dòng.
  * `data_type = 'number'` $\rightarrow$ dùng `value_number` làm nguồn chuẩn và đồng bộ chuỗi số vào `value_text` (hiển thị ghép `attributes.unit`).
* **3 mức kết quả kiểm tra Build PC** (tải toàn bộ thông số trong 1 query theo lô, ưu tiên dòng có `variant_id` trước rồi mới fallback `variant_id IS NULL`):
  * **Xung đột (Đỏ):**
    * `cpu.socket != mainboard.socket` hoặc `cpu.socket` không nằm trong tập `cooler.supported_socket`.
    * `mainboard.ram_type != ram.ram_type`.
    * `SUM(ram_item.quantity * ram.ram_modules_per_kit) > mainboard.ram_slots`.
    * `SUM(ram_item.quantity * ram.ram_capacity_gb) > mainboard.ram_max_gb` *(quy ước `ram_capacity_gb` là dung lượng **mỗi kit** trước khi nhân `quantity`)*.
    * `mainboard.form_factor` không nằm trong tập `case.supported_form_factor`.
    * `vga.gpu_length_mm > case.gpu_max_length_mm` hoặc `cooler.cooler_height_mm > case.cooler_max_height_mm`.
    * Số ổ SSD M.2 vượt `mainboard.m2_slots`.
  * **Cảnh báo / Cần xác minh (Vàng):**
    * `psu.psu_wattage < (cpu.tdp_watt + vga.tdp_watt + 150)`.
    * `ram.ram_speed_mt_s` vượt chuẩn JEDEC mặc định (cần bật XMP/EXPO & kiểm tra QVL).
    * Khe M.2 thiếu thông số giao tiếp/chiều dài/chia lane PCIe, cần cập nhật BIOS, hoặc độ dày radiator nước ảnh hưởng clearance VGA.
  * **Tương thích (Xanh):** Đạt tất cả tiêu chí đã kiểm tra và đủ thông số.

---

### 3.7. Bong Bóng Chat KH $\leftrightarrow$ NV (AJAX Polling)
* **Phân quyền:** Trước khi polling hoặc gửi tin, luôn xác thực khách khớp `customer_id` (hoặc `guest_token` hợp lệ trong cookie/session) hoặc NV hợp lệ.
* **Nhận hội thoại (chống 2 NV cùng giành):**
  ```sql
  UPDATE chat_conversations
  SET assigned_staff_id = ?
  WHERE id = ? AND status = 'open' AND assigned_staff_id IS NULL;
  ```
* **Gửi tin nhắn:** Khóa dòng `chat_conversations ... FOR UPDATE` trước khi `INSERT INTO chat_messages` (lấy `sender_id` & `sender_type` từ session) và cập nhật `last_message_at = NOW()` trong cùng transaction để thứ tự `id` không bao giờ commit ngược khi polling `WHERE conversation_id = ? AND id > ? ORDER BY id LIMIT 50`.
* **Khi khách vãng lai đăng nhập:** Khóa user và hội thoại liên quan trong transaction:
  * Nếu tài khoản **chưa** có hội thoại `open` $\rightarrow$ `UPDATE chat_conversations SET customer_id = ?, guest_token = NULL WHERE id = ?`.
  * Nếu tài khoản **đã** có hội thoại `open` $\rightarrow$ giữ nguyên hội thoại đang mở của tài khoản, và đóng hội thoại vãng lai kèm xóa token: `UPDATE chat_conversations SET customer_id = ?, guest_token = NULL, status = 'closed' WHERE id = ?` *(bắt buộc đặt `guest_token = NULL` trong cùng câu `UPDATE` để thỏa `ck_chat_owner`)*.

---

## 4. Bộ 7 Kịch Bản Test Nghiệm Thu & Hồi Quy Trước Khi Bảo Vệ Đồ Án

1. **Hủy Online `pending` vs `confirmed` (trước xuất kho) & gọi hủy lặp:**
   * *Ca `pending`:* Tạo đơn `pending` (chưa giữ hàng) $\rightarrow$ hủy $\rightarrow$ tồn kho và quota **không tăng/không đổi**.
   * *Ca `confirmed`:* Nhập 2 linh kiện có serial $\rightarrow$ xác nhận đơn bộ PC (`pending -> confirmed`, tồn giảm về 1, serial `reserved`, chưa có phiếu xuất) $\rightarrow$ hủy $\rightarrow$ tồn trở về 2, serial về `in_stock` (không gắn đơn), 0 phiếu đảo, 0 dòng thu/chi $\rightarrow$ gửi request hủy lần 2 phải sửa **0 dòng**.
2. **POS và Online tranh chiếc cuối:** Còn đúng 1 chiếc `in_stock` $\rightarrow$ 2 request (Online & POS) cùng checkout $\rightarrow$ bên thắng sửa đúng 1 dòng kho và 1 dòng serial, bên thua rollback sạch (0 dòng kho, 0 dòng serial bị sửa).
3. **Bảo hành linh kiện trong bộ PC đổi sang serial mới & trả lại cùng chiếc:**
   * Bán 1 bộ PC $\rightarrow$ tạo phiếu bảo hành linh kiện từ `sale_receipt_item_id` $\rightarrow$ NV nhận & gửi NCC $\rightarrow$ NCC đăng nhập đổi `replacement_serial_id` cùng SKU $\rightarrow$ bàn giao khách: `stock_quantity` bán được không tăng, serial cũ ở `returned_to_supplier`/`defective`, serial mới gắn đúng `order_item_component_id` cũ và kế thừa **cả `warranty_start_date` lẫn `warranty_end_date`**, `warranty_logs` đủ từng mốc.
   * *Ca sửa trả lại cùng chiếc:* khi `ready_for_pickup -> completed`, serial chuyển `warranty_processing -> sold`.
4. **Chặn mở lại bảo hành trên serial đã đổi trả NCC:** Sau ca 3, dùng đúng chủ đơn, đúng SKU, đúng `sale_receipt_item_id` để mở phiếu mới bằng **serial cũ** (đang `returned_to_supplier`) $\rightarrow$ transaction **phải từ chối** do vi phạm điều kiện `status = 'sold'`.
5. **Chống vượt `max_per_user` Flash Sale dưới `READ COMMITTED`:** Flash Sale đặt `max_per_user = 1` $\rightarrow$ request B mở giao dịch `READ COMMITTED` trước, request A mua 1 chiếc và commit, sau đó B lấy `FOR UPDATE` trên `flash_sale_items` và chạy `SELECT SUM(...)` $\rightarrow$ B phải đọc thấy tổng đã mua = 1 và từ chối (không cho mua chiếc thứ 2).
6. **Xuất kho không serial theo số dư từng lô (`origin_item_id`):** Nhập 1 chiếc `has_serial = 0` từ NCC A (lô A) và 1 chiếc từ NCC B (lô B) $\rightarrow$ xuất 2 đơn liên tiếp (hoặc 1 đơn SL 2) dưới `READ COMMITTED` + khóa lô theo `id ASC` $\rightarrow$ đơn 1 gắn lô A, đơn 2 bắt buộc phân bổ sang lô B (tuyệt đối không xuất 2 chiếc trên lô A có số lượng 1).
7. **Chặn lập phiếu `customer_return` trỏ sai `reversal_of_id`:** Thử gửi yêu cầu trả hàng trỏ `reversal_of_id` vào 1 phiếu `supplier_import` (hoặc phiếu xuất của đơn khác) $\rightarrow$ bước xác thực `SELECT ... WHERE id = ? AND order_id = ? AND receipt_type = 'export' AND reason = 'order_sale' FOR UPDATE` trả về 0 dòng và rollback sạch.
