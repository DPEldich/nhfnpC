<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Models\{CartModel, ProductModel, PromotionModel, UserModel};
use DomainException;

final class ShoppingCart
{
    private array $catalog = [];
    private array $skuToId = [];
    private array $idToSku = [];
    private array $sales = [];
    private array $state;
    private bool $persistToDb;
    private bool $atCounter;

    public function __construct(private array $buyer, bool $demoBag = true, bool $atCounter = false)
    {
        $this->atCounter = $atCounter;
        $id = $buyer['id'] ?? null;
        $this->persistToDb = !$atCounter && $id !== null;

        $this->refreshCatalogAndSales();

        if ($this->persistToDb) {
            $cartRow = CartModel::findByUser((int) $id);
            $items = $cartRow ? CartModel::itemsByCartId($cartRow['id']) : [];
            $items = array_intersect_key($items, $this->catalog);
            $this->state = [
                'cart_id' => $cartRow['id'] ?? null,
                'items' => $items,
                'coupon' => $cartRow['coupon_code'] ?? '',
                'version' => $cartRow['version'] ?? 0,
            ];
        } else {
            $this->state = ['cart_id' => null, 'items' => [], 'coupon' => '', 'version' => 0];
        }
    }

    private function refreshCatalogAndSales(): void
    {
        $this->catalog = [];
        $this->skuToId = [];
        $this->idToSku = [];
        foreach (ProductModel::all(true) as $product) {
            foreach ($product['variants'] as $variant) {
                if (!$variant['is_active']) continue;
                $this->catalog[$variant['sku']] = $variant + [
                    'name' => $product['name'], 'slug' => $product['slug'],
                    'product_type' => $product['product_type'],
                    'brand' => $product['brand'] ?? '',
                    'brand_slug' => $product['brand_slug'] ?? '',
                    'is_showroom' => PcGamingCurator::isShowroomOnly($product, $variant),
                    'warranty_months' => $product['warranty_months'],
                ];
                $this->skuToId[$variant['sku']] = $variant['id'];
                $this->idToSku[$variant['id']] = $variant['sku'];
            }
        }
        $this->sales = $this->atCounter ? [] : PromotionModel::activeFlashPrices();
    }

    private function resolveSale(array $variant): array
    {
        $sale = $this->sales[$variant['id']] ?? null;
        if (!$sale || ($this->buyer['id'] === null && $sale['max_per_user'] !== null)
            || $sale['flash_price'] >= ($variant['sale_price'] ?? $variant['price'])) {
            return ['sale' => null, 'exhausted_personal' => false];
        }
        $globalRemaining = max(0, (int) $sale['quantity_limit'] - (int) $sale['sold_count']);
        if ($globalRemaining <= 0) {
            return ['sale' => null, 'exhausted_personal' => false];
        }
        $purchased = 0;
        $personalRemaining = null;
        $effectiveRemaining = $globalRemaining;
        if ($sale['max_per_user'] !== null) {
            $purchased = PromotionModel::customerFlashPurchased($sale['id'], (int) $this->buyer['id']);
            $personalRemaining = (int) $sale['max_per_user'] - $purchased;
            if ($personalRemaining <= 0) {
                return ['sale' => null, 'exhausted_personal' => true];
            }
            $effectiveRemaining = min($personalRemaining, $globalRemaining);
        }
        if ($effectiveRemaining <= 0) {
            return ['sale' => null, 'exhausted_personal' => false];
        }
        return [
            'sale' => array_replace($sale, [
                'remaining' => $effectiveRemaining,
                'global_remaining' => $globalRemaining,
                'personal_remaining' => $personalRemaining,
                'purchased' => $purchased,
            ]),
            'exhausted_personal' => false,
        ];
    }

    private function sale(array $variant): ?array
    {
        return $this->resolveSale($variant)['sale'];
    }

    private function standaloneCapacity(array $variant): int
    {
        if (!empty($variant['components'])) {
            $caps = [];
            foreach ($variant['components'] as $part) {
                $catalogPart = $this->catalog[$part['sku']] ?? null;
                if (!$catalogPart || (int) ($part['stock_quantity'] ?? 0) <= 0) {
                    return 0;
                }
                $caps[] = intdiv((int) $catalogPart['stock_quantity'], max(1, (int) $part['quantity']));
            }
            return $caps ? max(0, min($caps)) : 0;
        }
        if (($variant['product_type'] ?? '') === 'prebuilt_pc') {
            return 0;
        }
        return max(0, (int) $variant['stock_quantity']);
    }

