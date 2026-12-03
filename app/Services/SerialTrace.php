<?php
declare(strict_types=1);

namespace App\Services;

use App\Models\{SerialTraceModel, WarrantyModel};

/**
 * Read-only assembly of a product serial's full inventory, reservation, order, and 3-party warranty lifecycle.
 */
final class SerialTrace
{
    public const SERIAL_STATUSES = [
        'in_stock' => 'Trong kho',
        'reserved' => 'Đã giữ',
        'sold' => 'Đã bán',
        'warranty_processing' => 'Đang bảo hành',
        'quarantine' => 'Cách ly',
        'returned_to_supplier' => 'Đã trả NCC',
        'defective' => 'Lỗi',
    ];

    public const SERIAL_TONES = [
        'in_stock' => 'status-success',
        'reserved' => 'status-warning',
        'sold' => 'status-info',
        'warranty_processing' => 'status-warning',
        'quarantine' => 'status-danger',
        'returned_to_supplier' => 'status-neutral',
        'defective' => 'status-danger',
    ];

    public const RECEIPT_REASONS = [
        'supplier_import' => 'Nhập từ NCC',
        'order_sale' => 'Xuất bán',
        'customer_return' => 'Khách trả hàng',
        'warranty_return_supplier' => 'Trả bảo hành NCC',
        'warranty_receive_supplier' => 'Nhận bảo hành từ NCC',
        'warranty_replacement' => 'Đổi bảo hành',
        'damaged' => 'Hư hỏng',
        'adjustment' => 'Điều chỉnh kiểm kê',
    ];

    public const PAYMENT_STATUSES = [
        'unpaid' => 'Chưa thu tiền',
        'paid' => 'Đã thu tiền',
        'refunded' => 'Đã hoàn tiền',
    ];

    public static function validateQuery(mixed $raw): array
    {
        if (!is_string($raw)) {
            return ['ok' => false, 'reason' => 'invalid', 'code' => '', 'message' => 'Mã serial không hợp lệ.'];
        }
        if (!mb_check_encoding($raw, 'UTF-8')) {
            return ['ok' => false, 'reason' => 'invalid', 'code' => '', 'message' => 'Mã serial không hợp lệ (mã hóa UTF-8 không hợp lệ).'];
        }
        $code = trim($raw);
        if ($code === '') {
            return ['ok' => false, 'reason' => 'empty', 'code' => '', 'message' => 'Vui lòng nhập mã serial cần tra cứu vòng đời.'];
        }
        if (mb_strlen($code, 'UTF-8') > 100 || preg_match('/[\x00-\x1F\x7F]/u', $code) !== 0) {
            return ['ok' => false, 'reason' => 'invalid', 'code' => $code, 'message' => 'Mã serial không hợp lệ (tối đa 100 ký tự, không chứa ký tự điều khiển).'];
        }
        return ['ok' => true, 'reason' => '', 'code' => $code, 'message' => ''];
    }

    public static function trace(mixed $rawCode, string $viewerRole): array
    {
        $validation = self::validateQuery($rawCode);
        if (!$validation['ok']) {
            return $validation;
        }
        $code = $validation['code'];
        $target = SerialTraceModel::findTargetByCode($code);
        if (!$target) {
            return [
                'ok' => false,
                'reason' => 'not_found',
                'code' => $code,
                'message' => 'Không tìm thấy serial có mã “' . $code . '” trong hệ thống.',
            ];
        }

        [$serialsById, $claimsById] = self::collectReplacementGraph($target);
        $logsByClaim = WarrantyModel::logsForClaimIds(array_keys($claimsById));
        $movements = SerialTraceModel::receiptMovementsForSerialIds(array_keys($serialsById));
        $context = self::loadBatchContext($serialsById, $claimsById, $movements);
        $perms = self::permissions($viewerRole);
        $chain = self::buildChain($target, $serialsById, $claimsById, $logsByClaim);
        $events = self::buildEvents($serialsById, $claimsById, $logsByClaim, $movements, $context, $perms);
        $summary = self::buildSummary($target, $serialsById, $claimsById, $logsByClaim, $movements, $context, $perms);

        return [
            'ok' => true,
            'reason' => '',
            'code' => $target['serial_code'],
            'target' => $target,
            'summary' => $summary,
            'chain' => $chain,
            'events' => $events,
            'permissions' => $perms,
        ];
    }

    /**
     * Walks warranty replacement links in both directions with visited/dedup sets and never touches sibling serials.
     *
     * @return array{0: array<int, array>, 1: array<int, array>}
     */
    private static function collectReplacementGraph(array $target): array
    {
        $visitedSerials = [$target['id'] => true];
        $frontier = [$target['id']];
        $claimsById = [];
        while ($frontier) {
            $nextFrontier = [];
            foreach (SerialTraceModel::claimsConnectedToSerials($frontier) as $claim) {
                $claimsById[$claim['id']] = $claim;
                foreach ([$claim['serial_id'], $claim['replacement_serial_id']] as $sid) {
                    if ($sid !== null && !isset($visitedSerials[$sid])) {
                        $visitedSerials[$sid] = true;
                        $nextFrontier[] = $sid;
                    }
                }
            }
            $frontier = $nextFrontier;
        }
        $otherIds = array_values(array_diff(array_keys($visitedSerials), [$target['id']]));
        $serialsById = [$target['id'] => $target] + SerialTraceModel::serialsByIds($otherIds);
        ksort($claimsById);
        return [$serialsById, $claimsById];
    }

