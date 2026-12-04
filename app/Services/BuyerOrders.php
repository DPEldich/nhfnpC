<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Models\{CartModel, OrderModel, UserModel};
use DomainException;

final class BuyerOrders
{
    public const PAYMENTS = ['cod' => 'Tiền mặt khi nhận hàng (COD)', 'bank_transfer' => 'Trực tuyến · Chuyển khoản QR',
        'momo' => 'Trực tuyến · Ví MoMo', 'vnpay' => 'Trực tuyến · VNPay'];

    public static function addresses(int $userId): array
    {
        return UserModel::addressesForUser($userId);
    }

    private static function recipientLocked(int $buyerId, array $data): array
    {
        if (($data['address_id'] ?? '') !== 'new') {
            foreach (UserModel::addressesForUser($buyerId, true) as $address) {
                if ((string) $address['id'] === (string) ($data['address_id'] ?? '')) return $address;
            }
            throw new DomainException('Chọn một địa chỉ trong sổ của bạn hoặc nhập địa chỉ mới.');
        }
        $address = [];
        foreach (['receiver_name' => 150, 'receiver_phone' => 20, 'province' => 100, 'district' => 100,
            'ward' => 100, 'street_address' => 255] as $key => $limit) {
            $value = $data[$key] ?? '';
            if (!is_string($value) || trim($value) === '' || mb_strlen(trim($value)) > $limit) {
                throw new DomainException('Điền đủ thông tin người nhận và địa chỉ giao hàng.');
            }
            $address[$key] = trim($value);
        }
        if (!preg_match('/^0[0-9]{9}$/D', $address['receiver_phone'])) {
            throw new DomainException('Số điện thoại nhận hàng không hợp lệ.');
        }
        return $address;
    }

    /**
     * Atomic online checkout under READ COMMITTED.
     * Lock order: users (owner) -> carts -> user_addresses -> orders.
     * Durable idempotency via UNIQUE(customer_id, checkout_token) & UNIQUE(customer_id, cart_version_snapshot).
     * Order insert, optional address save, and cart clear/version bump occur in one transaction (no post-commit cart writes).
     */
    public static function place(array $buyer, ShoppingCart $cart, array $data): string
    {
        $token = $data['order_token'] ?? '';
        if (!is_string($token) || !preg_match('/^[a-f0-9]{64}$/D', $token)) {
            throw new DomainException('Phiếu đặt hàng không hợp lệ.');
        }
        $payment = $data['payment_method'] ?? '';
        if (!is_string($payment) || !isset(self::PAYMENTS[$payment])) {
            throw new DomainException('Chọn phương thức thanh toán.');
        }

        $buyerId = (int) $buyer['id'];
        $clearedVersion = null;
        $code = Database::transaction(static function () use ($buyerId, $cart, $data, $token, $payment, &$clearedVersion): string {
            // 1. Stable owner lock serializes concurrent checkout, cart mutations, and address writes.
            if (!UserModel::lockOwner($buyerId)) {
                throw new DomainException('Tài khoản không còn quyền truy cập.');
            }

            // 2. Durable cross-session idempotency replay for identical valid token & buyer.
            $existing = OrderModel::findByCustomerAndToken($buyerId, $token);
            if ($existing) {
                return $existing['order_code'];
            }

            // 3. Lock cart row and verify quote/stock/flash-sale against locked DB state.
            $cartRow = CartModel::findByUser($buyerId, true);
            if (!$cartRow) {
                throw new DomainException('Giỏ hàng hoặc giá đã thay đổi. Vui lòng kiểm tra lại trước khi đặt.');
            }
            $lockedItems = CartModel::itemsByCartId($cartRow['id']);
            $quote = $cart->checkoutQuoteLocked($cartRow, $lockedItems, $token);

            // 4. Lock & validate address under the same owner lock.
            $recipient = self::recipientLocked($buyerId, $data);
            $address = implode(', ', [$recipient['street_address'], $recipient['ward'], $recipient['district'], $recipient['province']]);
            if (mb_strlen($address) > 255) {
                throw new DomainException('Địa chỉ giao hàng dài quá 255 ký tự.');
            }
            $shippingProvince = OrderManagement::normalizeProvince((string) ($recipient['province'] ?? ''));
            $shippingDistrict = OrderManagement::normalizeDistrict((string) ($recipient['district'] ?? ''));

            // 5. Persist order with durable provenance (checkout_token + cart_version_snapshot).
            $code = 'ORD-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(6)));
            OrderModel::createOrder([
                'order_code' => $code,
                'order_channel' => 'online',
                'customer_id' => $buyerId,
                'staff_id' => null,
                'promotion_id' => $quote['promotion']['id'] ?? null,
                'subtotal' => $quote['subtotal'],
                'discount_amount' => $quote['discount_amount'],
                'shipping_fee' => $quote['shipping_fee'],
                'total_amount' => $quote['total_amount'],
                'payment_method' => $payment,
                'payment_status' => 'unpaid',
                'order_status' => 'pending',
                'customer_name' => $recipient['receiver_name'],
                'customer_phone' => $recipient['receiver_phone'],
                'shipping_address' => $address,
                'shipping_province' => $shippingProvince !== '' ? $shippingProvince : null,
                'shipping_district' => $shippingDistrict !== '' ? $shippingDistrict : null,
                'pos_claim_token_hash' => null,
                'checkout_token' => $token,
                'cart_version_snapshot' => $cartRow['version'],
                'note' => null,
                'paid_at' => null,
                'completed_at' => null,
            ], $quote['items']);

            // 6. Optional address save atomically inside the same transaction.
            if (($data['address_id'] ?? '') === 'new' && !empty($data['save_address'])) {
                AccountProfile::saveAddress($buyerId, $recipient + ['is_default' => '0']);
            }

            // 7. Atomically clear cart items, reset coupon, and bump carts.version.
            $clearedVersion = CartModel::clearLockedCart($cartRow['id']);
            return $code;
        }, 'READ COMMITTED');

        if ($clearedVersion !== null) {
            $cart->syncEmptyInMemory($clearedVersion);
        }
        return $code;
    }

    public static function all(): array
    {
        return OrderModel::all();
    }

    public static function history(int $userId): array
    {
        return OrderModel::byCustomer($userId);
    }

    public static function ownOrder(int $userId, string $code): ?array
    {
        if ($code === '') {
            return null;
        }
        $order = OrderModel::findByCode($code);
        return ($order && $order['customer_id'] === $userId) ? $order : null;
    }

    public static function invoice(int $userId, string $code): ?array
    {
        $order = self::ownOrder($userId, $code);
        return $order ? self::details($order) : null;
    }

    public static function details(array $order): array
    {
        if (isset($order['items'])) return $order;
        return OrderModel::attachDetails($order);
    }
}
