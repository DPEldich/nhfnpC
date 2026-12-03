<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

final class FinanceModel
{
    public static function all(): array
    {
        return array_map(
            self::normalize(...),
            Database::fetchAll('SELECT * FROM financial_transactions ORDER BY transaction_date DESC, id DESC')
        );
    }

    public static function inRange(string $start, string $end): array
    {
        return array_map(
            self::normalize(...),
            Database::fetchAll(
                'SELECT * FROM financial_transactions
                 WHERE transaction_date >= ? AND transaction_date < ?
                 ORDER BY transaction_date DESC, id DESC',
                [$start, $end]
            )
        );
    }

    public static function paidEventKeys(): array
    {
        $rows = Database::fetchAll('SELECT event_key FROM financial_transactions');
        return array_fill_keys(array_column($rows, 'event_key'), true);
    }

    public static function eventExists(string $eventKey): bool
    {
        return (bool) Database::fetchValue('SELECT 1 FROM financial_transactions WHERE event_key = ? LIMIT 1', [$eventKey]);
    }

    public static function insert(array $data): int
    {
        Database::execute(
            'INSERT INTO financial_transactions (transaction_code, event_key, type, category, amount, order_id, inventory_receipt_id, created_by, description, transaction_date)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [
                $data['transaction_code'], $data['event_key'], $data['type'], $data['category'],
                $data['amount'], $data['order_id'] ?? null, $data['inventory_receipt_id'] ?? null,
                $data['created_by'], $data['description'], $data['transaction_date'],
            ]
        );
        return Database::lastInsertId();
    }

    /**
     * Top 5 customers computed directly via SQL on completed + paid orders within date range,
     * along with each customer's individual qualifying orders.
     */
    public static function topCustomers(string $fromDate, string $toDate, string $sort = 'desc'): array
    {
        $topRows = Database::fetchAll(
            "SELECT o.customer_id AS id,
                    COALESCE(u.full_name, MAX(o.customer_name)) AS name,
                    SUM(o.total_amount) AS total
             FROM orders o
             LEFT JOIN users u ON u.id = o.customer_id
             WHERE o.customer_id IS NOT NULL
               AND o.order_status = 'completed'
               AND o.payment_status = 'paid'
               AND DATE(COALESCE(o.completed_at, o.created_at)) BETWEEN ? AND ?
             GROUP BY o.customer_id, u.full_name
             ORDER BY total DESC, o.customer_id ASC
             LIMIT 5",
            [$fromDate, $toDate]
        );
        if (!$topRows) {
            return [];
        }
        $ids = array_map(static fn ($r) => (int) $r['id'], $topRows);
        $in = implode(',', array_fill(0, count($ids), '?'));
        $orders = Database::fetchAll(
            "SELECT * FROM orders
             WHERE customer_id IN ({$in})
               AND order_status = 'completed'
               AND payment_status = 'paid'
               AND DATE(COALESCE(completed_at, created_at)) BETWEEN ? AND ?
             ORDER BY created_at DESC, id DESC",
            array_merge($ids, [$fromDate, $toDate])
        );
        $byCust = [];
        foreach ($orders as $o) {
            $o['id'] = (int) $o['id'];
            $o['customer_id'] = (int) $o['customer_id'];
            $f = (float) $o['total_amount'];
            $o['total_amount'] = floor($f) == $f ? (int) $f : $f;
            $byCust[$o['customer_id']][] = $o;
        }
        $result = [];
        foreach ($topRows as $idx => $row) {
            $cid = (int) $row['id'];
            $f = (float) $row['total'];
            $result[] = [
                'id' => $cid,
                'name' => $row['name'],
                'total' => floor($f) == $f ? (int) $f : $f,
                'orders' => $byCust[$cid] ?? [],
                'rank' => $idx + 1,
            ];
        }
        return $sort === 'asc' ? array_reverse($result) : $result;
    }

    private static function normalize(array $row): array
    {
        $row['id'] = (int) $row['id'];
        $row['order_id'] = $row['order_id'] === null ? null : (int) $row['order_id'];
        $row['inventory_receipt_id'] = $row['inventory_receipt_id'] === null ? null : (int) $row['inventory_receipt_id'];
        $row['created_by'] = $row['created_by'] === null ? null : (int) $row['created_by'];
        $f = (float) $row['amount'];
        $row['amount'] = floor($f) == $f ? (int) $f : $f;
        return $row;
    }
}
