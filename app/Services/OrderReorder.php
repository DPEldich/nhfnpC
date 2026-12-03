<?php
declare(strict_types=1);

namespace App\Services;

use App\Models\{OrderModel, ProductModel};
use DomainException;

final class OrderReorder
{
    private const ABORT_SENTINEL = '__REORDER_ABORT__';
    private const SESSION_KEY = '_reorder_snapshots';
    private const SECRET_SESSION_KEY = '_reorder_secret';
    private const SLOT_LABELS = [
        'cpu' => 'CPU',
        'mainboard' => 'Mainboard',
        'ram' => 'RAM',
        'vga' => 'VGA',
        'ssd' => 'SSD',
        'hdd' => 'HDD',
        'psu' => 'Nguồn',
        'case' => 'Vỏ máy',
        'cooler' => 'Tản nhiệt',
        'fan' => 'Quạt',
        'other' => 'Khác',
    ];

    public static function preview(array $buyer, array $order, ?ShoppingCart $cart = null): array
    {
        $cart ??= new ShoppingCart($buyer);
        $preview = self::buildPreview($buyer, $order, $cart);
        self::rememberPreview($preview);
        return self::publicPreview($preview);
    }

    public static function confirm(array $buyer, array $order, array $post): array
    {
        $parsed = self::parseSelection($post);
        $cart = new ShoppingCart($buyer);
        $aborted = null;

        try {
            $cart->addItemsWithPrecheck(static function (ShoppingCart $lockedCart) use ($buyer, $order, $parsed, &$aborted): array {
                $existingSecret = self::existingSigningSecret();
                $lookup = self::lookupSnapshot(
                    $parsed['token'],
                    (int) $buyer['id'],
                    (int) $order['id'],
                    (string) $order['order_code'],
                    $existingSecret
                );
                $livePreview = self::buildPreview($buyer, $order, $lockedCart);
                $isFresh = $lookup['status'] === 'valid'
                    && hash_equals($lookup['canonical_json'], $livePreview['canonical_json']);
                $evaluation = self::evaluateSelection($livePreview, $parsed, $isFresh);

                if (!$isFresh || $evaluation['errors'] !== []) {
                    $staleReasons = !$isFresh
                        ? self::diffPreviewReasons($parsed['token'], $lookup, $livePreview['canonical'], $livePreview['candidates'])
                        : [];
                    $aborted = [
                        'ok' => false,
                        'stale' => !$isFresh,
                        'preview' => $livePreview,
                        'retained_checked' => $evaluation['retained_checked'],
                        'retained_qtys' => $evaluation['retained_qtys'],
                        'stale_reasons' => $staleReasons,
                        'errors' => $evaluation['errors'],
                    ];
                    throw new DomainException(self::ABORT_SENTINEL);
                }

                return $evaluation['lines'];
            });

            self::markPreviewConsumed($parsed['token']);
            return ['ok' => true];
        } catch (DomainException $e) {
            if ($aborted !== null && $e->getMessage() === self::ABORT_SENTINEL) {
                self::rememberPreview($aborted['preview']);
                $aborted['preview'] = self::publicPreview($aborted['preview']);
                return $aborted;
            }
            $freshPreview = self::preview($buyer, $order);
            $fallbackEval = self::evaluateSelection($freshPreview, $parsed, false);
            return [
                'ok' => false,
                'stale' => false,
                'preview' => $freshPreview,
                'retained_checked' => $fallbackEval['retained_checked'],
                'retained_qtys' => $fallbackEval['retained_qtys'],
                'stale_reasons' => [],
                'errors' => [$e->getMessage()],
            ];
        }
    }

