<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Models\{CategoryModel, OrderModel, ProductModel};

/**
 * Loads order BOM snapshots, warranty replacement evidence, historical component EAV
 * (with exact id+SKU verification), and active component candidates for PC upgrade advice.
 */
final class PcUpgradeCatalog
{
    public const SINGLE_SLOTS = ['cpu', 'mainboard', 'vga', 'psu', 'case', 'cooler'];

    public const SLOT_LABELS = [
        'cpu' => 'CPU',
        'mainboard' => 'Bo mạch chủ',
        'ram' => 'RAM',
        'vga' => 'Card đồ họa',
        'ssd' => 'Ổ SSD',
        'hdd' => 'Ổ cứng HDD',
        'psu' => 'Nguồn',
        'case' => 'Vỏ máy',
        'cooler' => 'Tản nhiệt',
        'fan' => 'Quạt',
        'other' => 'Khác',
    ];

    private const DESKTOP_BOARD_FORM_FACTORS = [
        'ATX', 'E-ATX', 'EATX', 'MATX', 'M-ATX', 'MICRO-ATX', 'MICRO ATX', 'ITX', 'MINI-ITX', 'MINI ITX',
    ];

    /**
     * Return eligible prebuilt PC lines from an already-hydrated order for its owner.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function eligibleMachinesForOrder(array $order, int $buyerId): array
    {
        if ($buyerId <= 0 || (int) ($order['customer_id'] ?? 0) !== $buyerId) {
            return [];
        }
        if (!in_array((string) ($order['order_channel'] ?? ''), ['online', 'offline_pos'], true)) {
            return [];
        }
        if (($order['order_status'] ?? '') !== 'completed' || ($order['payment_status'] ?? '') !== 'paid') {
            return [];
        }
        if (!empty($order['returned_at'])) {
            return [];
        }

        $machines = [];
        foreach ($order['items'] ?? [] as $item) {
            $normalized = self::normalizeMachineComponents($item);
            if ($normalized === null) {
                continue;
            }
            $name = (string) ($item['product_name_snapshot'] ?? '');
            $sku = (string) ($item['sku_snapshot'] ?? '');
            $machines[] = [
                'order_item_id' => (int) $item['id'],
                'variant_id' => (int) $item['variant_id'],
                'product_name' => $name,
                'sku' => $sku,
                'line_quantity' => (int) $item['quantity'],
                'components_count' => count($normalized),
                'label' => $name . ' (' . $sku . ')',
            ];
        }
        return $machines;
    }

    /**
     * List buyer's completed, paid, unreturned orders that contain at least one eligible PC.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function eligibleOrdersForBuyer(int $buyerId, int $limit = 30): array
    {
        if ($buyerId <= 0) {
            return [];
        }
        $limit = max(1, min(100, $limit));
        $rows = Database::fetchAll(
            "SELECT o.*,
                    p.name AS promotion_label,
                    (SELECT ir.receipt_date FROM inventory_receipts ir
                     WHERE ir.order_id = o.id AND ir.reason = 'customer_return' LIMIT 1) AS returned_at
             FROM orders o
             LEFT JOIN promotions p ON p.id = o.promotion_id
             WHERE o.customer_id = ?
               AND o.order_channel IN ('online', 'offline_pos')
               AND o.order_status = 'completed'
               AND o.payment_status = 'paid'
               AND NOT EXISTS (
                   SELECT 1 FROM inventory_receipts ir2
                   WHERE ir2.order_id = o.id AND ir2.reason = 'customer_return'
               )
             ORDER BY o.created_at DESC, o.id DESC
             LIMIT {$limit}",
            [$buyerId]
        );
        if (!$rows) {
            return [];
        }
        $orders = OrderModel::attachDetailsBatch($rows);
        $eligible = [];
        foreach ($orders as $order) {
            $machines = self::eligibleMachinesForOrder($order, $buyerId);
            if ($machines) {
                $eligible[] = ['order' => $order, 'machines' => $machines];
            }
        }
        return $eligible;
    }

    /**
     * Normalize order_item_components to per-machine quantities; fail closed if ambiguous.
     *
     * @return array<int, array<string, mixed>>|null
     */
    public static function normalizeMachineComponents(array $item): ?array
    {
        if (($item['product_type_snapshot'] ?? '') !== 'prebuilt_pc') {
            return null;
        }
        $lineQty = (int) ($item['quantity'] ?? 0);
        $components = $item['components'] ?? [];
        if ($lineQty < 1 || !is_array($components) || $components === []) {
            return null;
        }

        $singleCounts = [];
        $normalized = [];
        foreach ($components as $comp) {
            $totalQty = (int) ($comp['quantity'] ?? 0);
            if ($totalQty < 1 || ($totalQty % $lineQty) !== 0) {
                return null;
            }
            $perQty = intdiv($totalQty, $lineQty);
            $slot = (string) ($comp['slot_type'] ?? 'other');
            if (in_array($slot, self::SINGLE_SLOTS, true)) {
                $singleCounts[$slot] = ($singleCounts[$slot] ?? 0) + $perQty;
                if ($singleCounts[$slot] > 1) {
                    return null;
                }
            }
            $normalized[] = $comp + ['per_machine_qty' => $perQty];
        }
        return $normalized;
    }