    private static function loadBatchContext(array $serialsById, array $claimsById, array $movements): array
    {
        $seenReceiptSerial = [];
        $loadedSaleItemIds = [];
        $orderItemIds = [];
        $componentIds = [];
        $orderIds = [];

        foreach ($movements as $m) {
            $seenReceiptSerial[$m['serial_id'] . ':' . $m['receipt_id']] = true;
            if ($m['reason'] === 'order_sale') {
                $loadedSaleItemIds[$m['receipt_item_id']] = true;
            }
            if ($m['order_id'] !== null) {
                $orderIds[] = $m['order_id'];
            }
            if ($m['order_item_id'] !== null) {
                $orderItemIds[] = $m['order_item_id'];
            }
            if ($m['order_item_component_id'] !== null) {
                $componentIds[] = $m['order_item_component_id'];
            }
        }

        $missingImportIds = [];
        $histories = [];
        foreach ($serialsById as $sid => $serial) {
            if (!isset($seenReceiptSerial[$sid . ':' . $serial['import_receipt_id']])) {
                $missingImportIds[] = $serial['import_receipt_id'];
            }
            if ($serial['order_item_id'] !== null) {
                $orderItemIds[] = $serial['order_item_id'];
            }
            if ($serial['order_item_component_id'] !== null) {
                $componentIds[] = $serial['order_item_component_id'];
            }
            $entries = self::parseReservationHistory($serial['reservation_history'] ?? null);
            $histories[$sid] = $entries;
            foreach ($entries as $entry) {
                if (!empty($entry['order_id'])) {
                    $orderIds[] = (int) $entry['order_id'];
                }
                if (!empty($entry['order_item_id'])) {
                    $orderItemIds[] = (int) $entry['order_item_id'];
                }
                if (!empty($entry['order_item_component_id'])) {
                    $componentIds[] = (int) $entry['order_item_component_id'];
                }
            }
        }

        $missingSaleItemIds = [];
        foreach ($claimsById as $claim) {
            $sriId = (int) $claim['sale_receipt_item_id'];
            if (!isset($loadedSaleItemIds[$sriId])) {
                $missingSaleItemIds[] = $sriId;
            }
        }

        $fallbackImports = SerialTraceModel::receiptsByIds($missingImportIds);
        $fallbackSaleItems = SerialTraceModel::saleReceiptItemsByIds($missingSaleItemIds);
        foreach ($fallbackSaleItems as $item) {
            if ($item['order_id'] !== null) {
                $orderIds[] = $item['order_id'];
            }
            if ($item['order_item_id'] !== null) {
                $orderItemIds[] = $item['order_item_id'];
            }
            if ($item['order_item_component_id'] !== null) {
                $componentIds[] = $item['order_item_component_id'];
            }
        }

        $orderItems = SerialTraceModel::orderItemsByIds($orderItemIds);
        $orderComps = SerialTraceModel::orderComponentsByIds($componentIds);
        foreach ($orderItems as $oi) {
            $orderIds[] = $oi['order_id'];
        }
        foreach ($orderComps as $oc) {
            $orderIds[] = $oc['order_id'];
        }
        $orders = SerialTraceModel::ordersByIds($orderIds);

        return compact('seenReceiptSerial', 'histories', 'fallbackImports', 'fallbackSaleItems', 'orderItems', 'orderComps', 'orders');
    }

    private static function parseReservationHistory(mixed $raw): array
    {
        if (is_string($raw) && $raw !== '') {
            $decoded = json_decode($raw, true);
            $raw = is_array($decoded) ? $decoded : [];
        }
        if (!is_array($raw)) {
            return [];
        }
        $out = [];
        foreach ($raw as $entry) {
            if (!is_array($entry)) {
                continue;
            }
            $kind = (string) ($entry['event'] ?? '');
            $orderId = isset($entry['order_id']) ? (int) $entry['order_id'] : 0;
            $at = isset($entry['at']) && is_string($entry['at']) ? trim($entry['at']) : '';
            if (!in_array($kind, ['reserved', 'released'], true) || $orderId <= 0 || $at === '') {
                continue;
            }
            $out[] = [
                'event' => $kind,
                'order_id' => $orderId,
                'order_item_id' => isset($entry['order_item_id']) && $entry['order_item_id'] !== null ? (int) $entry['order_item_id'] : null,
                'order_item_component_id' => isset($entry['order_item_component_id']) && $entry['order_item_component_id'] !== null ? (int) $entry['order_item_component_id'] : null,
                'at' => $at,
                'actor_id' => isset($entry['actor_id']) && $entry['actor_id'] !== null ? (int) $entry['actor_id'] : null,
            ];
        }
        return $out;
    }

    private static function permissions(string $viewerRole): array
    {
        return [
            'orders' => AdminAccess::canAccess($viewerRole, 'orders'),
            'inventory' => AdminAccess::canAccess($viewerRole, 'inventory'),
            'warranty' => AdminAccess::canAccess($viewerRole, 'warranty'),
        ];
    }

    private static function isClaimCompleted(array $claim, array $logs): bool
    {
        if ($claim['status'] === 'completed') {
            return true;
        }
        return in_array('completed', array_column($logs, 'new_status'), true);
    }

