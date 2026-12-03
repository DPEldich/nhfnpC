<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

final class WarrantyModel
{
    public static function all(): array
    {
        return array_map(self::normalize(...), Database::fetchAll('SELECT * FROM warranty_claims ORDER BY id ASC'));
    }

    public static function browseForStaff(?string $status = null, int $limit = 200): array
    {
        return self::browseForStaffPaginated($status, '', 1, $limit)['rows'];
    }

    public static function browseForStaffPaginated(
        ?string $status = null,
        string $claimCode = '',
        int $page = 1,
        int $perPage = 25,
        bool $staleOnly = false,
        ?int $staleDays = null
    ): array {
        $perPage = max(1, min(500, $perPage));
        $page = max(1, $page);
        $where = [];
        $params = [];
        if ($status !== null && $status !== '') {
            $where[] = 'status = ?';
            $params[] = $status;
        }
        if ($claimCode !== '') {
            $where[] = 'claim_code = ?';
            $params[] = $claimCode;
        }
        if ($staleOnly) {
            $days = max(1, $staleDays ?? (int) (app_config('ops_queues', [])['stale_warranty_days'] ?? 7));
            $where[] = "status NOT IN ('completed', 'rejected')";
            $where[] = 'updated_at <= TIMESTAMPADD(DAY, ?, NOW())';
            $params[] = -$days;
        }
        $whereSql = $where ? ('WHERE ' . implode(' AND ', $where)) : '';
        $total = (int) Database::fetchValue("SELECT COUNT(*) FROM warranty_claims {$whereSql}", $params);
        $totalPages = max(1, (int) ceil($total / $perPage));
        $page = min($page, $totalPages);
        $offset = ($page - 1) * $perPage;
        $orderBy = $staleOnly ? 'ORDER BY updated_at ASC, id ASC' : 'ORDER BY id DESC';
        $rows = $total === 0 ? [] : Database::fetchAll(
            "SELECT * FROM warranty_claims {$whereSql} {$orderBy} LIMIT {$perPage} OFFSET {$offset}",
            $params
        );
        return [
            'rows' => array_map(self::normalize(...), $rows),
            'page' => $page,
            'per_page' => $perPage,
            'total' => $total,
            'total_pages' => $totalPages,
        ];
    }

    public static function findForStaffById(int $id, ?string $status = null): ?array
    {
        if ($id <= 0) {
            return null;
        }
        if ($status !== null && $status !== '') {
            $row = Database::fetchOne('SELECT * FROM warranty_claims WHERE id = ? AND status = ? LIMIT 1', [$id, $status]);
        } else {
            $row = Database::fetchOne('SELECT * FROM warranty_claims WHERE id = ? LIMIT 1', [$id]);
        }
        return $row ? self::normalize($row) : null;
    }

    public static function browseForSupplier(int $supplierId, int $limit = 200): array
    {
        return self::browseForSupplierPaginated($supplierId, '', 1, $limit)['rows'];
    }

    public static function browseForSupplierPaginated(int $supplierId, string $claimCode = '', int $page = 1, int $perPage = 25): array
    {
        $perPage = max(1, min(500, $perPage));
        $page = max(1, $page);
        $where = ["supplier_id = ?", "status NOT IN ('submitted', 'received_by_staff', 'rejected')"];
        $params = [$supplierId];
        if ($claimCode !== '') {
            $where[] = 'claim_code = ?';
            $params[] = $claimCode;
        }
        $whereSql = 'WHERE ' . implode(' AND ', $where);
        $total = (int) Database::fetchValue("SELECT COUNT(*) FROM warranty_claims {$whereSql}", $params);
        $totalPages = max(1, (int) ceil($total / $perPage));
        $page = min($page, $totalPages);
        $offset = ($page - 1) * $perPage;
        $rows = $total === 0 ? [] : Database::fetchAll(
            "SELECT * FROM warranty_claims {$whereSql} ORDER BY id DESC LIMIT {$perPage} OFFSET {$offset}",
            $params
        );
        return [
            'rows' => array_map(self::normalize(...), $rows),
            'page' => $page,
            'per_page' => $perPage,
            'total' => $total,
            'total_pages' => $totalPages,
        ];
    }