    /**
     * Load live order, machine snapshot, warranty replacement signals, and historical EAV specs.
     *
     * @return array<string, mixed>
     */
    public static function loadOrderMachineContext(int $buyerId, string $orderCode, int $requestedItemId = 0): array
    {
        $orderCode = trim($orderCode);
        if ($buyerId <= 0 || $orderCode === '') {
            return ['status' => 'not_found'];
        }
        $order = OrderModel::findByCode($orderCode);
        if (!$order || (int) ($order['customer_id'] ?? 0) !== $buyerId) {
            return ['status' => 'not_found'];
        }

        $order = OrderModel::attachDetails($order);
        if (!in_array((string) $order['order_channel'], ['online', 'offline_pos'], true)) {
            return ['status' => 'ineligible', 'order' => $order, 'reason' => 'Chỉ hỗ trợ đơn hàng online hoặc đơn POS gắn với tài khoản của bạn.'];
        }
        if ($order['order_status'] !== 'completed' || $order['payment_status'] !== 'paid') {
            return ['status' => 'ineligible', 'order' => $order, 'reason' => 'Chỉ hỗ trợ đơn hàng đã hoàn tất và đã thanh toán.'];
        }
        if (!empty($order['returned_at'])) {
            return ['status' => 'ineligible', 'order' => $order, 'reason' => 'Đơn hàng này đã được trả hàng nên không thể dùng để gợi ý nâng cấp.'];
        }

        $eligibleMachines = self::eligibleMachinesForOrder($order, $buyerId);
        if (!$eligibleMachines) {
            return ['status' => 'ineligible', 'order' => $order, 'reason' => 'Đơn hàng này không có bộ PC ráp sẵn có cấu hình linh kiện hợp lệ trên hóa đơn.'];
        }

        $selectedMeta = $requestedItemId !== 0
            ? (array_column($eligibleMachines, null, 'order_item_id')[$requestedItemId] ?? null)
            : $eligibleMachines[0];
        if (!$selectedMeta) {
            return ['status' => 'not_found'];
        }

        $selectedItem = null;
        foreach ($order['items'] as $it) {
            if ((int) $it['id'] === (int) $selectedMeta['order_item_id']) {
                $selectedItem = $it;
                break;
            }
        }
        $normalizedComps = $selectedItem ? self::normalizeMachineComponents($selectedItem) : null;
        if (!$selectedItem || $normalizedComps === null) {
            return ['status' => 'ineligible', 'order' => $order, 'reason' => 'Dữ liệu cấu hình theo từng máy trong đơn hàng chưa rõ ràng.'];
        }

        $warrantySignals = self::loadWarrantySignals((int) $order['id'], (int) $selectedItem['id']);
        $variantIds = array_map(static fn (array $c): int => (int) $c['component_variant_id'], $normalizedComps);
        $historicalVariants = self::loadVariantsWithSpecs($variantIds, false);

        $parts = [];
        foreach ($normalizedComps as $comp) {
            $compId = (int) $comp['id'];
            $compVid = (int) $comp['component_variant_id'];
            $snapshotSku = (string) $comp['sku_snapshot'];
            $snapshotName = (string) $comp['component_name_snapshot'];
            $slot = (string) $comp['slot_type'];
            $live = $historicalVariants[$compVid] ?? null;
            $idSkuMatch = $live !== null && $live['variant_id'] === $compVid && $live['sku'] === $snapshotSku;

            $replacedClaim = $warrantySignals['replaced_by_comp'][$compId]
                ?? $warrantySignals['replaced_whole_item']
                ?? null;
            $openClaim = $warrantySignals['open_by_comp'][$compId]
                ?? $warrantySignals['open_whole_item']
                ?? null;

            $unverifiableReasons = [];
            if (!$idSkuMatch) {
                $unverifiableReasons[] = 'Không thể đối chiếu chính xác mã SKU lịch sử (' . $snapshotSku . ') với dữ liệu thông số hiện tại.';
            }
            if ($replacedClaim !== null) {
                $note = 'Đã ghi nhận đổi bảo hành hoàn tất';
                if (!empty($replacedClaim['claim_code'])) {
                    $note .= ' (' . $replacedClaim['claim_code'] . ')';
                }
                if (!empty($replacedClaim['replacement_serial_code'])) {
                    $note .= ' sang serial ' . $replacedClaim['replacement_serial_code'];
                }
                $unverifiableReasons[] = $note . ' nên không mặc định giữ nguyên linh kiện gốc.';
            }

            $specsVerified = $idSkuMatch && $replacedClaim === null;
            $parts[] = [
                'order_item_component_id' => $compId,
                'component_variant_id' => $compVid,
                'slot_type' => $slot,
                'slot_label' => self::SLOT_LABELS[$slot] ?? strtoupper($slot),
                'snapshot_name' => $snapshotName,
                'snapshot_sku' => $snapshotSku,
                'per_machine_qty' => (int) $comp['per_machine_qty'],
                'ordered_total_qty' => (int) $comp['quantity'],
                'warranty_months' => (int) ($comp['warranty_months'] ?? 0),
                'identity_verified' => $idSkuMatch,
                'warranty_replaced' => $replacedClaim !== null,
                'replaced_claim' => $replacedClaim,
                'open_claim' => $openClaim,
                'specs_verified' => $specsVerified,
                'unverifiable_reasons' => $unverifiableReasons,
                'is_archived_or_inactive' => $live === null || empty($live['is_active_for_purchase']),
                'is_active_for_purchase' => $idSkuMatch && !empty($live['is_active_for_purchase']),
                'specs' => $idSkuMatch ? $live['specs'] : [],
                'image_url' => $live['image_url'] ?? '',
            ];
        }

        return [
            'status' => 'ok',
            'order' => $order,
            'eligible_machines' => $eligibleMachines,
            'machine' => $selectedMeta,
            'order_item' => $selectedItem,
            'parts' => $parts,
        ];
    }

