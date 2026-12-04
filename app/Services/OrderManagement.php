<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Models\{ContentModel, FinanceModel, OrderModel};
use DomainException;

final class OrderManagement
{
    public const STEPS = ['pending' => 'Chờ xác nhận', 'confirmed' => 'Đã xác nhận', 'shipping' => 'Đang giao', 'completed' => 'Hoàn tất'];
    public const ACTIONS = ['confirm' => 'Xác nhận & giữ serial', 'ship' => 'Xuất kho & giao hàng', 'complete' => 'Hoàn tất đơn',
        'pay' => 'Xác nhận thu tiền', 'cancel' => 'Hủy đơn', 'return' => 'Trả hàng hoàn kho', 'refund' => 'Xác nhận hoàn tiền'];

    public static function actions(array $order): array
    {
        $status = $order['order_status'];
        $actions = match ($status) {
            'pending' => ['confirm', 'cancel'], 'confirmed' => ['ship', 'cancel'], 'shipping' => ['complete', 'return'],
            'completed' => ['return'], default => [],
        };
        if ($order['order_channel'] === 'offline_pos') $actions = array_values(array_intersect($actions, ['return']));
        if ($status !== 'cancelled' && $order['payment_status'] === 'unpaid') $actions[] = 'pay';
        if ($status === 'cancelled' && $order['payment_status'] === 'paid') $actions[] = 'refund';
        return $actions;
    }

    public static function apply(string $code, string $action, int $actor, bool $buyer = false, bool $inspected = false): void
    {
        Database::transaction(static function () use ($code, $action, $actor, $buyer, $inspected): void {
            $order = OrderModel::findByCode($code, true);
            if (!$order || ($buyer && ($order['customer_id'] !== $actor || $action !== 'cancel'))) {
                throw new DomainException('Không tìm thấy đơn hàng phù hợp.');
            }
            if ($action === 'cancel' && $order['order_status'] === 'cancelled') {
                return; // Idempotent cancel
            }
            if (!in_array($action, self::actions($order), true)) {
                throw new DomainException('Đơn hàng đã thay đổi hoặc thao tác không hợp lệ. Hãy xem lại trạng thái.');
            }
            self::transition(OrderModel::attachDetails($order), $action, $actor, $buyer, $inspected);
        }, 'READ COMMITTED');
    }

    private static function transition(array $order, string $action, int $actor, bool $buyer, bool $inspected): void
    {
        $id = $order['id'];
        $now = date('Y-m-d H:i:s');
        $patch = [];
        if (!$buyer) $patch['staff_id'] = $actor;

        switch ($action) {
            case 'confirm':
                OrderInventory::reserve($order, true, $actor);
                $patch['order_status'] = 'confirmed';
                break;
            case 'ship':
                OrderInventory::ship($order, $actor, false);
                $patch['order_status'] = 'shipping';
                break;
            case 'complete':
                $patch['order_status'] = 'completed';
                $patch['completed_at'] = $now;
                break;
            case 'cancel':
                if ($order['order_status'] === 'confirmed') {
                    OrderInventory::reserve($order, false, $actor);
                }
                $patch['order_status'] = 'cancelled';
                break;
            case 'return':
                OrderInventory::receiveReturn($order, $actor, $inspected);
                $patch['order_status'] = 'cancelled';
                ContentModel::hideReviewsForOrder($id);
                break;
            case 'pay':
            case 'refund':
                $isPay = $action === 'pay';
                self::recordCash($order, $actor, $isPay, $now);
                $patch['payment_status'] = $isPay ? 'paid' : 'refunded';
                if ($isPay) {
                    $patch['paid_at'] = $now;
                } else {
                    ContentModel::hideReviewsForOrder($id);
                }
                break;
        }
        OrderModel::updateOrder($id, $patch);
    }