    public function catalogVariantById(int $variantId): ?array
    {
        $sku = $this->idToSku[$variantId] ?? null;
        return $sku !== null ? ($this->catalog[$sku] ?? null) : null;
    }

    public function catalogMap(): array
    {
        return $this->catalog;
    }

    public function cartSnapshot(): array
    {
        $items = $this->state['items'];
        ksort($items);
        $componentUsage = [];
        foreach ($items as $sku => $qty) {
            $v = $this->catalog[$sku] ?? null;
            if (!$v || $qty < 1) {
                continue;
            }
            if (empty($v['components'])) {
                $componentUsage[$sku] = ($componentUsage[$sku] ?? 0) + $qty;
                continue;
            }
            foreach ($v['components'] as $part) {
                $pSku = $part['sku'];
                $componentUsage[$pSku] = ($componentUsage[$pSku] ?? 0) + $qty * (int) $part['quantity'];
            }
        }
        return [
            'cart_id' => (int) ($this->state['cart_id'] ?? 0),
            'version' => (int) ($this->state['version'] ?? 0),
            'coupon' => (string) ($this->state['coupon'] ?? ''),
            'items' => $items,
            'count' => (int) array_sum($items),
            'component_usage' => $componentUsage,
        ];
    }

    public function variantOffer(string $sku): ?array
    {
        $v = $this->catalog[$sku] ?? null;
        if (!$v) {
            return null;
        }
        $resolvedSale = $this->resolveSale($v);
        $sale = $resolvedSale['sale'];
        $regularPrice = $v['sale_price'] ?? $v['price'];
        $unitPrice = $sale['flash_price'] ?? $regularPrice;
        $isShowroom = !empty($v['is_showroom']);
        return [
            'variant' => $v,
            'unit_price' => $unitPrice,
            'regular_price' => $regularPrice,
            'list_price' => $v['price'],
            'is_showroom' => $isShowroom,
            'flash_sale' => $sale,
            'flash_quota_exhausted' => $resolvedSale['exhausted_personal'],
            'standalone_stock' => $isShowroom ? 0 : $this->standaloneCapacity($v),
        ];
    }

    public function availabilityWithCart(string $sku, ?array $snapshot = null): ?array
    {
        $offer = $this->variantOffer($sku);
        if (!$offer) {
            return null;
        }
        $snapshot ??= $this->cartSnapshot();
        $v = $offer['variant'];
        $inCartQty = (int) ($snapshot['items'][$sku] ?? 0);
        $usage = $snapshot['component_usage'];

        if ($offer['is_showroom']) {
            $stockAfterCart = 0;
        } elseif (!empty($v['components'])) {
            $caps = [];
            foreach ($v['components'] as $part) {
                $catalogPart = $this->catalog[$part['sku']] ?? null;
                if (!$catalogPart || (int) ($part['stock_quantity'] ?? 0) <= 0) {
                    $caps = [0];
                    break;
                }
                $remainingPart = max(0, (int) $catalogPart['stock_quantity'] - (int) ($usage[$part['sku']] ?? 0));
                $caps[] = intdiv($remainingPart, max(1, (int) $part['quantity']));
            }
            $stockAfterCart = $caps ? max(0, min($caps)) : 0;
        } elseif (($v['product_type'] ?? '') === 'prebuilt_pc') {
            $stockAfterCart = 0;
        } else {
            $stockAfterCart = max(0, (int) $v['stock_quantity'] - (int) ($usage[$sku] ?? 0));
        }

        $flashAfterCart = $offer['flash_sale']
            ? max(0, (int) $offer['flash_sale']['remaining'] - $inCartQty)
            : null;
        $maxAdditional = $flashAfterCart === null
            ? $stockAfterCart
            : min($stockAfterCart, $flashAfterCart);

        return $offer + [
            'in_cart_qty' => $inCartQty,
            'stock_after_cart' => $stockAfterCart,
            'flash_after_cart' => $flashAfterCart,
            'max_additional' => $maxAdditional,
        ];
    }