    public static function findForSupplierById(int $id, int $supplierId): ?array
    {
        if ($id <= 0 || $supplierId <= 0) {
            return null;
        }
        $row = Database::fetchOne(
            "SELECT * FROM warranty_claims
             WHERE id = ? AND supplier_id = ? AND status NOT IN ('submitted', 'received_by_staff', 'rejected')
             LIMIT 1",
            [$id, $supplierId]
        );
        return $row ? self::normalize($row) : null;
    }

    public static function supplierStatusCounts(int $supplierId): array
    {
        $rows = Database::fetchAll(
            "SELECT status, COUNT(*) AS cnt
             FROM warranty_claims
             WHERE supplier_id = ? AND status NOT IN ('submitted', 'received_by_staff', 'rejected')
             GROUP BY status",
            [$supplierId]
        );
        $counts = [];
        foreach ($rows as $row) {
            $counts[(string) $row['status']] = (int) $row['cnt'];
        }
        return $counts;
    }

    public static function byCustomer(int $customerId): array
    {
        return array_map(
            self::normalize(...),
            Database::fetchAll('SELECT * FROM warranty_claims WHERE customer_id = ? ORDER BY id DESC', [$customerId])
        );
    }

    public static function findById(int $id, bool $forUpdate = false): ?array
    {
        $lock = $forUpdate ? ' FOR UPDATE' : '';
        $row = Database::fetchOne("SELECT * FROM warranty_claims WHERE id = ?{$lock}", [$id]);
        return $row ? self::normalize($row) : null;
    }

    public static function findByReplacementSerial(int $serialId): ?array
    {
        $row = Database::fetchOne(
            'SELECT * FROM warranty_claims WHERE replacement_serial_id = ? ORDER BY id DESC LIMIT 1',
            [$serialId]
        );
        return $row ? self::normalize($row) : null;
    }

    public static function forSaleLine(int $receiptItemId, ?int $serialId): array
    {
        if ($serialId === null) {
            $rows = Database::fetchAll(
                'SELECT * FROM warranty_claims WHERE sale_receipt_item_id = ? AND serial_id IS NULL ORDER BY id ASC',
                [$receiptItemId]
            );
        } else {
            $rows = Database::fetchAll(
                'SELECT * FROM warranty_claims WHERE sale_receipt_item_id = ? AND serial_id = ? ORDER BY id ASC',
                [$receiptItemId, $serialId]
            );
        }
        return array_map(self::normalize(...), $rows);
    }

    public static function completedReplacementsForLine(int $receiptItemId): array
    {
        return array_map(
            self::normalize(...),
            Database::fetchAll(
                "SELECT * FROM warranty_claims
                 WHERE sale_receipt_item_id = ? AND status = 'completed' AND replacement_serial_id IS NOT NULL
                 ORDER BY id ASC",
                [$receiptItemId]
            )
        );
    }

    public static function countOpenForSaleLine(int $receiptItemId): int
    {
        return (int) Database::fetchValue(
            "SELECT COUNT(*) FROM warranty_claims
             WHERE sale_receipt_item_id = ? AND status NOT IN ('completed', 'rejected')",
            [$receiptItemId]
        );
    }

    public static function openCount(): int
    {
        return (int) Database::fetchValue(
            "SELECT COUNT(*) FROM warranty_claims WHERE status NOT IN ('completed', 'rejected')"
        );
    }

    public static function staleOpenCount(int $days = 7): int
    {
        $days = max(1, $days);
        return (int) Database::fetchValue(
            "SELECT COUNT(*) FROM warranty_claims
             WHERE status NOT IN ('completed', 'rejected')
               AND updated_at <= TIMESTAMPADD(DAY, ?, NOW())",
            [-$days]
        );
    }