    /**
     * Load active, non-deleted component candidates for a target slot ('ram' or 'vga').
     *
     * @return array<string, array<string, mixed>> Keyed by SKU
     */
    public static function loadActiveCandidatesBySlot(string $slot): array
    {
        $rows = Database::fetchAll(
            "SELECT pv.id AS variant_id, pv.sku, pv.variant_name, pv.image_url,
                    pv.price, pv.sale_price, pv.stock_quantity, pv.is_active AS variant_active,
                    p.id AS product_id, p.name AS product_name, p.slug AS product_slug,
                    p.product_type, p.is_active AS product_active, p.deleted_at,
                    c.component_slot, b.name AS brand, b.slug AS brand_slug
             FROM product_variants pv
             JOIN products p ON p.id = pv.product_id
             JOIN categories c ON c.id = p.category_id
             LEFT JOIN brands b ON b.id = p.brand_id
             WHERE p.product_type = 'component'
               AND p.deleted_at IS NULL
               AND p.is_active = 1
               AND pv.is_active = 1
               AND c.component_slot = ?
             ORDER BY pv.sku ASC, pv.id ASC",
            [$slot]
        );
        return self::hydrateCandidateRows($rows);
    }

    /**
     * Load historical or active variants by IDs with merged EAV specifications.
     *
     * @param int[] $variantIds
     * @return array<int, array<string, mixed>> Keyed by variant_id
     */
    public static function loadVariantsWithSpecs(array $variantIds, bool $activeOnly = false): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $variantIds), static fn (int $id): bool => $id > 0)));
        if (!$ids) {
            return [];
        }
        $in = implode(',', array_fill(0, count($ids), '?'));
        $activeSql = $activeOnly ? " AND p.deleted_at IS NULL AND p.is_active = 1 AND pv.is_active = 1 AND p.product_type = 'component'" : '';
        $rows = Database::fetchAll(
            "SELECT pv.id AS variant_id, pv.sku, pv.variant_name, pv.image_url,
                    pv.price, pv.sale_price, pv.stock_quantity, pv.is_active AS variant_active,
                    p.id AS product_id, p.name AS product_name, p.slug AS product_slug,
                    p.product_type, p.is_active AS product_active, p.deleted_at,
                    c.component_slot, b.name AS brand, b.slug AS brand_slug
             FROM product_variants pv
             JOIN products p ON p.id = pv.product_id
             LEFT JOIN categories c ON c.id = p.category_id
             LEFT JOIN brands b ON b.id = p.brand_id
             WHERE pv.id IN ({$in}){$activeSql}
             ORDER BY pv.id ASC",
            $ids
        );
        $hydrated = self::hydrateCandidateRows($rows);
        $byId = [];
        foreach ($hydrated as $item) {
            $byId[$item['variant_id']] = $item;
        }
        return $byId;
    }

    /**
     * @return array<string, array<string, mixed>> Keyed by SKU
     */
    private static function hydrateCandidateRows(array $rows): array
    {
        if (!$rows) {
            return [];
        }
        $productIds = [];
        $variantIds = [];
        foreach ($rows as $row) {
            $productIds[(int) $row['product_id']] = true;
            $variantIds[(int) $row['variant_id']] = true;
        }
        $pList = array_keys($productIds);
        $vList = array_keys($variantIds);
        $inP = implode(',', array_fill(0, count($pList), '?'));
        $inV = implode(',', array_fill(0, count($vList), '?'));

        $definitions = array_column(CategoryModel::attributes(), null, 'id');
        $prodAttrs = [];
        $varAttrs = [];
        foreach (Database::fetchAll(
            "SELECT * FROM product_attributes
             WHERE product_id IN ({$inP}) AND (variant_id IS NULL OR variant_id IN ({$inV}))
             ORDER BY id ASC",
            array_merge($pList, $vList)
        ) as $attrRow) {
            $aid = (int) $attrRow['attribute_id'];
            if (!isset($definitions[$aid])) {
                continue;
            }
            $norm = [
                'id' => (int) $attrRow['id'],
                'product_id' => (int) $attrRow['product_id'],
                'variant_id' => $attrRow['variant_id'] === null ? null : (int) $attrRow['variant_id'],
                'attribute_id' => $aid,
                'value_text' => $attrRow['value_text'],
                'value_number' => $attrRow['value_number'] === null ? null : (float) $attrRow['value_number'],
            ] + $definitions[$aid];

            if ($norm['variant_id'] === null) {
                $prodAttrs[$norm['product_id']][] = $norm;
            } else {
                $varAttrs[$norm['variant_id']][] = $norm;
            }
        }

        $out = [];
        foreach ($rows as $row) {
            $vid = (int) $row['variant_id'];
            $pid = (int) $row['product_id'];
            $specs = ProductModel::specifications(
                ['attributes' => $prodAttrs[$pid] ?? []],
                ['attributes' => $varAttrs[$vid] ?? []]
            );
            $isActivePurchase = $row['deleted_at'] === null
                && (int) $row['product_active'] === 1
                && (int) $row['variant_active'] === 1
                && (string) $row['product_type'] === 'component';
            $sku = (string) $row['sku'];
            $out[$sku] = [
                'variant_id' => $vid,
                'product_id' => $pid,
                'sku' => $sku,
                'product_name' => (string) $row['product_name'],
                'product_slug' => (string) $row['product_slug'],
                'variant_name' => (string) ($row['variant_name'] ?? ''),
                'product_type' => (string) $row['product_type'],
                'component_slot' => $row['component_slot'],
                'brand' => (string) ($row['brand'] ?? ''),
                'brand_slug' => (string) ($row['brand_slug'] ?? ''),
                'image_url' => (string) ($row['image_url'] ?? ''),
                'is_active_for_purchase' => $isActivePurchase,
                'specs' => $specs,
            ];
        }
        return $out;
    }

    /**
     * Inspect completed warranty replacements and open claims affecting this order item.
     *
     * @return array<string, mixed>
     */
    private static function loadWarrantySignals(int $orderId, int $orderItemId): array
    {
        $claims = Database::fetchAll(
            "SELECT wc.id, wc.claim_code, wc.status, wc.variant_id, wc.serial_id, wc.replacement_serial_id,
                    iri.order_item_id, iri.order_item_component_id,
                    ps_rep.serial_code AS replacement_serial_code
             FROM warranty_claims wc
             JOIN inventory_receipt_items iri ON iri.id = wc.sale_receipt_item_id
             JOIN inventory_receipts ir ON ir.id = iri.receipt_id
             LEFT JOIN product_serials ps_rep ON ps_rep.id = wc.replacement_serial_id
             WHERE ir.order_id = ? AND ir.reason = 'order_sale'
             ORDER BY wc.id ASC",
            [$orderId]
        );

        $replacedByComp = [];
        $openByComp = [];
        $replacedWholeItem = null;
        $openWholeItem = null;

        foreach ($claims as $claim) {
            $compId = $claim['order_item_component_id'] === null ? null : (int) $claim['order_item_component_id'];
            $itemId = $claim['order_item_id'] === null ? null : (int) $claim['order_item_id'];
            $isReplaced = $claim['status'] === 'completed' && $claim['replacement_serial_id'] !== null;
            $isOpen = !in_array($claim['status'], ['completed', 'rejected'], true);

            if ($compId !== null) {
                if ($isReplaced) {
                    $replacedByComp[$compId] = $claim;
                }
                if ($isOpen) {
                    $openByComp[$compId] = $claim;
                }
            } elseif ($itemId === $orderItemId) {
                if ($isReplaced) {
                    $replacedWholeItem = $claim;
                }
                if ($isOpen) {
                    $openWholeItem = $claim;
                }
            }
        }

        // Fallback detection if a sold serial linked to a component was already marked returned/defective.
        $compSerials = Database::fetchAll(
            "SELECT id, order_item_component_id, serial_code, status
             FROM product_serials
             WHERE order_item_component_id IN (
                 SELECT id FROM order_item_components WHERE order_item_id = ?
             ) AND status IN ('returned_to_supplier', 'defective')",
            [$orderItemId]
        );
        foreach ($compSerials as $s) {
            $cid = (int) $s['order_item_component_id'];
            if (!isset($replacedByComp[$cid])) {
                $replacedByComp[$cid] = [
                    'claim_code' => '',
                    'replacement_serial_code' => $s['serial_code'],
                ];
            }
        }

        return [
            'replaced_by_comp' => $replacedByComp,
            'open_by_comp' => $openByComp,
            'replaced_whole_item' => $replacedWholeItem,
            'open_whole_item' => $openWholeItem,
        ];
    }

    /** @return string[] */
    public static function specValues(array $specs, string $code): array
    {
        $raw = $specs[$code]['values'] ?? [];
        if (!is_array($raw)) {
            return [];
        }
        $out = [];
        foreach ($raw as $v) {
            $t = trim((string) $v);
            if ($t !== '') {
                $out[] = $t;
            }
        }
        return $out;
    }

    public static function specSingleText(array $specs, string $code): ?string
    {
        $vals = self::specValues($specs, $code);
        return count($vals) === 1 ? $vals[0] : null;
    }

    public static function specPositiveNumber(array $specs, string $code): ?float
    {
        $val = self::specSingleText($specs, $code);
        if ($val === null || preg_match('/^\d+(?:\.\d+)?$/D', $val) !== 1) {
            return null;
        }
        $num = (float) $val;
        return $num > 0 ? $num : null;
    }

    public static function specPositiveInt(array $specs, string $code): ?int
    {
        $val = self::specSingleText($specs, $code);
        if ($val === null || preg_match('/^\d+(?:\.0+)?$/D', $val) !== 1) {
            return null;
        }
        $int = (int) $val;
        return $int > 0 ? $int : null;
    }

    public static function ramFormFactor(array $specs): ?string
    {
        $raw = self::specSingleText($specs, 'ram_form');
        if ($raw === null) {
            return null;
        }
        $upper = strtoupper(trim($raw));
        if (str_contains($upper, 'SO-DIMM') || str_contains($upper, 'SODIMM') || str_contains($upper, 'SO DIMM')) {
            return 'SO-DIMM';
        }
        if ($upper === 'DIMM' || str_contains($upper, 'DIMM')) {
            return 'DIMM';
        }
        return $upper;
    }

    /** @param array<int, array<string, mixed>> $ramParts */
    public static function expectedRamFormFactor(?array $boardPart, array $ramParts): ?string
    {
        if ($boardPart) {
            $boardRamForm = self::ramFormFactor($boardPart['specs'] ?? []);
            if ($boardRamForm !== null) {
                return $boardRamForm;
            }
        }
        $found = [];
        foreach ($ramParts as $ram) {
            $form = self::ramFormFactor($ram['specs'] ?? []);
            if ($form !== null) {
                $found[$form] = true;
            }
        }
        if (count($found) === 1) {
            return (string) array_key_first($found);
        }
        if (count($found) > 1) {
            return null;
        }
        if ($boardPart) {
            $ff = strtoupper((string) (self::specSingleText($boardPart['specs'] ?? [], 'form_factor') ?? ''));
            if ($ff !== '' && in_array($ff, self::DESKTOP_BOARD_FORM_FACTORS, true)) {
                return 'DIMM';
            }
        }
        return null;
    }

    /**
     * Parse PCIe power connector specs for either 'gpu' or 'psu'.
     * Numeric counts require all 3 fields (16-pin, 8-pin, 6-pin) to be valid and complete;
     * generic numeric counts never imply 6+2-pin fallback. Incomplete numeric specs fall back
     * only to an independently complete textual spec; contradictory or invalid inputs return unknown.
     *
     * @return array{known: bool, 16pin: int, 8pin: int, 6pin: int, 6plus2: int, none: bool, label: string}
     */
    public static function parseConnectors(array $specs, string $role): array
    {
        $empty = ['known' => false, '16pin' => 0, '8pin' => 0, '6pin' => 0, '6plus2' => 0, 'none' => false, 'label' => ''];

        $prefix = $role === 'psu' ? 'psu_' : 'gpu_';
        $numericKeys = [$prefix . '16pin_count', $prefix . '8pin_count', $prefix . '6pin_count'];
        $parsedNums = [];
        $hasInvalidNumeric = false;
        foreach ($numericKeys as $nKey) {
            $rawNums = self::specValues($specs, $nKey);
            $parsed = self::specNonNegInt($specs, $nKey);
            if ($rawNums !== [] && $parsed === null) {
                $hasInvalidNumeric = true;
            }
            $parsedNums[$nKey] = $parsed;
        }
        if ($hasInvalidNumeric) {
            return $empty;
        }

        $c16 = $parsedNums[$prefix . '16pin_count'];
        $c8 = $parsedNums[$prefix . '8pin_count'];
        $c6 = $parsedNums[$prefix . '6pin_count'];
        if ($c16 !== null && $c8 !== null && $c6 !== null) {
            $none = ($c16 === 0 && $c8 === 0 && $c6 === 0);
            return [
                'known' => true,
                '16pin' => $c16,
                '8pin' => $c8,
                '6pin' => $c6,
                '6plus2' => 0,
                'none' => $none,
                'label' => self::formatConnectorSummary($c16, $c8, $c6, $none),
            ];
        }

        $keys = $role === 'psu'
            ? ['psu_power_connectors', 'psu_pcie_connectors', 'pcie_power_connectors', 'pcie_connectors', 'power_connectors', 'power_connector']
            : ['gpu_power_connector', 'gpu_power_connectors', 'pcie_power_connector', 'pcie_power_connectors', 'power_connector', 'power_connectors'];

        $resolved = null;
        foreach ($keys as $code) {
            $vals = self::specValues($specs, $code);
            if (!$vals) {
                continue;
            }
            $parsedText = self::parseTextualConnectors($vals, $empty);
            if (!$parsedText['known']) {
                return $empty;
            }
            if ($resolved !== null && self::connectorSignature($resolved) !== self::connectorSignature($parsedText)) {
                return $empty;
            }
            $resolved = $parsedText;
        }

        return $resolved ?? $empty;
    }

    /**
     * @param string[] $rawValues
     * @return array{known: bool, 16pin: int, 8pin: int, 6pin: int, 6plus2: int, none: bool, label: string}
     */
    private static function parseTextualConnectors(array $rawValues, array $empty): array
    {
        $counts = ['16pin' => 0, '8pin' => 0, '6pin' => 0, '6plus2' => 0];
        $explicitNone = false;
        $tokensFound = 0;

        foreach ($rawValues as $raw) {
            $norm = preg_replace('/6\s*\+\s*2\s*-?\s*pin/i', '6plus2pin', trim($raw)) ?? trim($raw);
            $norm = preg_replace('/6\s*\+\s*2\b/i', '6plus2pin', $norm) ?? $norm;
            $parts = preg_split('/\s*[,;+\/|]\s*/', $norm, -1, PREG_SPLIT_NO_EMPTY) ?: [];
            foreach ($parts as $part) {
                $p = strtolower(trim($part));
                if ($p === '') {
                    continue;
                }
                if (preg_match('/^(none|no|0|slot|pcie\s*slot|khong|không)$/i', $p) === 1) {
                    $explicitNone = true;
                    $tokensFound++;
                    continue;
                }
                if (preg_match('/^(?:([1-9]\d*)\s*[x×]\s*)?(12vhpwr|12v-?2x6|16\s*-?\s*pin)$/i', $p, $m) === 1) {
                    $counts['16pin'] += $m[1] !== '' ? (int) $m[1] : 1;
                    $tokensFound++;
                    continue;
                }
                if (preg_match('/^(?:([1-9]\d*)\s*[x×]\s*)?(6plus2pin)$/i', $p, $m) === 1) {
                    $qty = $m[1] !== '' ? (int) $m[1] : 1;
                    $counts['8pin'] += $qty;
                    $counts['6plus2'] += $qty;
                    $tokensFound++;
                    continue;
                }
                if (preg_match('/^(?:([1-9]\d*)\s*[x×]\s*)?(8\s*-?\s*pin)$/i', $p, $m) === 1) {
                    $counts['8pin'] += $m[1] !== '' ? (int) $m[1] : 1;
                    $tokensFound++;
                    continue;
                }
                if (preg_match('/^(?:([1-9]\d*)\s*[x×]\s*)?(6\s*-?\s*pin)$/i', $p, $m) === 1) {
                    $counts['6pin'] += $m[1] !== '' ? (int) $m[1] : 1;
                    $tokensFound++;
                    continue;
                }
                return $empty;
            }
        }

        $hasConnectors = $counts['16pin'] > 0 || $counts['8pin'] > 0 || $counts['6pin'] > 0;
        if ($tokensFound === 0 || ($explicitNone && $hasConnectors)) {
            return $empty;
        }
        $none = $explicitNone && !$hasConnectors;
        return [
            'known' => true,
            '16pin' => $counts['16pin'],
            '8pin' => $counts['8pin'],
            '6pin' => $counts['6pin'],
            '6plus2' => $counts['6plus2'],
            'none' => $none,
            'label' => self::formatConnectorSummary($counts['16pin'], $counts['8pin'], $counts['6pin'], $none),
        ];
    }

    private static function connectorSignature(array $conn): string
    {
        return implode(':', [
            (int) $conn['16pin'],
            (int) $conn['8pin'],
            (int) $conn['6pin'],
            (int) $conn['6plus2'],
            !empty($conn['none']) ? '1' : '0',
        ]);
    }

    public static function connectorsMatch(array $psuConn, array $gpuConn): bool
    {
        if (empty($gpuConn['known'])) {
            return false;
        }
        if (!empty($gpuConn['none'])) {
            return true;
        }
        if (empty($psuConn['known'])) {
            return false;
        }
        if ($psuConn['16pin'] < $gpuConn['16pin']) {
            return false;
        }
        if ($psuConn['8pin'] < $gpuConn['8pin']) {
            return false;
        }
        $unused6Plus2 = min($psuConn['6plus2'], max(0, $psuConn['8pin'] - $gpuConn['8pin']));
        return ($psuConn['6pin'] + $unused6Plus2) >= $gpuConn['6pin'];
    }

    /**
     * Parse explicitly comparable numeric EAV GPU tier rank (never inferred from model names).
     *
     * @return array{rank: int, label: string}|null
     */
    public static function parseGpuTier(array $specs): ?array
    {
        $rank = self::specPositiveInt($specs, 'gpu_tier_rank');
        if ($rank === null) {
            return null;
        }
        $model = self::specSingleText($specs, 'gpu_model');
        return [
            'rank' => $rank,
            'label' => $model !== null ? ($model . ' (Hạng ' . $rank . ')') : ('Hạng ' . $rank),
        ];
    }

    /**
     * Exact numeric EAV rank comparison between two verified GPU tier ranks.
     */
    public static function compareGpuTier(?array $old, ?array $cand): int
    {
        if (!$old || !$cand || !isset($old['rank'], $cand['rank'])) {
            return 0;
        }
        return max(0, (int) $cand['rank'] - (int) $old['rank']);
    }

    private static function specNonNegInt(array $specs, string $code): ?int
    {
        $val = self::specSingleText($specs, $code);
        if ($val === null || preg_match('/^\d+(?:\.0+)?$/D', $val) !== 1) {
            return null;
        }
        return (int) $val;
    }

    private static function formatConnectorSummary(int $n16, int $n8, int $n6, bool $none): string
    {
        if ($none) {
            return 'Không cần đầu nguồn phụ (khe PCIe)';
        }
        $parts = [];
        if ($n16 > 0) {
            $parts[] = $n16 . '× 16-pin';
        }
        if ($n8 > 0) {
            $parts[] = $n8 . '× 8-pin';
        }
        if ($n6 > 0) {
            $parts[] = $n6 . '× 6-pin';
        }
        return implode(' + ', $parts);
    }
}