    private function validateStock(array $quantities): void
    {
        $needed = [];
        foreach ($quantities as $sku => $qty) {
            $v = $this->catalog[$sku] ?? null;
            if (!$v || $qty < 1) throw new DomainException('Phiên bản không còn khả dụng.');
            if (!empty($v['is_showroom'])) {
                throw new DomainException('SKU ' . $sku . ' chỉ trưng bày tại showroom, chưa hỗ trợ đặt mua online.');
            }
            $sale = $this->sale($v);
            if ($sale && $qty > $sale['remaining']) {
                throw new DomainException('Số lượng vượt hạn mức Flash Sale còn lại.');
            }
            if (!$v['components']) {
                if (($v['product_type'] ?? '') === 'prebuilt_pc') {
                    throw new DomainException('Cấu hình PC ' . $sku . ' chưa đủ thông tin linh kiện để đặt mua online.');
                }
                $needed[$sku] = ($needed[$sku] ?? 0) + $qty;
            }
            foreach ($v['components'] as $part) {
                $key = $part['sku'];
                if (!isset($this->catalog[$key]) || (int) ($part['stock_quantity'] ?? 0) <= 0) {
                    throw new DomainException('Linh kiện ' . $key . ' trong cấu hình không còn khả dụng.');
                }
                $needed[$key] = ($needed[$key] ?? 0) + $qty * $part['quantity'];
            }
        }
        foreach ($needed as $sku => $qty) {
            $catalogItem = $this->catalog[$sku] ?? null;
            if (!$catalogItem || $qty > (int) $catalogItem['stock_quantity']) {
                throw new DomainException('Không đủ tồn kho cho SKU ' . $sku . '.');
            }
        }
    }

    public function change(string $action, string $sku, int $qty = 1): void
    {
        if (!in_array($action, ['add', 'plus', 'minus', 'remove'], true)) {
            throw new DomainException('Thao tác giỏ hàng không hợp lệ.');
        }
        if ($action === 'add' && ($qty < 1 || $qty > 999)) {
            throw new DomainException('Số lượng thêm vào giỏ không hợp lệ.');
        }

        $mutate = function (array $items) use ($action, $sku, $qty): array {
            if (!isset($this->catalog[$sku])) throw new DomainException('SKU không hợp lệ.');
            if ($action !== 'add' && !isset($items[$sku])) throw new DomainException('Sản phẩm đã được lấy khỏi giỏ.');
            switch ($action) {
                case 'add': $items[$sku] = ($items[$sku] ?? 0) + $qty; break;
                case 'plus': $items[$sku] = ($items[$sku] ?? 0) + 1; break;
                case 'minus': $items[$sku]--; if ($items[$sku] < 1) unset($items[$sku]); break;
                case 'remove': unset($items[$sku]); break;
            }
            return $items;
        };

        $this->applyMutation($mutate);
    }

    public function addItems(array $lines): void
    {
        $mutate = static function (array $items) use ($lines): array {
            foreach ($lines as $sku => $qty) {
                $items[$sku] = ($items[$sku] ?? 0) + $qty;
            }
            return $items;
        };

        $this->applyMutation($mutate);
    }

    public function addItemsWithPrecheck(callable $resolveLines): void
    {
        $resolved = [];
        $this->applyMutation(
            static function (array $items) use (&$resolved): array {
                foreach ($resolved as $sku => $qty) {
                    $items[$sku] = ($items[$sku] ?? 0) + $qty;
                }
                return $items;
            },
            static function (self $cart) use ($resolveLines, &$resolved): void {
                $resolved = $resolveLines($cart);
            }
        );
    }

    private function applyMutation(callable $mutate, ?callable $preWriteCheck = null): void
    {
        if (!$this->persistToDb) {
            if ($preWriteCheck !== null) {
                $preWriteCheck($this);
            }
            $items = $mutate($this->state['items']);
            $this->validateStock($items);
            $this->state['items'] = $items;
            $this->state['version']++;
            if ($this->state['coupon'] !== '' && !$this->quote()['promotion']) {
                $this->state['coupon'] = '';
            }
            return;
        }

        $userId = (int) $this->buyer['id'];
        Database::transaction(function () use ($userId, $mutate, $preWriteCheck): void {
            // Lock order: users -> carts (stable lock even before a user's first cart row exists).
            if (!UserModel::lockOwner($userId)) {
                throw new DomainException('Tài khoản không còn quyền truy cập.');
            }
            $existingCart = CartModel::findByUser($userId, true);
            $this->refreshCatalogAndSales();

            $lockedItems = $existingCart
                ? array_intersect_key(CartModel::itemsByCartId($existingCart['id']), $this->catalog)
                : [];
            $this->state = [
                'cart_id' => $existingCart['id'] ?? null,
                'items' => $lockedItems,
                'coupon' => $existingCart['coupon_code'] ?? '',
                'version' => $existingCart['version'] ?? 0,
            ];

            if ($preWriteCheck !== null) {
                $preWriteCheck($this);
            }

            $cartRow = $existingCart ?? CartModel::ensureAndLockByUser($userId);
            $items = $mutate($lockedItems);
            $this->validateStock($items);

            $coupon = $cartRow['coupon_code'];
            $this->state = [
                'cart_id' => $cartRow['id'],
                'items' => $items,
                'coupon' => $coupon,
                'version' => $cartRow['version'],
            ];
            if ($coupon !== '' && !$this->quote()['promotion']) {
                $coupon = '';
            }
            $newVersion = CartModel::replaceLockedItems(
                $cartRow['id'],
                $items,
                $this->skuToId,
                $coupon !== '' ? $coupon : null
            );
            $this->state['coupon'] = $coupon;
            $this->state['version'] = $newVersion;
        }, 'READ COMMITTED');
    }

