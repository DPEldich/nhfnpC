<?php
declare(strict_types=1);

namespace App\Services;

use App\Data\DemoStore;
use App\Data\MockData;
use DomainException;

final class BuyerOrders
{
    public const PAYMENTS = ['cod' => 'Tiền mặt khi nhận hàng (COD)', 'bank_transfer' => 'Trực tuyến · Chuyển khoản QR',
        'momo' => 'Trực tuyến · Ví MoMo', 'vnpay' => 'Trực tuyến · VNPay'];

    public static function addresses(int $userId): array
    {
        return array_values(array_filter(MockData::rows('user_addresses'), static fn ($a) => $a['user_id'] === $userId));
    }

    private static function recipient(array $buyer, array $data): array
    {
        if (($data['address_id'] ?? '') !== 'new') {
            foreach (self::addresses($buyer['id']) as $address) {
                if ((string) $address['id'] === ($data['address_id'] ?? null)) return $address;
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
        if (!preg_match('/^0[0-9]{9}$/D', $address['receiver_phone'])) throw new DomainException('Số điện thoại nhận hàng không hợp lệ.');
        return $address;
    }

    public static function place(array $buyer, ShoppingCart $cart, array $data): string
    {
        $token = $data['order_token'] ?? '';
        if (!is_string($token) || !preg_match('/^[a-f0-9]{64}$/D', $token)) throw new DomainException('Phiếu đặt hàng không hợp lệ.');
        $order = DemoStore::update('orders', static function (array &$orders) use ($buyer, $cart, $data, $token) {
            foreach ($orders as $saved) {
                if ($saved['customer_id'] === $buyer['id'] && $saved['token'] === $token) return $saved;
            }
            $quote = $cart->checkoutQuote($token);
            $recipient = self::recipient($buyer, $data);
            $payment = $data['payment_method'] ?? '';
            if (!is_string($payment) || !isset(self::PAYMENTS[$payment])) throw new DomainException('Chọn phương thức thanh toán.');
            $address = implode(', ', [$recipient['street_address'], $recipient['ward'], $recipient['district'], $recipient['province']]);
            if (mb_strlen($address) > 255) throw new DomainException('Địa chỉ giao hàng dài quá 255 ký tự.');
            $code = 'ORD-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(6)));
            $order = [
                'order_code' => $code, 'customer_id' => $buyer['id'], 'customer_name' => $recipient['receiver_name'],
                'customer_phone' => $recipient['receiver_phone'], 'shipping_address' => $address, 'order_channel' => 'online',
                'payment_method' => $payment, 'payment_status' => 'unpaid', 'order_status' => 'pending',
                'created_at' => date('Y-m-d H:i:s'), 'promotion_id' => $quote['promotion']['id'] ?? null,
                'promotion_label' => $quote['promotion']['name'] ?? '', 'token' => $token, 'items' => $quote['items'],
                'subtotal' => $quote['subtotal'], 'discount_amount' => $quote['discount_amount'],
                'shipping_fee' => $quote['shipping_fee'], 'total_amount' => $quote['total_amount'],
            ];
            $orders[] = $order;
            return $order;
        });
        if (hash_equals($cart->quote()['token'], $token)) $cart->clear();
        return $order['order_code'];
    }

    public static function all(): array
    {
        $all = array_merge(MockData::rows('orders'), DemoStore::rows('orders'));
        $cancelled = DemoStore::rows('cancellations');
        foreach ($all as &$order) {
            if (isset($cancelled[$order['order_code']])) $order['order_status'] = 'cancelled';
        }
        unset($order);
        usort($all, static fn ($a, $b) => strcmp($b['created_at'], $a['created_at']));
        return $all;
    }

    public static function history(int $userId): array
    {
        return array_values(array_filter(self::all(), static fn ($order) => $order['customer_id'] === $userId));
    }

    public static function invoice(int $userId, string $code): ?array
    {
        foreach (self::history($userId) as $order) {
            if ($order['order_code'] !== $code) continue;
            return self::details($order);
        }
        return null;
    }

    public static function details(array $order): array
    {
        if (isset($order['items'])) return $order;
        $serials = MockData::rows('product_serials');
        $order['items'] = [];
        foreach (MockData::rows('order_items') as $line) {
            if ($line['order_id'] !== $order['id']) continue;
            $line['serials'] = array_filter($serials, static fn ($s) => $s['order_item_id'] === $line['id']);
            $line['components'] = [];
            foreach (MockData::rows('order_item_components') as $component) {
                if ($component['order_item_id'] !== $line['id']) continue;
                $component['serials'] = array_values(array_filter($serials, static fn ($s) => $s['order_item_component_id'] === $component['id']));
                $component['warranty_end_date'] = $component['serials'][0]['warranty_end_date'] ?? null;
                $line['components'][] = $component;
            }
            $order['items'][] = $line;
        }
        return $order;
    }
}