    public static function recordCash(array $order, int $actor, bool $income, string $now): void
    {
        if (!$order['total_amount'] || (float) $order['total_amount'] <= 0) {
            return;
        }
        $key = ($income ? 'sale:' : 'refund:') . $order['id'];
        if (FinanceModel::eventExists($key)) {
            throw new DomainException('Đơn đã được ghi sổ.');
        }
        $code = 'TC-DH-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));
        FinanceModel::insert([
            'transaction_code' => $code,
            'event_key' => $key,
            'type' => $income ? 'income' : 'expense',
            'category' => $income ? 'order_sale' : 'order_refund',
            'amount' => $order['total_amount'],
            'order_id' => $order['id'],
            'inventory_receipt_id' => null,
            'created_by' => $actor,
            'description' => ($income ? 'Thu tiền đơn ' : 'Hoàn tiền đơn ') . $order['order_code'],
            'transaction_date' => $now,
        ]);
    }

    private const PROVINCE_ALIASES = [
        'tp.hcm' => 'TP. Hồ Chí Minh',
        'tp hcm' => 'TP. Hồ Chí Minh',
        'tphcm' => 'TP. Hồ Chí Minh',
        'tp. hcm' => 'TP. Hồ Chí Minh',
        'tp. hồ chí minh' => 'TP. Hồ Chí Minh',
        'tp hồ chí minh' => 'TP. Hồ Chí Minh',
        'thành phố hồ chí minh' => 'TP. Hồ Chí Minh',
        'hồ chí minh' => 'TP. Hồ Chí Minh',
        'ho chi minh' => 'TP. Hồ Chí Minh',
        'tp. ho chi minh' => 'TP. Hồ Chí Minh',
        'tp ho chi minh' => 'TP. Hồ Chí Minh',
        'thanh pho ho chi minh' => 'TP. Hồ Chí Minh',
        'hà nội' => 'TP. Hà Nội',
        'tp. hà nội' => 'TP. Hà Nội',
        'tp hà nội' => 'TP. Hà Nội',
        'thành phố hà nội' => 'TP. Hà Nội',
        'hn' => 'TP. Hà Nội',
        'tp.hn' => 'TP. Hà Nội',
        'tp hn' => 'TP. Hà Nội',
        'ha noi' => 'TP. Hà Nội',
        'tp. ha noi' => 'TP. Hà Nội',
        'tp ha noi' => 'TP. Hà Nội',
        'thanh pho ha noi' => 'TP. Hà Nội',
        'đà nẵng' => 'TP. Đà Nẵng',
        'tp. đà nẵng' => 'TP. Đà Nẵng',
        'tp đà nẵng' => 'TP. Đà Nẵng',
        'thành phố đà nẵng' => 'TP. Đà Nẵng',
        'hải phòng' => 'TP. Hải Phòng',
        'tp. hải phòng' => 'TP. Hải Phòng',
        'tp hải phòng' => 'TP. Hải Phòng',
        'thành phố hải phòng' => 'TP. Hải Phòng',
        'cần thơ' => 'TP. Cần Thơ',
        'tp. cần thơ' => 'TP. Cần Thơ',
        'tp cần thơ' => 'TP. Cần Thơ',
        'thành phố cần thơ' => 'TP. Cần Thơ',
    ];

    public static function normalizeProvince(string $raw): string
    {
        $clean = trim((string) preg_replace('/\s+/u', ' ', $raw));
        if ($clean === '') {
            return '';
        }
        $lower = mb_strtolower($clean, 'UTF-8');
        return self::PROVINCE_ALIASES[$lower] ?? $clean;
    }

    public static function normalizeDistrict(string $raw): string
    {
        $clean = trim((string) preg_replace('/\s+/u', ' ', $raw));
        if ($clean === '') {
            return '';
        }
        if (preg_match('/^q\.?\s*0*(\d+)$/iu', $clean, $m)) {
            return 'Quận ' . $m[1];
        }
        if (preg_match('/^(?:q\.\s*|quận\s+)(.+)$/iu', $clean, $m)) {
            return 'Quận ' . trim($m[1]);
        }
        if (preg_match('/^(?:h\.\s*|huyện\s+)(.+)$/iu', $clean, $m)) {
            return 'Huyện ' . trim($m[1]);
        }
        if (preg_match('/^(?:tx\.?\s*|thị\s+xã\s+)(.+)$/iu', $clean, $m)) {
            return 'TX. ' . trim($m[1]);
        }
        if (preg_match('/^(?:tp\.?\s*|thành\s+phố\s+)(.+)$/iu', $clean, $m)) {
            return 'TP. ' . trim($m[1]);
        }
        return $clean;
    }