    public function voucher(string $code): void
    {
        $code = strtoupper(trim($code));
        if (!$this->persistToDb) {
            if ($code !== '') {
                if ($this->buyer['role'] === 'NV') throw new DomainException('Ưu đãi nhân viên đã được áp dụng tự động.');
                if (!$this->promotion($this->quote()['subtotal'], false, $code)) {
                    throw new DomainException('Mã không hợp lệ hoặc đơn chưa đạt điều kiện áp dụng.');
                }
            }
            $this->state['coupon'] = $code;
            $this->state['version']++;
            return;
        }

        $userId = (int) $this->buyer['id'];
        Database::transaction(function () use ($userId, $code): void {
            if (!UserModel::lockOwner($userId)) {
                throw new DomainException('Tài khoản không còn quyền truy cập.');
            }
            $cartRow = CartModel::ensureAndLockByUser($userId);
            $this->refreshCatalogAndSales();
            $lockedItems = array_intersect_key(CartModel::itemsByCartId($cartRow['id']), $this->catalog);
            $this->state = [
                'cart_id' => $cartRow['id'],
                'items' => $lockedItems,
                'coupon' => $cartRow['coupon_code'],
                'version' => $cartRow['version'],
            ];
            if ($code !== '') {
                if ($this->buyer['role'] === 'NV') throw new DomainException('Ưu đãi nhân viên đã được áp dụng tự động.');
                if (!$this->promotion($this->quote()['subtotal'], false, $code)) {
                    throw new DomainException('Mã không hợp lệ hoặc đơn chưa đạt điều kiện áp dụng.');
                }
            }
            $newVersion = CartModel::setLockedCoupon($cartRow['id'], $code !== '' ? $code : null);
            $this->state['coupon'] = $code;
            $this->state['version'] = $newVersion;
        }, 'READ COMMITTED');
    }

    private function promotion(int $subtotal, bool $employee, string $coupon): ?array
    {
        if (!$subtotal) return null;
        if ($employee) {
            $promo = PromotionModel::activeAutoRolePromotion(UserModel::roleIdByCode('NV'));
            return ($promo && $subtotal >= $promo['min_order_amount']) ? $promo : null;
        }
        if ($coupon === '') return null;
        $promo = PromotionModel::findPromotionByCode($coupon);
        $now = date('Y-m-d H:i:s');
        if (!$promo || !$promo['is_active'] || $promo['applicable_role_id'] !== null
            || $promo['start_at'] > $now || $promo['end_at'] <= $now
            || $subtotal < $promo['min_order_amount']
            || ($promo['usage_limit'] !== null && $promo['used_count'] >= $promo['usage_limit'])) {
            return null;
        }
        return $promo;
    }