    private static function buildPreview(array $buyer, array $order, ShoppingCart $cart): array
    {
        $orderItems = OrderModel::itemsByOrderId((int) $order['id']);
        $grouped = self::groupOrderItems($orderItems);
        $variantIds = array_keys($grouped);
        $liveVariants = ProductModel::variantsByIdsWithProduct($variantIds);

        $prebuiltIds = [];
        foreach ($grouped as $vid => $g) {
            $type = $liveVariants[$vid]['product_type'] ?? $g['product_type_snapshot'];
            if ($type === 'prebuilt_pc') {
                $prebuiltIds[] = $vid;
            }
        }
        $prebuiltBoms = ProductModel::prebuiltItemsByVariantIds($prebuiltIds);
        $cartSnapshot = $cart->cartSnapshot();

        $candidates = [];
        $selectableCount = 0;
        foreach ($grouped as $g) {
            $row = self::evaluateCandidate($g, $liveVariants[$g['variant_id']] ?? null, $prebuiltBoms[$g['variant_id']] ?? [], $cart, $cartSnapshot);
            if ($row['selectable']) {
                $selectableCount++;
            }
            $candidates[] = $row;
        }

        $canonical = self::canonicalPayload($buyer, $order, $cartSnapshot, $candidates);
        $canonicalJson = self::encodeCanonical($canonical);
        $nonce = bin2hex(random_bytes(16));
        $token = self::signPreview($nonce, $canonicalJson, self::signingSecret());

        return [
            'order' => $order,
            'cart' => $cartSnapshot,
            'catalog_stocks' => self::physicalStockMap($candidates, $cart->catalogMap()),
            'candidates' => $candidates,
            'selectable_count' => $selectableCount,
            'token' => $token,
            'nonce' => $nonce,
            'canonical' => $canonical,
            'canonical_json' => $canonicalJson,
        ];
    }

    private static function groupOrderItems(array $orderItems): array
    {
        $grouped = [];
        foreach ($orderItems as $item) {
            $vid = (int) $item['variant_id'];
            if (!isset($grouped[$vid])) {
                $grouped[$vid] = [
                    'order_item_id' => (int) $item['id'],
                    'variant_id' => $vid,
                    'ordered_quantity' => (int) $item['quantity'],
                    'old_unit_price' => $item['unit_price'],
                    'old_unit_price_min' => $item['unit_price'],
                    'old_unit_price_max' => $item['unit_price'],
                    'old_line_total' => (float) $item['line_total'],
                    'product_type_snapshot' => (string) $item['product_type_snapshot'],
                    'product_name_snapshot' => (string) $item['product_name_snapshot'],
                    'sku_snapshot' => (string) $item['sku_snapshot'],
                    'line_count' => 1,
                ];
                continue;
            }
            $grouped[$vid]['ordered_quantity'] += (int) $item['quantity'];
            $grouped[$vid]['old_unit_price_min'] = min($grouped[$vid]['old_unit_price_min'], $item['unit_price']);
            $grouped[$vid]['old_unit_price_max'] = max($grouped[$vid]['old_unit_price_max'], $item['unit_price']);
            $grouped[$vid]['old_line_total'] += (float) $item['line_total'];
            $grouped[$vid]['line_count']++;
        }
        return $grouped;
    }

