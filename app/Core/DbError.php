<?php
declare(strict_types=1);

namespace App\Core;

use DomainException;
use PDOException;
use Throwable;

/**
 * Chuyen doi ma loi rang buoc MySQL/MariaDB thanh DomainException tieng Viet ro nghia.
 * Cac loi cu phap / he thong thuc su van duoc nem lai PDOException de de phat hien.
 */
final class DbError
{
    public static function translate(PDOException $e): Throwable
    {
        $code = (int) ($e->errorInfo[1] ?? 0);
        $msg = $e->getMessage();

        if ($code === 1062) {
            return new DomainException(self::duplicateMessage($msg));
        }
        if ($code === 4025 || $code === 3819) {
            return new DomainException(self::checkMessage($msg));
        }
        if ($code === 1451) {
            return new DomainException('Bản ghi đang được liên kết dữ liệu nên không thể xóa.');
        }
        if ($code === 1452) {
            return new DomainException('Dữ liệu tham chiếu không hợp lệ hoặc không còn tồn tại.');
        }
        if ($code === 1213 || $code === 1205) {
            return new DomainException('Hệ thống đang xử lý giao dịch đồng thời. Vui lòng thử lại.');
        }
        return $e;
    }

    private static function duplicateMessage(string $msg): string
    {
        $map = [
            'active_email'    => 'Email này đã được sử dụng bởi tài khoản khác.',
            'active_phone'    => 'Số điện thoại đã được tài khoản khác sử dụng.',
            'sku'             => 'Mã SKU đã tồn tại trong hệ thống.',
            'slug'            => 'Đường dẫn (slug) đã tồn tại.',
            'serial_code'     => 'Mã serial đã tồn tại trong kho.',
            'open_serial_id'  => 'Serial này đang có phiếu bảo hành chưa hoàn tất.',
            'replacement_serial_id' => 'Serial thay thế này đã được dùng cho phiếu bảo hành khác.',
            'event_key'       => 'Giao dịch tài chính này đã được ghi sổ trước đó.',
            'order_code'      => 'Mã đơn hàng đã tồn tại.',
            'receipt_code'    => 'Mã phiếu kho đã tồn tại.',
            'claim_code'      => 'Mã phiếu bảo hành đã tồn tại.',
            'suppliers'       => 'Mã nhà cung cấp hoặc tài khoản đối tác đã tồn tại.',
            'promotions'      => 'Mã khuyến mãi đã tồn tại.',
            'order_item_id'   => 'Sản phẩm trong đơn này đã được đánh giá.',
            'sale_order_once' => 'Đơn hàng này đã được lập phiếu xuất kho.',
            'reversal_of_id'  => 'Đơn hàng này đã có phiếu nhập trả hàng.',
            'uk_orders_customer_token' => 'Đơn hàng cho phiên thanh toán này đã được tạo trước đó.',
            'checkout_token'  => 'Đơn hàng cho phiên thanh toán này đã được tạo trước đó.',
            'uk_orders_customer_cart_ver' => 'Giỏ hàng này đã được xử lý đặt hàng. Vui lòng kiểm tra lại giỏ hàng.',
            'cart_version_snapshot' => 'Giỏ hàng này đã được xử lý đặt hàng. Vui lòng kiểm tra lại giỏ hàng.',
            'uk_carts_user'   => 'Giỏ hàng đang được cập nhật đồng thời. Vui lòng thử lại.',
        ];
        foreach ($map as $needle => $text) {
            if (stripos($msg, $needle) !== false) {
                return $text;
            }
        }
        return 'Dữ liệu bị trùng lặp với bản ghi hiện có.';
    }

    private static function checkMessage(string $msg): string
    {
        if (stripos($msg, 'sold_count') !== false || stripos($msg, 'flash') !== false) {
            return 'Số lượng vượt hạn mức Flash Sale còn lại.';
        }
        if (stripos($msg, 'stock_quantity') !== false) {
            return 'Không đủ tồn kho để thực hiện thao tác.';
        }
        if (stripos($msg, 'rating') !== false) {
            return 'Số sao đánh giá phải từ 1 đến 5.';
        }
        return 'Dữ liệu không thỏa mãn ràng buộc nghiệp vụ.';
    }
}