    public function quote(bool $previewEmployee = false): array
    {
        $items = [];
        foreach ($this->state['items'] as $sku => $quantity) {
            $offer = $this->variantOffer($sku);
            if (!$offer) continue;
            $v = $offer['variant'];
            $sale = $offer['flash_sale'];
            $price = $offer['unit_price'];
            $items[] = [
                'variant_id' => $v['id'], 'sku_snapshot' => $sku, 'product_name_snapshot' => $v['name'],
                'variant_name' => $v['variant_name'], 'product_type_snapshot' => $v['product_type'],
                'slug' => $v['slug'], 'image_url' => $v['image_url'], 'quantity' => $quantity,
                'unit_price' => $price, 'line_total' => $price * $quantity, 'warranty_months' => $v['warranty_months'],
                'flash_sale_item_id' => $sale['id'] ?? null, 'max_per_user' => $sale['max_per_user'] ?? null,
                'components' => $this->components($v['components'], $quantity),
            ];
        }
        $subtotal = (int) array_sum(array_column($items, 'line_total'));
        $promotion = $this->promotion($subtotal, $previewEmployee || $this->buyer['role'] === 'NV', $this->state['coupon']);
        $discount = (int) round((float) ($promotion['discount_value'] ?? 0));
        if (($promotion['discount_type'] ?? '') === 'percent') {
            $cap = $promotion['max_discount_amount'] !== null ? (int) round((float) $promotion['max_discount_amount']) : $subtotal;
            $discount = min((int) round($subtotal * (float) $promotion['discount_value'] / 100), $cap);
        }
        $discount = min($subtotal, $discount);

        $canonicalItems = array_map(static fn (array $it) => [
            'variant_id' => $it['variant_id'],
            'sku_snapshot' => $it['sku_snapshot'],
            'quantity' => $it['quantity'],
            'unit_price' => $it['unit_price'],
            'line_total' => $it['line_total'],
            'flash_sale_item_id' => $it['flash_sale_item_id'],
            'components' => array_map(static fn (array $c) => [
                'component_variant_id' => $c['component_variant_id'],
                'slot_type' => $c['slot_type'],
                'quantity' => $c['quantity'],
            ], $it['components']),
        ], $items);

        $token = hash('sha256', (string) json_encode([
            'buyer_id' => $this->buyer['id'] ?? 0,
            'cart_id' => $this->state['cart_id'] ?? 0,
            'cart_version' => $this->state['version'] ?? 0,
            'coupon' => $this->state['coupon'],
            'promotion_id' => $promotion['id'] ?? null,
            'subtotal' => $subtotal,
            'discount_amount' => $discount,
            'shipping_fee' => 0,
            'total_amount' => $subtotal - $discount,
            'items' => $canonicalItems,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

        return [
            'items' => $items, 'count' => array_sum($this->state['items']), 'subtotal' => $subtotal,
            'coupon' => $this->state['coupon'], 'promotion' => $promotion, 'discount_amount' => $discount,
            'shipping_fee' => 0, 'total_amount' => $subtotal - $discount,
            'cart_version' => $this->state['version'] ?? 0,
            'token' => $token,
        ];
    }

    private function components(array $parts, int $sets): array
    {
        $rows = [];
        foreach ($parts as $part) {
            $rows[] = [
                'component_variant_id' => $part['component_variant_id'], 'slot_type' => $part['slot_type'],
                'component_name_snapshot' => $part['name'], 'sku_snapshot' => $part['sku'],
                'quantity' => $part['quantity'] * $sets, 'warranty_months' => $part['warranty_months'],
            ];
        }
        return $rows;
    }

    /**
     * Evaluate and verify checkout quote against the locked DB cart row + locked sellable projection
     * inside an active READ COMMITTED transaction (consistent with GET checkout projection).
     */
    public function checkoutQuoteLocked(array $cartRow, array $lockedItems, string $token): array
    {
        $this->refreshCatalogAndSales();
        $sellable = [];
        foreach ($lockedItems as $sku => $qty) {
            if (isset($this->catalog[$sku]) && $qty >= 1) {
                $sellable[$sku] = $qty;
            }
        }
        $this->state = [
            'cart_id' => $cartRow['id'],
            'items' => $sellable,
            'coupon' => $cartRow['coupon_code'],
            'version' => $cartRow['version'],
        ];
        $quote = $this->quote();
        if (!$quote['items'] || !hash_equals($quote['token'], $token)) {
            throw new DomainException('Giỏ hàng hoặc giá đã thay đổi. Vui lòng kiểm tra lại trước khi đặt.');
        }
        $this->validateStock($sellable);
        return $quote;
    }

    public function checkoutQuote(string $token): array
    {
        $quote = $this->quote();
        if (!$quote['items'] || !hash_equals($quote['token'], $token)) {
            throw new DomainException('Giỏ hàng hoặc giá đã thay đổi. Vui lòng kiểm tra lại trước khi đặt.');
        }
        $this->validateStock($this->state['items']);
        return $quote;
    }

    public function syncEmptyInMemory(?int $newVersion = null): void
    {
        $this->state['items'] = [];
        $this->state['coupon'] = '';
        if ($newVersion !== null) {
            $this->state['version'] = $newVersion;
        }
    }

    public function clear(): void
    {
        if ($this->persistToDb) {
            CartModel::clearByUser((int) $this->buyer['id']);
            $cartRow = CartModel::findByUser((int) $this->buyer['id']);
            $this->syncEmptyInMemory($cartRow['version'] ?? ($this->state['version'] + 1));
            return;
        }
        $this->syncEmptyInMemory($this->state['version'] + 1);
    }

    public static function count(?array $buyer): int
    {
        if (!$buyer || empty($buyer['id'])) return 0;
        return CartModel::countByUser((int) $buyer['id']);
    }
}