    private static function looksLikeLocationSegment(string $segment): bool
    {
        if ($segment === '' || mb_strlen($segment) < 2 || mb_strlen($segment) > 100) {
            return false;
        }
        if (!preg_match('/\p{L}/u', $segment)) {
            return false;
        }
        if (preg_match('/^(?:\d|số\s|ngõ\s|hẻm\s|đường\s|phường\s|p\.\s*|xã\s|x\.\s*|thôn\s|ấp\s|tầng\s|phòng\s|lầu\s|tại\s+quầy\b|giao\s+)/iu', $segment)) {
            return false;
        }
        return true;
    }

    /**
     * Deterministic parser for legacy shipping_address strings.
     * Returns ['', ''] on non-standard or malformed strings rather than guessing aliases.
     *
     * @return array{0: string, 1: string}
     */
    public static function parseLegacyLocation(?string $address): array
    {
        $raw = trim((string) ($address ?? ''));
        if ($raw === '') {
            return ['', ''];
        }
        $parts = array_values(array_filter(
            array_map(static fn (string $p): string => trim((string) preg_replace('/\s+/u', ' ', $p)), explode(',', $raw)),
            static fn (string $p): bool => $p !== ''
        ));
        if (count($parts) < 3) {
            return ['', ''];
        }
        $rawProvince = $parts[count($parts) - 1];
        $rawDistrict = $parts[count($parts) - 2];
        if (!self::looksLikeLocationSegment($rawProvince) || !self::looksLikeLocationSegment($rawDistrict)) {
            return ['', ''];
        }
        $province = self::normalizeProvince($rawProvince);
        $district = self::normalizeDistrict($rawDistrict);
        if ($province === '' || $district === '' || mb_strlen($province) > 100 || mb_strlen($district) > 100) {
            return ['', ''];
        }
        return [$province, $district];
    }

    public static function location(array $order): array
    {
        if (($order['order_channel'] ?? '') !== 'online') {
            return ['', ''];
        }
        $storedProvince = trim((string) ($order['shipping_province'] ?? ''));
        $storedDistrict = trim((string) ($order['shipping_district'] ?? ''));
        if ($storedProvince !== '' || $storedDistrict !== '') {
            return [
                $storedProvince !== '' ? self::normalizeProvince($storedProvince) : '',
                $storedDistrict !== '' ? self::normalizeDistrict($storedDistrict) : '',
            ];
        }
        return self::parseLegacyLocation($order['shipping_address'] ?? '');
    }

    public static function search(array $f): array
    {
        $filterProvince = ($f['province'] ?? '') !== '' ? self::normalizeProvince((string) $f['province']) : '';
        $filterDistrict = ($f['district'] ?? '') !== '' ? self::normalizeDistrict((string) $f['district']) : '';
        $rows = $locations = [];
        foreach (OrderModel::all() as $o) {
            [$province, $district] = self::location($o);
            if ($province !== '') {
                $locations[$province] ??= [];
                if ($district !== '') {
                    $locations[$province][$district] = $district;
                }
            }
            $day = substr((string) $o['created_at'], 0, 10);
            if (($f['q'] !== '' && mb_stripos(implode(' ', [$o['order_code'], $o['customer_name'], $o['customer_phone']]), $f['q']) === false)
                || ($f['status'] && $o['order_status'] !== $f['status']) || ($f['channel'] && $o['order_channel'] !== $f['channel'])
                || ($f['from'] && $day < $f['from']) || ($f['to'] && $day > $f['to'])
                || ($filterProvince !== '' && $province !== $filterProvince)
                || ($filterDistrict !== '' && $district !== $filterDistrict)) {
                continue;
            }
            $rows[] = $o + ['province' => $province, 'district' => $district];
        }
        ksort($locations, SORT_NATURAL | SORT_FLAG_CASE);
        foreach ($locations as &$districts) {
            ksort($districts, SORT_NATURAL | SORT_FLAG_CASE);
        }
        unset($districts);
        return compact('rows', 'locations');
    }
}