    public static function countByStatus(string $status): int
    {
        return (int) Database::fetchValue('SELECT COUNT(*) FROM warranty_claims WHERE status = ?', [$status]);
    }

    public static function createClaim(array $data, ?int $actorId): int
    {
        Database::execute(
            'INSERT INTO warranty_claims (
                claim_code, sale_receipt_item_id, variant_id, serial_id,
                customer_id, customer_name, customer_phone, received_by_staff_id,
                supplier_id, issue_description, status
             ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [
                $data['claim_code'], $data['sale_receipt_item_id'], $data['variant_id'], $data['serial_id'],
                $data['customer_id'], $data['customer_name'], $data['customer_phone'],
                $data['received_by_staff_id'], $data['supplier_id'], $data['issue_description'], $data['status'],
            ]
        );
        $id = Database::lastInsertId();
        self::addLog($id, $actorId, null, $data['status'], $data['issue_description']);
        return $id;
    }

    public static function updateClaim(int $id, string $expectedOldStatus, array $patch): bool
    {
        $sets = [];
        $params = [];
        foreach ($patch as $col => $val) {
            $sets[] = "`{$col}` = ?";
            $params[] = $val;
        }
        $sets[] = 'updated_at = NOW()';
        $params[] = $id;
        $params[] = $expectedOldStatus;
        return Database::execute(
            'UPDATE warranty_claims SET ' . implode(', ', $sets) . ' WHERE id = ? AND status = ?',
            $params
        ) === 1;
    }

    public static function logsForClaim(int $claimId): array
    {
        return Database::fetchAll(
            'SELECT * FROM warranty_logs WHERE warranty_claim_id = ? ORDER BY id ASC',
            [$claimId]
        );
    }

    public static function logsForClaimIds(array $claimIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $claimIds), static fn ($v) => $v > 0)));
        if (!$ids) {
            return [];
        }
        $in = implode(',', array_fill(0, count($ids), '?'));
        $rows = Database::fetchAll(
            "SELECT wl.id, wl.warranty_claim_id, wl.actor_id, wl.old_status, wl.new_status, wl.note, wl.created_at,
                    r.code AS actor_role
             FROM warranty_logs wl
             LEFT JOIN users u ON u.id = wl.actor_id
             LEFT JOIN roles r ON r.id = u.role_id
             WHERE wl.warranty_claim_id IN ({$in})
             ORDER BY wl.warranty_claim_id ASC, wl.id ASC",
            $ids
        );
        $grouped = [];
        foreach ($rows as $row) {
            $row['id'] = (int) $row['id'];
            $row['warranty_claim_id'] = (int) $row['warranty_claim_id'];
            $row['actor_id'] = $row['actor_id'] === null ? null : (int) $row['actor_id'];
            $grouped[$row['warranty_claim_id']][] = $row;
        }
        return $grouped;
    }

    public static function addLog(int $claimId, ?int $actorId, ?string $oldStatus, string $newStatus, ?string $note): void
    {
        Database::execute(
            'INSERT INTO warranty_logs (warranty_claim_id, actor_id, old_status, new_status, note) VALUES (?, ?, ?, ?, ?)',
            [$claimId, $actorId, $oldStatus, $newStatus, $note]
        );
    }

    private static function normalize(array $row): array
    {
        $row['id'] = (int) $row['id'];
        $row['sale_receipt_item_id'] = (int) $row['sale_receipt_item_id'];
        $row['variant_id'] = (int) $row['variant_id'];
        $row['serial_id'] = $row['serial_id'] === null ? null : (int) $row['serial_id'];
        $row['customer_id'] = $row['customer_id'] === null ? null : (int) $row['customer_id'];
        $row['received_by_staff_id'] = $row['received_by_staff_id'] === null ? null : (int) $row['received_by_staff_id'];
        $row['supplier_id'] = (int) $row['supplier_id'];
        $row['replacement_serial_id'] = $row['replacement_serial_id'] === null ? null : (int) $row['replacement_serial_id'];
        return $row;
    }
}