    private static function buildChain(array $target, array $serialsById, array $claimsById, array $logsByClaim): array
    {
        $forward = [];
        $backward = [];
        foreach ($claimsById as $claim) {
            if ($claim['serial_id'] === null || $claim['replacement_serial_id'] === null) {
                continue;
            }
            $forward[$claim['serial_id']] = $claim;
            $backward[$claim['replacement_serial_id']] = $claim;
        }

        $rootId = $target['id'];
        $seenBack = [$rootId => true];
        while (isset($backward[$rootId])) {
            $prevId = (int) $backward[$rootId]['serial_id'];
            if (isset($seenBack[$prevId]) || !isset($serialsById[$prevId])) {
                break;
            }
            $seenBack[$prevId] = true;
            $rootId = $prevId;
        }

        $orderedIds = [];
        $seenWalk = [];
        $curId = $rootId;
        while ($curId !== null && isset($serialsById[$curId]) && !isset($seenWalk[$curId])) {
            $seenWalk[$curId] = true;
            $orderedIds[] = $curId;
            $curId = isset($forward[$curId]) ? (int) $forward[$curId]['replacement_serial_id'] : null;
        }
        foreach (array_keys($serialsById) as $sid) {
            if (!isset($seenWalk[$sid])) {
                $orderedIds[] = $sid;
            }
        }

        $nodes = [];
        foreach ($orderedIds as $sid) {
            $s = $serialsById[$sid];
            $incoming = $backward[$sid] ?? null;
            $pending = $incoming !== null && !self::isClaimCompleted($incoming, $logsByClaim[$incoming['id']] ?? []);
            $nodes[] = [
                'serial_id' => $sid,
                'serial_code' => $s['serial_code'],
                'sku' => $s['sku'],
                'status' => $s['status'],
                'status_label' => self::SERIAL_STATUSES[$s['status']] ?? $s['status'],
                'status_tone' => self::SERIAL_TONES[$s['status']] ?? 'status-neutral',
                'is_target' => $sid === $target['id'],
                'warranty_start_date' => $s['warranty_start_date'],
                'warranty_end_date' => $s['warranty_end_date'],
                'via_claim_code' => $incoming['claim_code'] ?? null,
                'pending_handover' => $pending,
                'trace_url' => self::serialTraceUrl($s['serial_code']),
            ];
        }
        return $nodes;
    }

    private static function buildEvents(
        array $serialsById,
        array $claimsById,
        array $logsByClaim,
        array $movements,
        array $context,
        array $perms
    ): array {
        $events = [];
        $replacementClaimBySerial = [];
        foreach ($claimsById as $claim) {
            if ($claim['replacement_serial_id'] !== null) {
                $replacementClaimBySerial[$claim['replacement_serial_id']] = (int) $claim['id'];
            }
        }

        $coveredSaleReceipts = [];
        $onlineSaleChecks = [];
        $maxTsBySerial = [];
        $importDateBySerial = [];

        foreach ($movements as $m) {
            $sid = $m['serial_id'];
            $maxTsBySerial[$sid] = max($maxTsBySerial[$sid] ?? '', (string) $m['receipt_date']);
            if ($m['receipt_id'] === $serialsById[$sid]['import_receipt_id'] || in_array($m['reason'], ['supplier_import', 'warranty_replacement'], true)) {
                $importDateBySerial[$sid] = (string) $m['receipt_date'];
            }
            $events[] = self::eventFromMovement($m, $serialsById[$sid], $replacementClaimBySerial, $context, $perms);
            if ($m['reason'] === 'order_sale') {
                $coveredSaleReceipts[$m['receipt_id']] = true;
                $order = $m['order_id'] !== null ? ($context['orders'][$m['order_id']] ?? null) : null;
                if ($order && $order['order_channel'] === 'online') {
                    $onlineSaleChecks[] = ['serial_id' => $sid, 'order_id' => $order['id'], 'sale_ts' => (string) $m['receipt_date']];
                }
            }
        }

        foreach ($serialsById as $sid => $serial) {
            $impId = $serial['import_receipt_id'];
            if (!isset($context['seenReceiptSerial'][$sid . ':' . $impId]) && isset($context['fallbackImports'][$impId])) {
                $r = $context['fallbackImports'][$impId];
                $maxTsBySerial[$sid] = max($maxTsBySerial[$sid] ?? '', (string) $r['receipt_date']);
                $importDateBySerial[$sid] = (string) $r['receipt_date'];
                $events[] = self::eventFromFallbackImport($r, $serial, $replacementClaimBySerial, $perms);
            }
        }

        $coveredFallbackSaleReceipts = [];
        foreach ($claimsById as $claim) {
            $sriId = (int) $claim['sale_receipt_item_id'];
            $sri = $context['fallbackSaleItems'][$sriId] ?? null;
            if (!$sri || $sri['reason'] !== 'order_sale' || isset($coveredSaleReceipts[$sri['receipt_id']]) || isset($coveredFallbackSaleReceipts[$sri['receipt_id']])) {
                continue;
            }
            $coveredFallbackSaleReceipts[$sri['receipt_id']] = true;
            $origSid = $claim['serial_id'] ?? $claim['replacement_serial_id'];
            $origSerial = $origSid !== null ? ($serialsById[$origSid] ?? null) : null;
            if ($origSerial) {
                $events[] = self::eventFromFallbackSale($sri, $origSerial, $context, $perms);
                $order = $sri['order_id'] !== null ? ($context['orders'][$sri['order_id']] ?? null) : null;
                if ($order && $order['order_channel'] === 'online') {
                    $onlineSaleChecks[] = ['serial_id' => $origSerial['id'], 'order_id' => $order['id'], 'sale_ts' => (string) $sri['receipt_date']];
                }
            }
        }

        $recordedReserve = [];
        foreach ($context['histories'] as $sid => $entries) {
            $serial = $serialsById[$sid];
            foreach ($entries as $idx => $entry) {
                if ($entry['event'] === 'reserved') {
                    $recordedReserve[$sid . ':' . $entry['order_id']] = true;
                }
                $maxTsBySerial[$sid] = max($maxTsBySerial[$sid] ?? '', $entry['at']);
                $events[] = self::eventFromReservation($serial, $entry, $idx, $context, $perms);
            }
        }

        foreach ($onlineSaleChecks as $check) {
            $key = $check['serial_id'] . ':' . $check['order_id'];
            if (empty($recordedReserve[$key])) {
                $recordedReserve[$key] = true;
                $events[] = self::eventMissingOnlineHold(
                    $serialsById[$check['serial_id']],
                    $context['orders'][$check['order_id']],
                    $check['sale_ts'],
                    false,
                    $perms
                );
            }
        }

        foreach ($serialsById as $sid => $serial) {
            if ($serial['status'] !== 'reserved') {
                continue;
            }
            $currentOrder = self::resolveCurrentOrder($serial, $context);
            if ($currentOrder && empty($recordedReserve[$sid . ':' . $currentOrder['id']])) {
                $events[] = self::eventMissingOnlineHold(
                    $serial,
                    $currentOrder,
                    $maxTsBySerial[$sid] ?? '0000-00-00 00:00:00',
                    true,
                    $perms
                );
            }
        }

        foreach ($claimsById as $claim) {
            $logs = $logsByClaim[$claim['id']] ?? [];
            array_push($events, ...self::eventsFromClaim($claim, $logs, $serialsById, $importDateBySerial, $perms));
        }

        usort($events, static function (array $a, array $b): int {
            return strcmp((string) $a['sort_ts'], (string) $b['sort_ts'])
                ?: ((int) $a['claim_order'] <=> (int) $b['claim_order'])
                ?: ((int) $a['phase_rank'] <=> (int) $b['phase_rank'])
                ?: ((int) $a['primary_id'] <=> (int) $b['primary_id'])
                ?: ((int) $a['secondary_id'] <=> (int) $b['secondary_id']);
        });

        return $events;
    }

