<?php
declare(strict_types=1);

namespace App\Services;

use App\Models\{ChatModel, InventoryModel, OrderModel, WarrantyModel};

/**
 * Role-scoped operational work queues shared across staff workspace and admin dashboard.
 */
final class OperationalQueues
{
    public static function settings(): array
    {
        $cfg = app_config('ops_queues', []);
        $cfg = is_array($cfg) ? $cfg : [];
        $min = max(0, (int) ($cfg['low_stock_min'] ?? 1));
        $max = max($min, (int) ($cfg['low_stock_max'] ?? 5));
        $days = max(1, (int) ($cfg['stale_warranty_days'] ?? 7));

        return [
            'low_stock_min' => $min,
            'low_stock_max' => $max,
            'stale_warranty_days' => $days,
        ];
    }

    /**
     * Returns operational queue tiles filtered strictly by role capability and target page permissions.
     */
    public static function forRole(string $role): array
    {
        $role = strtoupper(trim($role));
        $cfg = self::settings();
        $min = $cfg['low_stock_min'];
        $max = $cfg['low_stock_max'];
        $days = $cfg['stale_warranty_days'];

        $keys = match ($role) {
            'ADMIN' => ['orders_pending', 'stock', 'chat', 'warranty_stale'],
            'QLY' => ['orders_pending', 'stock'],
            'NV' => ['orders_online_pending', 'warranty_submitted', 'chat', 'warranty_stale'],
            default => [],
        };

        $queues = [];
        foreach ($keys as $definitionKey) {
            $item = self::buildItem($definitionKey, $min, $max, $days);
            if ($item && AdminAccess::canAccess($role, $item['page'])) {
                unset($item['page']);
                $queues[] = $item;
            }
        }

        return $queues;
    }

    private static function buildItem(string $definitionKey, int $min, int $max, int $days): ?array
    {
        return match ($definitionKey) {
            'orders_pending' => [
                'key' => 'orders',
                'page' => 'orders',
                'title' => 'Đơn hàng chờ xác nhận',
                'count' => OrderModel::countByStatus('pending'),
                'icon' => 'bag',
                'href' => 'admin/orders.php?status=pending',
            ],
            'orders_online_pending' => [
                'key' => 'orders',
                'page' => 'orders',
                'title' => 'Đơn online chờ xác nhận',
                'count' => OrderModel::countByStatusAndChannel('pending', 'online'),
                'icon' => 'bag',
                'href' => 'admin/orders.php?channel=online&status=pending',
            ],
            'stock' => [
                'key' => 'stock',
                'page' => 'inventory',
                'title' => "Tồn kho thấp ({$min}–{$max} SP)",
                'count' => InventoryModel::countSellableLowStock($min, $max),
                'icon' => 'box',
                'href' => 'admin/inventory.php?tab=stock&stock=low',
            ],
            'warranty_submitted' => [
                'key' => 'warranty',
                'page' => 'warranty',
                'title' => 'Bảo hành chờ tiếp nhận',
                'count' => WarrantyModel::countByStatus('submitted'),
                'icon' => 'clock',
                'href' => 'admin/warranty.php?status=submitted',
            ],
            'chat' => [
                'key' => 'chat',
                'page' => 'support',
                'title' => 'Hội thoại chờ nhận',
                'count' => ChatModel::countOpenUnassigned(),
                'icon' => 'chat-dots',
                'href' => 'admin/support.php?tab=chat&filter=unassigned',
            ],
            'warranty_stale' => [
                'key' => 'warranty_stale',
                'page' => 'warranty',
                'title' => "Bảo hành quá {$days} ngày",
                'count' => WarrantyModel::staleOpenCount($days),
                'icon' => 'clock',
                'href' => 'admin/warranty.php?stale=1',
            ],
            default => null,
        };
    }
}
