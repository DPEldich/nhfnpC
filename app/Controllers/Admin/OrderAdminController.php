<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\{Csrf, Request, Response, View};
use App\Services\{AccountOrders, AdminAccess, AdminReports, BuyerOrders, OrderManagement};
use DomainException;

final class OrderAdminController
{
    public function index(): void
    {
        $page = AdminAccess::page('orders');
        $filters = [];
        foreach (['q','status','channel','from','to','province','district'] as $key) {
            $value = Request::get($key);
            $filters[$key] = is_string($value) ? trim($value) : '';
        }
        if ($filters['province'] !== '') {
            $filters['province'] = OrderManagement::normalizeProvince($filters['province']);
        }
        if ($filters['district'] !== '') {
            $filters['district'] = OrderManagement::normalizeDistrict($filters['district']);
        }
        $selected = Request::get('selected');
        $selected = is_string($selected) ? $selected : '';
        $query = array_filter($filters, static fn ($v) => $v !== '');
        $path = 'admin/orders.php?' . http_build_query($query + ['selected' => $selected]) . '#order-panel';
        if (Request::method() === 'POST') $error = $this->submit($page['user']['id'], $selected, $path);
        $result = OrderManagement::search($filters);
        if (($filters['from'] && !AdminReports::date($filters['from'])) || ($filters['to'] && !AdminReports::date($filters['to'])) ||
            ($filters['from'] && $filters['to'] && $filters['from'] > $filters['to'])) {
            $error = 'Khoảng ngày không hợp lệ. Ngày bắt đầu phải trước hoặc bằng ngày kết thúc.';
            $result['rows'] = [];
        }
        $order = array_column($result['rows'], null, 'order_code')[$selected] ?? null;
        $notice = $_SESSION['order_notice'] ?? '';
        unset($_SESSION['order_notice']);
        View::render('admin/orders', $page + $result + compact('filters','query','path','notice') + [
            'order' => $order ? BuyerOrders::details($order) : null, 'actions' => $order ? OrderManagement::actions($order) : [],
            'labels' => OrderManagement::ACTIONS, 'steps' => OrderManagement::STEPS, 'statuses' => AccountOrders::STATUS,
            'canExportCsv' => in_array($page['user']['role'], ['ADMIN', 'QLY'], true),
            'error' => $error ?? '', 'pageStyles' => ['css/admin-products.css','css/admin-operations.css'], 'pageScripts' => ['js/admin/orders.js'],
        ], 'admin');
    }

    private function submit(int $actor, string $code, string $path): string
    {
        if (!Csrf::verify()) { http_response_code(403); return 'Phiên làm việc đã hết hạn. Vui lòng tải lại trang.'; }
        $action = Request::post('action');
        try {
            OrderManagement::apply($code, is_string($action) ? $action : '', $actor, false, Request::post('inspected') === '1');
        } catch (DomainException $e) {
            http_response_code(422);
            return $e->getMessage();
        }
        $_SESSION['order_notice'] = 'Đã cập nhật đơn ' . $code . '.';
        Response::redirect($path, 303);
    }
}