    private static function evaluateCandidate(
        array $group,
        ?array $live,
        array $bomRows,
        ShoppingCart $cart,
        array $cartSnapshot
    ): array {
        $vid = $group['variant_id'];
        $catalogVariant = $cart->catalogVariantById($vid);
        $isLiveActive = $catalogVariant !== null;
        $isPrebuilt = ($live['product_type'] ?? $group['product_type_snapshot']) === 'prebuilt_pc';

        $labels = self::resolveLabels($group, $live, $catalogVariant);
        [$bom, $bomBroken] = $isPrebuilt ? self::resolveBom($bomRows, $cart) : [[], false];

        $base = [
            'order_item_id' => $group['order_item_id'],
            'variant_id' => $vid,
            'ordered_quantity' => $group['ordered_quantity'],
            'line_count' => $group['line_count'],
            'old_unit_price' => $group['old_unit_price'],
            'old_unit_price_min' => $group['old_unit_price_min'],
            'old_unit_price_max' => $group['old_unit_price_max'],
            'is_prebuilt' => $isPrebuilt,
            'bom' => $bom,
        ] + $labels;

        if (!$isLiveActive || ($isPrebuilt && $bomBroken)) {
            return $base + [
                'status' => 'discontinued',
                'status_label' => 'Ngừng bán',
                'selectable' => false,
                'explanation' => $isPrebuilt && $bomBroken
                    ? 'Một hoặc nhiều linh kiện trong cấu hình PC hiện đã ngừng bán.'
                    : 'Sản phẩm hoặc phiên bản này hiện đã ngừng bán.',
                'unit_price' => null,
                'regular_price' => null,
                'list_price' => null,
                'flash_sale' => null,
                'flash_quota_exhausted' => false,
                'stock_total' => 0,
                'in_cart_qty' => 0,
                'stock_after_cart' => 0,
                'flash_after_cart' => null,
                'max_additional' => 0,
                'max_input' => 0,
            ];
        }

        $offer = $cart->availabilityWithCart($catalogVariant['sku'], $cartSnapshot);
        if (!$offer) {
            return $base + [
                'status' => 'discontinued',
                'status_label' => 'Ngừng bán',
                'selectable' => false,
                'explanation' => 'Sản phẩm hoặc phiên bản này hiện đã ngừng bán.',
                'unit_price' => null,
                'regular_price' => null,
                'list_price' => null,
                'flash_sale' => null,
                'flash_quota_exhausted' => false,
                'stock_total' => 0,
                'in_cart_qty' => 0,
                'stock_after_cart' => 0,
                'flash_after_cart' => null,
                'max_additional' => 0,
                'max_input' => 0,
            ];
        }

        $priceFields = [
            'unit_price' => $offer['unit_price'],
            'regular_price' => $offer['regular_price'],
            'list_price' => $offer['list_price'],
            'flash_sale' => $offer['flash_sale'],
            'flash_quota_exhausted' => $offer['flash_quota_exhausted'],
            'stock_total' => $offer['standalone_stock'],
            'in_cart_qty' => $offer['in_cart_qty'],
            'stock_after_cart' => $offer['stock_after_cart'],
            'flash_after_cart' => $offer['flash_after_cart'],
            'max_additional' => $offer['max_additional'],
            'max_input' => $offer['max_additional'] > 0 ? min(999, $offer['max_additional']) : 0,
        ];

        if ($offer['is_showroom']) {
            return $base + $priceFields + [
                'status' => 'showroom',
                'status_label' => 'Chỉ trưng bày',
                'selectable' => false,
                'explanation' => PcGamingCurator::showroomNotice(),
            ];
        }

        if ($offer['standalone_stock'] <= 0) {
            return $base + $priceFields + [
                'status' => 'out_of_stock',
                'status_label' => 'Hết hàng',
                'selectable' => false,
                'explanation' => $isPrebuilt
                    ? ($bom ? 'Một hoặc nhiều linh kiện trong cấu hình hiện đang hết hàng.' : 'Cấu hình PC hiện chưa có linh kiện lắp ráp khả dụng.')
                    : 'Sản phẩm hiện đã hết hàng trong kho.',
            ];
        }

        if ($offer['max_additional'] <= 0) {
            $reason = $offer['flash_sale'] !== null && $offer['flash_after_cart'] === 0 && $offer['stock_after_cart'] > 0
                ? 'Giỏ hàng hiện tại đã đạt giới hạn Flash Sale còn lại (' . $offer['flash_sale']['remaining'] . ' sản phẩm).'
                : 'Số lượng trong giỏ hàng hiện tại đã đạt mức tồn kho khả dụng.';
            return $base + $priceFields + [
                'status' => 'no_capacity',
                'status_label' => 'Không còn sức chứa',
                'selectable' => false,
                'explanation' => $reason,
            ];
        }

        return $base + $priceFields + [
            'status' => 'available',
            'status_label' => 'Còn hàng',
            'selectable' => true,
            'explanation' => '',
        ];
    }

    private static function resolveLabels(array $group, ?array $live, ?array $catalogVariant): array
    {
        if ($catalogVariant !== null) {
            return [
                'product_name' => $catalogVariant['name'],
                'sku' => $catalogVariant['sku'],
                'variant_name' => $catalogVariant['variant_name'],
                'image_url' => (string) ($catalogVariant['image_url'] ?? ''),
                'product_url' => 'product.php?' . http_build_query([
                    'slug' => $catalogVariant['slug'],
                    'sku' => $catalogVariant['sku'],
                ]),
            ];
        }

        if ($live !== null && $live['product_deleted_at'] === null) {
            return [
                'product_name' => $live['product_name'] !== '' ? $live['product_name'] : $group['product_name_snapshot'],
                'sku' => $live['sku'] !== '' ? $live['sku'] : $group['sku_snapshot'],
                'variant_name' => (string) ($live['variant_name'] ?? ''),
                'image_url' => (string) ($live['image_url'] ?? ''),
                'product_url' => null,
            ];
        }

        return [
            'product_name' => $group['product_name_snapshot'],
            'sku' => $group['sku_snapshot'],
            'variant_name' => (string) ($live['variant_name'] ?? ''),
            'image_url' => (string) ($live['image_url'] ?? ''),
            'product_url' => null,
        ];
    }