    private static function eventFromMovement(array $m, array $serial, array $replacementClaimBySerial, array $context, array $perms): array
    {
        $reason = $m['reason'];
        $isRepImport = $reason === 'warranty_replacement';
        $isReturn = $reason === 'customer_return';
        $order = $m['order_id'] !== null ? ($context['orders'][$m['order_id']] ?? null) : null;
        $lineLabel = self::lineContextLabel($m['order_item_id'], $m['order_item_component_id'], $context);
        $meta = [];
        if ($m['supplier_name']) {
            $meta[] = 'NCC: ' . $m['supplier_name'];
        }
        if ($order) {
            $channel = $order['order_channel'] === 'offline_pos' ? 'POS tại quầy' : 'Online';
            $ordState = !empty($order['returned_at']) ? 'Đã trả hàng' : (AccountOrders::STATUS[$order['order_status']] ?? $order['order_status']);
            $meta[] = 'Đơn ' . $order['order_code'] . ' (' . $channel . ' · ' . $ordState . ')';
        }
        if ($lineLabel !== '') {
            $meta[] = $lineLabel;
        }
        if ($reason === 'order_sale' && $serial['warranty_start_date'] && $serial['warranty_end_date']) {
            $meta[] = 'Hạn BH: ' . format_date($serial['warranty_start_date']) . ' → ' . format_date($serial['warranty_end_date']);
        }
        if ($isReturn) {
            $meta[] = 'Serial chuyển trạng thái Cách ly để kiểm tra';
        }
        if (!empty($m['receipt_note'])) {
            $meta[] = (string) $m['receipt_note'];
        }

        $links = [];
        if ($perms['inventory']) {
            $links[] = ['label' => 'Phiếu ' . $m['receipt_code'] . ' ›', 'url' => self::receiptUrl($m['receipt_code'], $m['receipt_id'])];
        }
        if ($order && $perms['orders']) {
            $links[] = ['label' => 'Đơn ' . $order['order_code'] . ' ›', 'url' => self::orderUrl($order['order_code'])];
            if (in_array($reason, ['order_sale', 'customer_return'], true)) {
                $links[] = ['label' => 'Hóa đơn ›', 'url' => self::invoiceUrl($order['order_code'])];
            }
        }

        return [
            'sort_ts' => (string) $m['receipt_date'],
            'timestamp' => (string) $m['receipt_date'],
            'timestamp_label' => self::formatTs((string) $m['receipt_date']),
            'claim_order' => $isRepImport ? ($replacementClaimBySerial[$serial['id']] ?? 0) : ($isReturn ? 1000000000 : 0),
            'phase_rank' => match ($reason) {
                'supplier_import' => 10,
                'warranty_replacement' => 20,
                'order_sale' => 30,
                'customer_return' => 40,
                default => 50,
            },
            'primary_id' => $m['receipt_id'],
            'secondary_id' => $m['receipt_item_id'],
            'serial_code' => $serial['serial_code'],
            'badge' => self::RECEIPT_REASONS[$reason] ?? $reason,
            'tone' => match ($reason) {
                'supplier_import', 'warranty_replacement' => 'status-success',
                'order_sale' => 'status-info',
                'customer_return', 'damaged' => 'status-danger',
                default => 'status-neutral',
            },
            'title' => (self::RECEIPT_REASONS[$reason] ?? $reason) . ' · ' . $m['receipt_code'],
            'meta' => $meta,
            'links' => $links,
        ];
    }

    private static function eventFromFallbackImport(array $receipt, array $serial, array $replacementClaimBySerial, array $perms): array
    {
        $reason = $receipt['reason'];
        $isRepImport = $reason === 'warranty_replacement';
        $supplier = $receipt['supplier_name'] ?: $serial['supplier_name'];
        $meta = array_values(array_filter([
            $supplier ? 'NCC: ' . $supplier : null,
            'Ghi nhận theo nguồn nhập của serial (chưa có dòng nối phiếu)',
            !empty($receipt['receipt_note']) ? (string) $receipt['receipt_note'] : null,
        ]));
        $links = $perms['inventory'] ? [['label' => 'Phiếu ' . $receipt['receipt_code'] . ' ›', 'url' => self::receiptUrl($receipt['receipt_code'], $receipt['id'])]] : [];
        return [
            'sort_ts' => (string) $receipt['receipt_date'],
            'timestamp' => (string) $receipt['receipt_date'],
            'timestamp_label' => self::formatTs((string) $receipt['receipt_date']),
            'claim_order' => $isRepImport ? ($replacementClaimBySerial[$serial['id']] ?? 0) : 0,
            'phase_rank' => $isRepImport ? 20 : 10,
            'primary_id' => $receipt['id'],
            'secondary_id' => $serial['id'],
            'serial_code' => $serial['serial_code'],
            'badge' => self::RECEIPT_REASONS[$reason] ?? $reason,
            'tone' => 'status-success',
            'title' => (self::RECEIPT_REASONS[$reason] ?? $reason) . ' · ' . $receipt['receipt_code'],
            'meta' => $meta,
            'links' => $links,
        ];
    }

