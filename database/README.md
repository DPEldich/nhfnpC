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

Khi cần chạy script nâng cấp, chọn đúng database đích trong phpMyAdmin trước khi mở **Import**. Cài mới chỉ cần `install.sql`.