    private static function resolveBom(array $bomRows, ShoppingCart $cart): array
    {
        $bom = [];
        $broken = false;
        foreach ($bomRows as $row) {
            $compVid = (int) $row['component_variant_id'];
            $compCatalog = $cart->catalogVariantById($compVid);
            $compActive = (int) $row['variant_active'] === 1
                && (int) $row['product_active'] === 1
                && $row['product_deleted_at'] === null
                && $row['product_type'] === 'component'
                && $compCatalog !== null;
            if (!$compActive) {
                $broken = true;
            }
            $bom[] = [
                'component_variant_id' => $compVid,
                'slot_type' => (string) $row['slot_type'],
                'slot_label' => self::SLOT_LABELS[$row['slot_type']] ?? strtoupper((string) $row['slot_type']),
                'sku' => $compCatalog['sku'] ?? (string) $row['sku'],
                'name' => $compCatalog['name'] ?? (string) $row['component_name'],
                'variant_name' => $compCatalog['variant_name'] ?? (string) $row['variant_name'],
                'quantity' => (int) $row['quantity'],
                'stock_quantity' => $compActive ? (int) $compCatalog['stock_quantity'] : 0,
                'is_active' => $compActive,
            ];
        }
        return [$bom, $broken];
    }

    private static function physicalStockMap(array $candidates, array $catalogMap): array
    {
        $stocks = [];
        foreach ($candidates as $row) {
            if (!$row['selectable']) {
                continue;
            }
            if ($row['is_prebuilt']) {
                foreach ($row['bom'] as $part) {
                    $stocks[$part['sku']] = (int) ($catalogMap[$part['sku']]['stock_quantity'] ?? 0);
                }
            } else {
                $stocks[$row['sku']] = (int) ($catalogMap[$row['sku']]['stock_quantity'] ?? 0);
            }
        }
        return $stocks;
    }

    private static function canonicalPayload(array $buyer, array $order, array $cartSnapshot, array $candidates): array
    {
        $cartItems = $cartSnapshot['items'];
        ksort($cartItems);

        return [
            'buyer_id' => (int) $buyer['id'],
            'buyer_role' => (string) ($buyer['role'] ?? 'KH'),
            'order_id' => (int) $order['id'],
            'order_code' => (string) $order['order_code'],
            'cart_id' => $cartSnapshot['cart_id'],
            'cart_version' => $cartSnapshot['version'],
            'cart_items' => $cartItems,
            'rows' => array_map(static fn (array $row): array => [
                'order_item_id' => $row['order_item_id'],
                'variant_id' => $row['variant_id'],
                'sku' => $row['sku'],
                'product_name' => $row['product_name'],
                'variant_name' => $row['variant_name'],
                'status' => $row['status'],
                'selectable' => $row['selectable'],
                'unit_price' => $row['unit_price'],
                'regular_price' => $row['regular_price'],
                'list_price' => $row['list_price'],
                'flash_sale_item_id' => $row['flash_sale']['id'] ?? null,
                'flash_remaining' => $row['flash_sale']['remaining'] ?? null,
                'stock_total' => $row['stock_total'],
                'max_additional' => $row['max_additional'],
                'bom' => array_map(static fn (array $b): array => [
                    'component_variant_id' => $b['component_variant_id'],
                    'sku' => $b['sku'],
                    'quantity' => $b['quantity'],
                    'stock_quantity' => $b['stock_quantity'],
                    'is_active' => $b['is_active'],
                ], $row['bom']),
            ], $candidates),
        ];
    }