    private static function eventFromFallbackSale(array $sri, array $serial, array $context, array $perms): array
    {
        $order = $sri['order_id'] !== null ? ($context['orders'][$sri['order_id']] ?? null) : null;
        $meta = [];
        if ($order) {
            $channel = $order['order_channel'] === 'offline_pos' ? 'POS tại quầy' : 'Online';
            $meta[] = 'Đơn ' . $order['order_code'] . ' (' . $channel . ')';
        }
        $lineLabel = self::lineContextLabel($sri['order_item_id'], $sri['order_item_component_id'], $context);
        if ($lineLabel !== '') {
            $meta[] = $lineLabel;
        }
        if ($serial['warranty_start_date'] && $serial['warranty_end_date']) {
            $meta[] = 'Hạn BH: ' . format_date($serial['warranty_start_date']) . ' → ' . format_date($serial['warranty_end_date']);
        }
        $links = [];
        if ($perms['inventory']) {
            $links[] = ['label' => 'Phiếu ' . $sri['receipt_code'] . ' ›', 'url' => self::receiptUrl($sri['receipt_code'], $sri['receipt_id'])];
        }
        if ($order && $perms['orders']) {
            $links[] = ['label' => 'Đơn ' . $order['order_code'] . ' ›', 'url' => self::orderUrl($order['order_code'])];
            $links[] = ['label' => 'Hóa đơn ›', 'url' => self::invoiceUrl($order['order_code'])];
        }
        return [
            'sort_ts' => (string) $sri['receipt_date'],
            'timestamp' => (string) $sri['receipt_date'],
            'timestamp_label' => self::formatTs((string) $sri['receipt_date']),
            'claim_order' => 0,
            'phase_rank' => 30,
            'primary_id' => $sri['receipt_id'],
            'secondary_id' => $sri['receipt_item_id'],
            'serial_code' => $serial['serial_code'],
            'badge' => 'Xuất bán',
            'tone' => 'status-info',
            'title' => 'Xuất bán (gốc) · ' . $sri['receipt_code'],
            'meta' => $meta,
            'links' => $links,
        ];
    }

    private static function eventFromReservation(array $serial, array $entry, int $index, array $context, array $perms): array
    {
        $order = $context['orders'][$entry['order_id']] ?? null;
        $isHold = $entry['event'] === 'reserved';
        $lineLabel = self::lineContextLabel($entry['order_item_id'], $entry['order_item_component_id'], $context);
        $meta = [];
        if ($order) {
            $ordState = !empty($order['returned_at']) ? 'Đã trả hàng' : (AccountOrders::STATUS[$order['order_status']] ?? $order['order_status']);
            $meta[] = 'Đơn ' . $order['order_code'] . ' (Online · ' . $ordState . ')';
        } else {
            $meta[] = 'Đơn #' . $entry['order_id'];
        }
        if ($lineLabel !== '') {
            $meta[] = $lineLabel;
        }
        $links = [];
        if ($order && $perms['orders']) {
            $links[] = ['label' => 'Đơn ' . $order['order_code'] . ' ›', 'url' => self::orderUrl($order['order_code'])];
        }
        return [
            'sort_ts' => $entry['at'],
            'timestamp' => $entry['at'],
            'timestamp_label' => self::formatTs($entry['at']),
            'claim_order' => 0,
            'phase_rank' => 20,
            'primary_id' => $serial['id'],
            'secondary_id' => $index,
            'serial_code' => $serial['serial_code'],
            'badge' => $isHold ? 'Giữ hàng' : 'Giải phóng',
            'tone' => $isHold ? 'status-warning' : 'status-neutral',
            'title' => ($isHold ? 'Giữ hàng cho đơn' : 'Giải phóng giữ hàng') . ($order ? ' · ' . $order['order_code'] : ''),
            'meta' => $meta,
            'links' => $links,
        ];
    }

    private static function eventMissingOnlineHold(array $serial, array $order, string $anchorTs, bool $currentlyReserved, array $perms): array
    {
        $ordState = AccountOrders::STATUS[$order['order_status']] ?? $order['order_status'];
        $links = $perms['orders'] ? [
            ['label' => 'Đơn ' . $order['order_code'] . ' ›', 'url' => self::orderUrl($order['order_code'])],
        ] : [];
        return [
            'sort_ts' => $anchorTs,
            'timestamp' => null,
            'timestamp_label' => 'Chưa ghi nhận thời điểm giữ hàng',
            'claim_order' => 0,
            'phase_rank' => 25,
            'primary_id' => $serial['id'],
            'secondary_id' => $order['id'],
            'serial_code' => $serial['serial_code'],
            'badge' => $currentlyReserved ? 'Đang giữ hàng' : 'Giữ hàng (dữ liệu cũ)',
            'tone' => $currentlyReserved ? 'status-warning' : 'status-neutral',
            'title' => 'Chưa ghi nhận thời điểm giữ hàng · ' . $order['order_code'],
            'meta' => [
                'Đơn Online ' . $order['order_code'] . ' (' . $ordState . ')',
                $currentlyReserved
                    ? 'Serial hiện đang giữ cho đơn này (dữ liệu tạo trước khi ghi nhận lịch sử giữ hàng).'
                    : 'Đơn Online đã qua bước giữ hàng trước khi xuất kho (dữ liệu cũ chưa có lịch sử giữ hàng).',
            ],
            'links' => $links,
        ];
    }

