# Cài cơ sở dữ liệu nhfnpC trên XAMPP

1. Bật **Apache** và **MySQL** trong XAMPP, rồi mở **phpMyAdmin**.
2. Ở trang chủ phpMyAdmin, chọn **Import** và tải lên [install.sql](install.sql). File tự tạo database `nhanphanpc`, tạo 35 bảng rồi nạp dữ liệu demo.
3. Mở website. Đăng nhập quản trị tại `admin/login.php` bằng `admin@pcstore.vn`, hoặc đăng nhập cửa hàng bằng `kh1@pcstore.vn`. Mật khẩu tài khoản demo là `123456`.

Nếu dùng XAMPP Shell, chạy từ thư mục gốc của repo.

```sh
mysql -u root < database/install.sql
```

Thêm `-p` nếu tài khoản MySQL yêu cầu mật khẩu. Website mặc định kết nối `127.0.0.1:3306` với tài khoản `root` và mật khẩu rỗng, theo [config/database.php](../config/database.php). Nếu máy bạn dùng thông tin khác, cấu hình các biến môi trường tương ứng như `DB_PORT`, `DB_USER` và `DB_PASS`.

## Database đã có dữ liệu

`install.sql` dành cho máy chưa có database `nhanphanpc`. Nếu tên này đã tồn tại, MySQL báo lỗi ngay ở bước tạo database. Với dữ liệu cần giữ, sao lưu trước và chỉ chạy script tương ứng với phiên bản đang dùng.

| Script | Dùng khi |
|---|---|
| [upgrade_pdo_audit_fix.sql](migrations/upgrade_pdo_audit_fix.sql) | Database v3 cũ thiếu các cột hoặc ràng buộc do đợt chuyển sang PDO bổ sung. |
| [upgrade_serial_reservation_history.sql](migrations/upgrade_serial_reservation_history.sql) | Bảng `product_serials` chưa có cột `reservation_history`. |
| [update_demo_images.sql](migrations/update_demo_images.sql) | Bộ dữ liệu demo cũ còn đường dẫn ảnh trước khi chuyển sang tài nguyên local. Script chọn database `nhanphanpc`. |
| [upgrade_pc_gaming_curated_groups.sql](migrations/upgrade_pc_gaming_curated_groups.sql) | Database demo cũ dùng danh mục PC Gaming TTG trước khi gom nhóm. Script cập nhật danh mục và đưa các SKU cũ vào lưu trữ. |
| [upgrade_orders_location.sql](migrations/upgrade_orders_location.sql) | Bảng `orders` chưa có cột snapshot `shipping_province`, `shipping_district` và chỉ mục `idx_orders_location`. An toàn chạy lặp lại trên MySQL 8.0.16+ và MariaDB 10.4+, tự động backfill đơn `online` hợp lệ trước đó. |

Khi cần chạy script nâng cấp, chọn đúng database đích trong phpMyAdmin hoặc CLI trước khi import (ví dụ `mysql -u root nhanphanpc < database/migrations/upgrade_orders_location.sql`). Cài mới chỉ cần `install.sql`.

## Dữ liệu kiểm thử Top 5 khách hàng

`install.sql` tích hợp bộ dữ liệu kiểm thử cố định trong khoảng **`2026-11-26` → `2026-11-30`** (lọc theo ngày hoàn tất `completed_at`, không chồng lấn lô đơn tháng `2026-12`):

- **Top 5 đủ điều kiện (`completed` + `paid`) trong kỳ `2026-11-26..2026-11-30`:**
  1. `kh3@pcstore.vn` (Trần Minh Khôi): **32.780.000 ₫** (2 đơn: `ORD-20261126-0001` Online + `ORD-20261129-0002` POS)
  2. `kh4@pcstore.vn` (Nguyễn Thảo Vy): **27.890.000 ₫** (`ORD-20261127-0003`)
  3. `kh5@pcstore.vn` (Lê Hoàng Nam): **20.890.000 ₫** (`ORD-20261128-0004`)
  4. `kh6@pcstore.vn` (Phạm Gia Hân): **13.580.000 ₫** (`ORD-20261129-0005`, tạo `29/11`, hoàn tất `30/11`)
  5. `kh7@pcstore.vn` (Vũ Đức Thịnh): **9.680.000 ₫** (`ORD-20261130-0006`; không tính `ORD-20261130-0009` hoàn tất `03/12`)
- **Các ca đối chứng loại trừ:** `kh2@pcstore.vn` đứng thứ 6 trong kỳ với **5.440.000 ₫** (`ORD-20261128-0007`; không tính `ORD-20261125-0008` ngày `25/11`), `kh8@pcstore.vn` có đơn `ORD-20261127-0010` (`completed` nhưng `unpaid`) và `ORD-20261128-0011` (`cancelled`).