    private static function parseSelection(array $post): array
    {
        $token = is_string($post['preview_token'] ?? null) ? trim($post['preview_token']) : '';
        $rawSelected = $post['selected'] ?? [];
        $rawQtys = $post['qty'] ?? [];
        $badStructure = ($post['selected'] ?? null) !== null && !is_array($rawSelected);
        if (!is_array($rawQtys)) {
            $rawQtys = [];
            $badStructure = true;
        }

        $selectedIds = [];
        $seen = [];
        if (is_array($rawSelected)) {
            foreach ($rawSelected as $val) {
                $str = is_scalar($val) ? trim((string) $val) : '';
                if (preg_match('/^[1-9][0-9]*$/D', $str) !== 1) {
                    $badStructure = true;
                    continue;
                }
                $id = (int) $str;
                if (isset($seen[$id])) {
                    $badStructure = true;
                    continue;
                }
                $seen[$id] = true;
                $selectedIds[] = $id;
            }
        }

        $qtyInputs = [];
        foreach ($rawQtys as $k => $v) {
            if (is_int($k) || (is_string($k) && preg_match('/^[1-9][0-9]*$/D', $k) === 1)) {
                $qtyInputs[(int) $k] = is_scalar($v) ? trim((string) $v) : '';
            }
        }

        return [
            'token' => $token,
            'selected_ids' => $selectedIds,
            'qty_inputs' => $qtyInputs,
            'bad_structure' => $badStructure,
        ];
    }

    private static function evaluateSelection(array $livePreview, array $parsed, bool $isFresh = true): array
    {
        $byId = array_column($livePreview['candidates'], null, 'order_item_id');
        $isStaleCheck = !$isFresh;
        $errors = [];
        $retainedChecked = [];
        $retainedQtys = [];
        $validSelected = [];
        $lines = [];

        if ($parsed['bad_structure']) {
            $errors[] = 'Dữ liệu lựa chọn gửi lên không hợp lệ.';
        }
        if ($parsed['selected_ids'] === []) {
            $errors[] = 'Vui lòng chọn ít nhất một sản phẩm để thêm vào giỏ hàng.';
        }

        foreach ($parsed['selected_ids'] as $id) {
            if (!isset($byId[$id])) {
                $errors[] = 'Lựa chọn chứa sản phẩm không thuộc đơn hàng này.';
                continue;
            }
            $row = $byId[$id];
            $rawQty = $parsed['qty_inputs'][$id] ?? '';
            $isPositiveInt = preg_match('/^[1-9][0-9]*$/D', $rawQty) === 1;
            $qty = $isPositiveInt ? (int) $rawQty : 0;

            if (!$row['selectable']) {
                $errors[] = $row['product_name'] . ' hiện không thể chọn (' . $row['status_label'] . ').';
                continue;
            }

            $retainedChecked[$id] = true;
            if (!$isPositiveInt || $qty < 1 || $qty > 999) {
                $errors[] = 'Số lượng cho ' . $row['product_name'] . ' phải là số nguyên từ 1 đến 999.';
                $retainedQtys[$id] = ($isPositiveInt && $qty >= 1) ? min(999, $row['max_input']) : 1;
                continue;
            }

            if ($qty > $row['max_additional']) {
                if ($isStaleCheck) {
                    $retainedQtys[$id] = $row['max_input'];
                    $errors[] = 'Sức chứa của ' . $row['product_name'] . ' đã giảm còn tối đa ' . $row['max_additional'] . ' (đã điều chỉnh về ' . $row['max_input'] . ').';
                } else {
                    $retainedQtys[$id] = $qty;
                    $errors[] = 'Số lượng ' . $row['product_name'] . ' (' . $qty . ') vượt quá mức có thể thêm (' . $row['max_additional'] . ').';
                }
                continue;
            }

            $retainedQtys[$id] = $qty;
            $validSelected[$id] = $qty;
            $lines[$row['sku']] = ($lines[$row['sku']] ?? 0) + $qty;
        }

        foreach ($byId as $id => $row) {
            if (isset($retainedQtys[$id]) || !$row['selectable']) {
                continue;
            }
            $rawQty = $parsed['qty_inputs'][$id] ?? '';
            if (preg_match('/^[1-9][0-9]*$/D', $rawQty) === 1) {
                $retainedQtys[$id] = min((int) $rawQty, $row['max_input']);
            }
        }

        $errors = array_merge($errors, self::validateAggregateDemand($validSelected, $byId, $livePreview));

        return [
            'errors' => array_values(array_unique($errors)),
            'retained_checked' => $retainedChecked,
            'retained_qtys' => $retainedQtys,
            'lines' => $lines,
        ];
    }