    private static function eventsFromClaim(array $claim, array $logs, array $serialsById, array $importDateBySerial, array $perms): array
    {
        $events = [];
        $orig = $claim['serial_id'] !== null ? ($serialsById[$claim['serial_id']] ?? null) : null;
        $rep = $claim['replacement_serial_id'] !== null ? ($serialsById[$claim['replacement_serial_id']] ?? null) : null;
        $completed = self::isClaimCompleted($claim, $logs);
        $hasCompletedLog = in_array('completed', array_column($logs, 'new_status'), true);
        $links = [];
        if ($perms['warranty']) {
            $links[] = ['label' => 'Phiếu BH ' . $claim['claim_code'] . ' ›', 'url' => self::warrantyUrl($claim['claim_code'], $claim['id'])];
        }
        $repImportDate = $rep ? ($importDateBySerial[$rep['id']] ?? '') : '';

        foreach ($logs as $log) {
            $status = $log['new_status'];
            $meta = array_values(array_filter([
                $log['note'] ? (string) $log['note'] : null,
                $status === 'sent_to_supplier' ? 'NCC tiếp nhận: ' . $claim['supplier_name'] : null,
                ($status === 'supplier_returned' && $rep) ? 'Serial đổi mới ghi nhận: ' . $rep['serial_code'] . ($completed ? '' : ' (chờ bàn giao)') : null,
            ]));
            $evLinks = $links;
            $eventSerialLabel = $orig['serial_code'] ?? ($rep['serial_code'] ?? '');
            if ($status === 'completed' && $rep && $completed) {
                $start = $rep['warranty_start_date'] ?: ($orig['warranty_start_date'] ?? null);
                $end = $rep['warranty_end_date'] ?: ($orig['warranty_end_date'] ?? null);
                $meta[] = 'Đổi mới: ' . ($orig['serial_code'] ?? '') . ' (Đã trả NCC) → ' . $rep['serial_code'] . ' (Đã bán)';
                $meta[] = 'Kế thừa hạn bảo hành: ' . format_date($start) . ' → ' . format_date($end);
                $evLinks[] = ['label' => 'Xem ' . $rep['serial_code'] . ' ›', 'url' => self::serialTraceUrl($rep['serial_code'])];
                if ($orig && $rep) {
                    $eventSerialLabel = $orig['serial_code'] . ' → ' . $rep['serial_code'];
                }
            } elseif ($status === 'completed' && !$rep) {
                $meta[] = 'Hoàn tất sửa chữa · Trả lại đúng serial ban đầu';
            }

            $events[] = [
                'sort_ts' => (string) $log['created_at'],
                'timestamp' => (string) $log['created_at'],
                'timestamp_label' => self::formatTs((string) $log['created_at']),
                'claim_order' => (int) $claim['id'],
                'phase_rank' => in_array($status, ['ready_for_pickup', 'completed'], true) ? 30 : 10,
                'primary_id' => (int) $claim['id'],
                'secondary_id' => (int) $log['id'],
                'serial_code' => $eventSerialLabel,
                'badge' => 'Bảo hành',
                'tone' => match ($status) {
                    'completed' => 'status-success',
                    'rejected' => 'status-danger',
                    'submitted', 'supplier_processing' => 'status-warning',
                    default => 'status-info',
                },
                'title' => $claim['claim_code'] . ' · ' . (AccountOrders::CLAIM_STATUS[$status] ?? $status),
                'meta' => $meta,
                'links' => $evLinks,
            ];
        }

        if (!$logs) {
            $meta = array_values(array_filter([
                $claim['issue_description'] ? (string) $claim['issue_description'] : null,
                $claim['supplier_note'] ? 'Phản hồi NCC: ' . $claim['supplier_note'] : null,
            ]));
            if ($completed && $rep) {
                $start = $rep['warranty_start_date'] ?: ($orig['warranty_start_date'] ?? null);
                $end = $rep['warranty_end_date'] ?: ($orig['warranty_end_date'] ?? null);
                $meta[] = 'Đổi mới: ' . ($orig['serial_code'] ?? '') . ' → ' . $rep['serial_code'];
                $meta[] = 'Kế thừa hạn bảo hành: ' . format_date($start) . ' → ' . format_date($end);
            }
            $events[] = [
                'sort_ts' => (string) $claim['created_at'],
                'timestamp' => (string) $claim['created_at'],
                'timestamp_label' => self::formatTs((string) $claim['created_at']),
                'claim_order' => (int) $claim['id'],
                'phase_rank' => 10,
                'primary_id' => (int) $claim['id'],
                'secondary_id' => 0,
                'serial_code' => $orig['serial_code'] ?? '',
                'badge' => 'Bảo hành',
                'tone' => $completed ? 'status-success' : 'status-info',
                'title' => $claim['claim_code'] . ' · ' . (AccountOrders::CLAIM_STATUS[$claim['status']] ?? $claim['status']),
                'meta' => $meta,
                'links' => $links,
            ];
        } elseif ($completed && !$hasCompletedLog) {
            $meta = ['Hoàn tất sửa chữa · Trả lại đúng serial ban đầu'];
            $evLinks = $links;
            if ($rep) {
                $start = $rep['warranty_start_date'] ?: ($orig['warranty_start_date'] ?? null);
                $end = $rep['warranty_end_date'] ?: ($orig['warranty_end_date'] ?? null);
                $meta = [
                    'Đổi mới: ' . ($orig['serial_code'] ?? '') . ' (Đã trả NCC) → ' . $rep['serial_code'] . ' (Đã bán)',
                    'Kế thừa hạn bảo hành: ' . format_date($start) . ' → ' . format_date($end),
                ];
                $evLinks[] = ['label' => 'Xem ' . $rep['serial_code'] . ' ›', 'url' => self::serialTraceUrl($rep['serial_code'])];
            }
            $events[] = [
                'sort_ts' => (string) $claim['updated_at'],
                'timestamp' => (string) $claim['updated_at'],
                'timestamp_label' => self::formatTs((string) $claim['updated_at']),
                'claim_order' => (int) $claim['id'],
                'phase_rank' => 30,
                'primary_id' => (int) $claim['id'],
                'secondary_id' => 0,
                'serial_code' => $orig['serial_code'] ?? '',
                'badge' => 'Bảo hành',
                'tone' => 'status-success',
                'title' => $claim['claim_code'] . ' · Hoàn tất',
                'meta' => $meta,
                'links' => $evLinks,
            ];
        }

        if ($rep && !$completed) {
            $lastLogTs = $logs ? (string) $logs[array_key_last($logs)]['created_at'] : (string) $claim['updated_at'];
            $anchor = max($lastLogTs, $repImportDate);
            $events[] = [
                'sort_ts' => $anchor,
                'timestamp' => null,
                'timestamp_label' => 'Chờ bàn giao',
                'claim_order' => (int) $claim['id'],
                'phase_rank' => 40,
                'primary_id' => (int) $claim['id'],
                'secondary_id' => $rep['id'],
                'serial_code' => $rep['serial_code'],
                'badge' => 'Chờ bàn giao',
                'tone' => 'status-warning',
                'title' => $claim['claim_code'] . ' · Đổi mới đang chờ bàn giao',
                'meta' => [
                    'Serial gốc ' . ($orig['serial_code'] ?? '') . ' → Serial thay thế ' . $rep['serial_code'] . ' (' . (self::SERIAL_STATUSES[$rep['status']] ?? $rep['status']) . ')',
                    'Chưa hoàn tất bàn giao cho khách, chưa kích hoạt kế thừa hạn bảo hành trên ' . $rep['serial_code'] . '.',
                ],
                'links' => array_merge($links, [['label' => 'Xem ' . $rep['serial_code'] . ' ›', 'url' => self::serialTraceUrl($rep['serial_code'])]]),
            ];
        }

        return $events;
    }

