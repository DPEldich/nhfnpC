<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Models\{ProductModel, PromotionModel, UserModel};
use DateTimeImmutable;
use DomainException;

final class RetailPromotion
{
    private static function date(string $s): string
    {
        $d = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $s);
        if (!$d || $d->format('Y-m-d\TH:i') !== $s) throw new DomainException('Thời điểm không hợp lệ.');
        return $d->format('Y-m-d H:i:s');
    }

    public static function create(array $f, int $actor): void
    {
        $start = self::date((string) ($f['start'] ?? ''));
        $end = self::date((string) ($f['end'] ?? ''));
        $name = trim((string) ($f['name'] ?? ''));
        if (!$name || mb_strlen($name) > 150 || $end <= $start) {
            throw new DomainException('Kiểm tra tên và khoảng thời gian.');
        }
        $base = ['name' => $name, 'start_at' => $start, 'end_at' => $end, 'created_by' => $actor];

        Database::transaction(static function () use ($f, $base): void {
            if (($f['kind'] ?? '') === 'flash') {
                self::createFlash($base, $f['lines'] ?? []);
                return;
            }
            $employee = ($f['kind'] ?? '') === 'employee';
            $code = $employee ? null : strtoupper(trim((string) ($f['code'] ?? '')));
            $nvRoleId = UserModel::roleIdByCode('NV');
            if ($employee) {
                // Stable role lock serializes concurrent NV auto-apply promotion overlap checks.
                Database::fetchOne('SELECT id FROM roles WHERE id = ? FOR UPDATE', [$nvRoleId]);
                if (PromotionModel::hasOverlappingAutoRole($nvRoleId, $base['start_at'], $base['end_at'])) {
                    throw new DomainException('Ưu đãi nhân viên trùng thời gian.');
                }
            }
            if (!$employee) {
                if (!$code || strlen($code) > 50) throw new DomainException('Nhập mã khuyến mãi hợp lệ.');
                if (PromotionModel::findPromotionByCode($code)) throw new DomainException('Mã khuyến mãi đã tồn tại.');
            }
            $type = (string) ($f['discount_type'] ?? '');
            if (!in_array($type, ['percent', 'fixed'], true)) throw new DomainException('Chọn cách giảm giá.');
            PromotionModel::createPromotion($base + [
                'code' => $code,
                'discount_type' => $type,
                'discount_value' => RetailStock::number($f['value'] ?? '', 1, $type === 'percent' ? 100 : 999999999),
                'min_order_amount' => RetailStock::number(($f['minimum'] ?? '') !== '' ? $f['minimum'] : 0, 0),
                'max_discount_amount' => ($f['cap'] ?? '') !== '' ? RetailStock::number($f['cap']) : null,
                'usage_limit' => ($f['limit'] ?? '') !== '' ? RetailStock::number($f['limit']) : null,
                'is_auto_apply' => (int) $employee,
                'applicable_role_id' => $employee ? $nvRoleId : null,
            ]);
        }, 'READ COMMITTED');
    }

    private static function createFlash(array $base, array $lines): void
    {
        if (!$lines) throw new DomainException('Thêm ít nhất một SKU.');
        $variantIds = [];
        foreach ($lines as $line) {
            $vid = (int) ($line['variant'] ?? 0);
            if ($vid <= 0 || isset($variantIds[$vid])) {
                throw new DomainException('SKU không hợp lệ hoặc bị trùng.');
            }
            $variantIds[$vid] = $vid;
        }
        // Stable deterministic variant locks serialize concurrent Flash Sale overlap creation per SKU.
        $lockedVariants = ProductModel::lockVariantsOrdered(array_values($variantIds));
        $items = [];
        foreach ($lines as $line) {
            $vid = (int) ($line['variant'] ?? 0);
            $v = $lockedVariants[$vid] ?? null;
            if (!$v || !$v['is_active'] || !$v['product_active']) {
                throw new DomainException('SKU không hợp lệ hoặc đã ngừng bán.');
            }
            $regularPrice = (int) round((float) ($v['sale_price'] ?? $v['price']));
            if ($regularPrice < 2) {
                throw new DomainException('Giá gốc SKU không đủ điều kiện tạo Flash Sale.');
            }
            $qty = RetailStock::number($line['qty'] ?? '');
            $maxPerUser = ($line['max'] ?? '') !== '' ? RetailStock::number($line['max'], 1, $qty) : $qty;
            $items[] = [
                'variant_id' => $vid,
                'quantity_limit' => $qty,
                'flash_price' => RetailStock::number($line['price'] ?? '', 1, $regularPrice - 1),
                'max_per_user' => $maxPerUser,
            ];
        }
        if (PromotionModel::hasOverlappingFlashSale(array_keys($variantIds), $base['start_at'], $base['end_at'])) {
            throw new DomainException('SKU đã có Flash Sale trong khoảng này.');
        }
        PromotionModel::createFlashSale($base, $items);
    }
}