    private static function validateAggregateDemand(array $validSelected, array $byId, array $livePreview): array
    {
        if (!$validSelected) {
            return [];
        }
        $aggUsage = $livePreview['cart']['component_usage'];
        $touched = [];
        foreach ($validSelected as $id => $qty) {
            $row = $byId[$id];
            if ($row['is_prebuilt']) {
                foreach ($row['bom'] as $part) {
                    $pSku = $part['sku'];
                    $aggUsage[$pSku] = ($aggUsage[$pSku] ?? 0) + $qty * $part['quantity'];
                    $touched[$pSku] = true;
                }
            } else {
                $pSku = $row['sku'];
                $aggUsage[$pSku] = ($aggUsage[$pSku] ?? 0) + $qty;
                $touched[$pSku] = true;
            }
        }

        $errors = [];
        $stocks = $livePreview['catalog_stocks'];
        foreach (array_keys($touched) as $pSku) {
            $available = (int) ($stocks[$pSku] ?? 0);
            $needed = (int) ($aggUsage[$pSku] ?? 0);
            if ($needed > $available) {
                $inCart = (int) ($livePreview['cart']['component_usage'][$pSku] ?? 0);
                $errors[] = "Tổng nhu cầu cho SKU {$pSku} (gồm {$inCart} trong giỏ hàng và các mục đã chọn) là {$needed}, vượt quá tồn kho {$available}.";
            }
        }
        return $errors;
    }

    private static function existingSigningSecret(): string
    {
        $secret = $_SESSION[self::SECRET_SESSION_KEY] ?? null;
        return (is_string($secret) && preg_match('/^[a-f0-9]{64}$/', $secret) === 1) ? $secret : '';
    }

    private static function signingSecret(): string
    {
        $existing = self::existingSigningSecret();
        if ($existing !== '') {
            return $existing;
        }
        $secret = bin2hex(random_bytes(32));
        $_SESSION[self::SECRET_SESSION_KEY] = $secret;
        return $secret;
    }

    private static function encodeCanonical(array $canonical): string
    {
        $json = json_encode($canonical, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION);
        if (!is_string($json)) {
            throw new DomainException('Không thể mã hóa dữ liệu xem trước đơn hàng.');
        }
        return $json;
    }

    private static function signPreview(string $nonce, string $canonicalJson, string $secret): string
    {
        return hash_hmac('sha256', $nonce . '|' . $canonicalJson, $secret);
    }

    private static function publicPreview(array $preview): array
    {
        unset($preview['nonce'], $preview['canonical_json']);
        return $preview;
    }

    private static function lookupSnapshot(
        string $token,
        int $buyerId,
        int $orderId,
        string $orderCode,
        string $secret
    ): array {
        $bag = $_SESSION[self::SESSION_KEY] ?? null;
        $entry = ($token !== '' && is_array($bag) && isset($bag[$token]) && is_array($bag[$token]))
            ? $bag[$token]
            : null;
        if ($entry === null) {
            return ['status' => 'absent', 'canonical' => null, 'canonical_json' => ''];
        }

        $nonce = $entry['nonce'] ?? null;
        $canonical = $entry['canonical'] ?? null;
        $hasValidShape = preg_match('/^[a-f0-9]{64}$/', $token) === 1
            && $secret !== ''
            && is_string($nonce) && $nonce !== ''
            && is_array($canonical);
        if (!$hasValidShape) {
            return ['status' => 'invalid', 'canonical' => null, 'canonical_json' => ''];
        }

        $canonicalJson = self::encodeCanonical($canonical);
        $expected = self::signPreview($nonce, $canonicalJson, $secret);
        $owned = ($canonical['buyer_id'] ?? null) === $buyerId
            && ($canonical['order_id'] ?? null) === $orderId
            && ($canonical['order_code'] ?? null) === $orderCode;
        if (!hash_equals($expected, $token) || !$owned) {
            return ['status' => 'invalid', 'canonical' => null, 'canonical_json' => ''];
        }

        return [
            'status' => !empty($entry['consumed']) ? 'consumed' : 'valid',
            'canonical' => $canonical,
            'canonical_json' => $canonicalJson,
        ];
    }