    private static function buildSummary(
        array $target,
        array $serialsById,
        array $claimsById,
        array $logsByClaim,
        array $movements,
        array $context,
        array $perms
    ): array {
        $importReceipt = null;
        $saleReceipt = null;
        $returnReceipt = null;

        foreach ($movements as $m) {
            if ($m['serial_id'] === $target['id'] && $m['receipt_id'] === $target['import_receipt_id']) {
                $importReceipt = ['id' => $m['receipt_id'], 'receipt_code' => $m['receipt_code'], 'reason' => $m['reason'], 'receipt_date' => $m['receipt_date']];
            }
            if ($m['reason'] === 'order_sale' && !$saleReceipt) {
                $saleReceipt = ['id' => $m['receipt_id'], 'receipt_code' => $m['receipt_code'], 'receipt_date' => $m['receipt_date'], 'order_id' => $m['order_id'], 'serial_code' => $serialsById[$m['serial_id']]['serial_code']];
            }
            if ($m['reason'] === 'customer_return' && !$returnReceipt) {
                $returnReceipt = ['id' => $m['receipt_id'], 'receipt_code' => $m['receipt_code'], 'receipt_date' => $m['receipt_date'], 'serial_code' => $serialsById[$m['serial_id']]['serial_code']];
            }
        }
        if (!$importReceipt && isset($context['fallbackImports'][$target['import_receipt_id']])) {
            $r = $context['fallbackImports'][$target['import_receipt_id']];
            $importReceipt = ['id' => $r['id'], 'receipt_code' => $r['receipt_code'], 'reason' => $r['reason'], 'receipt_date' => $r['receipt_date']];
        }
        if (!$saleReceipt) {
            foreach ($claimsById as $claim) {
                $sri = $context['fallbackSaleItems'][$claim['sale_receipt_item_id']] ?? null;
                if ($sri && $sri['reason'] === 'order_sale') {
                    $saleReceipt = ['id' => $sri['receipt_id'], 'receipt_code' => $sri['receipt_code'], 'receipt_date' => $sri['receipt_date'], 'order_id' => $sri['order_id'], 'serial_code' => $serialsById[$claim['serial_id']]['serial_code'] ?? ''];
                    break;
                }
            }
        }

        $directOrder = self::resolveCurrentOrder($target, $context);
        $isLineageOrder = false;
        $order = $directOrder;
        if (!$order && $saleReceipt && !empty($saleReceipt['order_id'])) {
            $order = $context['orders'][$saleReceipt['order_id']] ?? null;
            $isLineageOrder = $order !== null;
        }
        $lineLabel = self::lineContextLabel($target['order_item_id'], $target['order_item_component_id'], $context);
        $pendingTarget = false;
        foreach ($claimsById as $c) {
            if ($c['replacement_serial_id'] === $target['id'] && !self::isClaimCompleted($c, $logsByClaim[$c['id']] ?? [])) {
                $pendingTarget = true;
                break;
            }
        }
        $missingHold = ($target['status'] === 'reserved' && $order && empty(array_filter(
            $context['histories'][$target['id']] ?? [],
            static fn ($e) => $e['event'] === 'reserved' && $e['order_id'] === $order['id']
        ))) || ($order && $order['order_channel'] === 'online' && $saleReceipt && $saleReceipt['serial_code'] === $target['serial_code'] && empty(array_filter(
            $context['histories'][$target['id']] ?? [],
            static fn ($e) => $e['event'] === 'reserved' && $e['order_id'] === $order['id']
        )));

        $claimsSummary = [];
        foreach ($claimsById as $claim) {
            $logs = $logsByClaim[$claim['id']] ?? [];
            $completed = self::isClaimCompleted($claim, $logs);
            $repCode = $claim['replacement_serial_id'] !== null ? ($serialsById[$claim['replacement_serial_id']]['serial_code'] ?? null) : null;
            $origCode = $claim['serial_id'] !== null ? ($serialsById[$claim['serial_id']]['serial_code'] ?? null) : null;
            $claimsSummary[] = [
                'id' => $claim['id'],
                'claim_code' => $claim['claim_code'],
                'status' => $claim['status'],
                'status_label' => AccountOrders::CLAIM_STATUS[$claim['status']] ?? $claim['status'],
                'orig_serial_code' => $origCode,
                'rep_serial_code' => $repCode,
                'pending_handover' => $repCode !== null && !$completed,
                'completed' => $completed,
                'supplier_name' => $claim['supplier_name'],
                'url' => $perms['warranty'] ? self::warrantyUrl($claim['claim_code'], $claim['id']) : null,
            ];
        }

        $hasSaleInvoice = $order !== null
            && $saleReceipt !== null
            && !empty($saleReceipt['order_id'])
            && (int) $saleReceipt['order_id'] === (int) $order['id'];

        return [
            'status_label' => self::SERIAL_STATUSES[$target['status']] ?? $target['status'],
            'status_tone' => self::SERIAL_TONES[$target['status']] ?? 'status-neutral',
            'import_receipt' => $importReceipt ? ($importReceipt + ['reason_label' => self::RECEIPT_REASONS[$importReceipt['reason']] ?? $importReceipt['reason'], 'url' => $perms['inventory'] ? self::receiptUrl($importReceipt['receipt_code'], $importReceipt['id']) : null]) : null,
            'sale_receipt' => $saleReceipt ? ($saleReceipt + ['url' => $perms['inventory'] ? self::receiptUrl($saleReceipt['receipt_code'], $saleReceipt['id']) : null]) : null,
            'return_receipt' => $returnReceipt ? ($returnReceipt + ['url' => $perms['inventory'] ? self::receiptUrl($returnReceipt['receipt_code'], $returnReceipt['id']) : null]) : null,
            'order' => $order ? ($order + [
                'is_lineage_order' => $isLineageOrder,
                'channel_label' => $order['order_channel'] === 'offline_pos' ? 'POS tại quầy' : 'Online',
                'status_label' => !empty($order['returned_at']) ? 'Đã trả hàng' : (AccountOrders::STATUS[$order['order_status']] ?? $order['order_status']),
                'payment_label' => self::PAYMENT_STATUSES[$order['payment_status']] ?? $order['payment_status'],
                'order_url' => $perms['orders'] ? self::orderUrl($order['order_code']) : null,
                'invoice_url' => ($perms['orders'] && $hasSaleInvoice) ? self::invoiceUrl($order['order_code']) : null,
            ]) : null,
            'line_label' => $lineLabel,
            'pending_target' => $pendingTarget,
            'missing_hold_history' => $missingHold,
            'claims' => $claimsSummary,
        ];
    }