    private static function rememberPreview(array $preview): void
    {
        if (!isset($_SESSION[self::SESSION_KEY]) || !is_array($_SESSION[self::SESSION_KEY])) {
            $_SESSION[self::SESSION_KEY] = [];
        }
        $_SESSION[self::SESSION_KEY][$preview['token']] = [
            'nonce' => $preview['nonce'],
            'canonical' => $preview['canonical'],
            'consumed' => false,
        ];
        if (count($_SESSION[self::SESSION_KEY]) > 10) {
            $_SESSION[self::SESSION_KEY] = array_slice($_SESSION[self::SESSION_KEY], -10, null, true);
        }
    }

    private static function markPreviewConsumed(string $token): void
    {
        if ($token !== '' && isset($_SESSION[self::SESSION_KEY][$token]) && is_array($_SESSION[self::SESSION_KEY][$token])) {
            $_SESSION[self::SESSION_KEY][$token]['consumed'] = true;
        }
    }

    private static function diffPreviewReasons(
        string $submittedToken,
        array $lookup,
        array $newCanonical,
        array $candidates
    ): array {
        if ($submittedToken !== '') {
            unset($_SESSION[self::SESSION_KEY][$submittedToken]);
        }

        if ($lookup['status'] === 'absent') {
            return ['Phiên xem trước đã hết hạn hoặc chưa được cấp hợp lệ. Vui lòng kiểm tra thông tin mới nhất trước khi xác nhận.'];
        }
        if ($lookup['status'] === 'invalid' || !is_array($lookup['canonical'])) {
            return ['Dữ liệu xem trước không hợp lệ hoặc không thuộc đơn hàng này. Vui lòng kiểm tra lại trước khi xác nhận.'];
        }

        $old = $lookup['canonical'];
        $reasons = [];
        if (($old['cart_id'] ?? null) !== $newCanonical['cart_id']
            || ($old['cart_version'] ?? null) !== $newCanonical['cart_version']
            || ($old['cart_items'] ?? null) !== $newCanonical['cart_items']) {
            $reasons[] = 'Giỏ hàng hiện tại đã thay đổi kể từ lần xem trước.';
        }

        $oldRows = array_column($old['rows'] ?? [], null, 'order_item_id');
        $labels = array_column($candidates, 'status_label', 'order_item_id');
        foreach ($newCanonical['rows'] as $newRow) {
            $id = $newRow['order_item_id'];
            $oldRow = $oldRows[$id] ?? null;
            if (!$oldRow) {
                continue;
            }
            $name = $newRow['product_name'];
            if ($oldRow['status'] !== $newRow['status']) {
                $reasons[] = "{$name} đã đổi trạng thái sang \"" . ($labels[$id] ?? $newRow['status']) . '".';
            } elseif ($oldRow['unit_price'] !== $newRow['unit_price']) {
                $oldPrice = $oldRow['unit_price'] === null ? '—' : format_vnd($oldRow['unit_price']);
                $newPrice = $newRow['unit_price'] === null ? '—' : format_vnd($newRow['unit_price']);
                $reasons[] = "Giá của {$name} đã thay đổi ({$oldPrice} → {$newPrice}).";
            } elseif ($oldRow['max_additional'] !== $newRow['max_additional']
                || $oldRow['stock_total'] !== $newRow['stock_total']
                || $oldRow['flash_remaining'] !== $newRow['flash_remaining']) {
                $reasons[] = "Tồn kho hoặc hạn mức của {$name} đã thay đổi (có thể thêm tối đa {$newRow['max_additional']}).";
            } elseif ($oldRow['bom'] !== $newRow['bom']) {
                $reasons[] = "Cấu hình linh kiện của {$name} đã được cập nhật.";
            } elseif ($oldRow['sku'] !== $newRow['sku'] || $oldRow['variant_name'] !== $newRow['variant_name']) {
                $reasons[] = "Thông tin phiên bản của {$name} đã được cập nhật.";
            }
        }

        if ($reasons === [] && $lookup['status'] === 'consumed') {
            return ['Phiên xem trước này đã được xác nhận trước đó. Vui lòng kiểm tra lại thông tin hiện tại trước khi xác nhận lại.'];
        }

        return $reasons ?: ['Thông tin giá, tồn kho hoặc giỏ hàng đã cập nhật. Vui lòng xem lại và xác nhận lần nữa.'];
    }
}