    private static function resolveCurrentOrder(array $serial, array $context): ?array
    {
        if ($serial['order_item_component_id'] !== null) {
            $comp = $context['orderComps'][$serial['order_item_component_id']] ?? null;
            if ($comp) {
                return $context['orders'][$comp['order_id']] ?? null;
            }
        }
        if ($serial['order_item_id'] !== null) {
            $item = $context['orderItems'][$serial['order_item_id']] ?? null;
            if ($item) {
                return $context['orders'][$item['order_id']] ?? null;
            }
        }
        return null;
    }

    private static function lineContextLabel(?int $orderItemId, ?int $componentId, array $context): string
    {
        if ($componentId !== null && isset($context['orderComps'][$componentId])) {
            $c = $context['orderComps'][$componentId];
            return 'Thành phần PC ' . $c['parent_sku'] . ' (' . $c['sku_snapshot'] . ')';
        }
        if ($orderItemId !== null && isset($context['orderItems'][$orderItemId])) {
            $oi = $context['orderItems'][$orderItemId];
            return 'Dòng đơn: ' . $oi['sku_snapshot'];
        }
        return '';
    }

    private static function formatTs(string $ts): string
    {
        $parsed = strtotime($ts);
        return $parsed === false ? $ts : date('d/m/Y · H:i:s', $parsed);
    }

    private static function serialTraceUrl(string $serialCode): string
    {
        return url('admin/inventory.php?' . http_build_query(['tab' => 'serials', 'serial' => $serialCode]) . '#serial-trace');
    }

    private static function receiptUrl(string $receiptCode, int $receiptId): string
    {
        return url('admin/inventory.php?' . http_build_query(['tab' => 'receipts', 'receipt' => $receiptCode]) . '#receipt-' . $receiptId);
    }

    private static function orderUrl(string $orderCode): string
    {
        return url('admin/orders.php?' . http_build_query(['selected' => $orderCode]) . '#order-panel');
    }

    private static function invoiceUrl(string $orderCode): string
    {
        return url('invoice.php?' . http_build_query(['view' => 'admin', 'from' => 'orders', 'code' => $orderCode]));
    }

    private static function warrantyUrl(string $claimCode, int $claimId): string
    {
        return url('admin/warranty.php?' . http_build_query(['q' => $claimCode, 'id' => $claimId]) . '#claim-detail');
    }
}
