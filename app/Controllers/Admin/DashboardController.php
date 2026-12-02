<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\{Csrf, Request, Response, View};
use App\Data\MockData;
use App\Services\{AdminAccess, AdminReports, BuyerOrders};
use DateTimeImmutable;
use DomainException;

final class DashboardController
{
    public function index(): void
    {
        $page = AdminAccess::page('index');
        header('Cache-Control: no-store');
        $date = AdminReports::date(Request::get('date')) ?? new DateTimeImmutable('today');
        $period = Request::get('period');
        $period = is_string($period) && isset(AdminReports::PERIODS[$period]) ? $period : 'week';
        $from = AdminReports::date(Request::get('from'))?->format('Y-m-d') ?? $date->format('Y-m-01');
        $to = AdminReports::date(Request::get('to'))?->format('Y-m-d') ?? $date->format('Y-m-t');
        $sort = Request::get('sort') === 'asc' ? 'asc' : 'desc';
        $filters = ['date' => $date->format('Y-m-d')] + compact('period', 'from', 'to', 'sort');
        $error = '';
        if (Request::method() === 'POST') $error = $this->record($page['user']['id'], $filters);
        $orders = BuyerOrders::all();
        $pending = count(array_filter($orders, static fn ($o) => $o['order_status'] === 'pending'));
        $open = count(array_filter(MockData::rows('warranty_claims'), static fn ($c) => !in_array($c['status'], ['completed', 'rejected'], true)));
        $flash = $_SESSION['admin_flash'] ?? '';
        unset($_SESSION['admin_flash']);
        View::render('admin/dashboard', $page + $filters + AdminReports::finance($date, $period) + [
            'customers' => AdminReports::ranking($orders, $from, $to, $sort), 'periods' => AdminReports::PERIODS,
            'filters' => $filters, 'eventToken' => bin2hex(random_bytes(16)), 'pageScripts' => ['vendor/chartjs/chart.umd.min.js', 'js/admin/dashboard.js'],
        ] + compact('pending', 'open', 'error', 'flash'), 'admin');
    }

    private function record(int $actorId, array $filters): string
    {
        if (!Csrf::verify()) {
            http_response_code(403);
            return 'Phiên làm việc đã thay đổi. Vui lòng ghi lại phiếu.';
        }
        try {
            AdminReports::record($actorId, $_POST);
        } catch (DomainException $error) {
            http_response_code(422);
            return $error->getMessage();
        }
        $_SESSION['admin_flash'] = 'Đã ghi phiếu vào nhật ký giao dịch.';
        $filters['date'] = Request::post('transaction_date');
        Response::redirect('admin/index.php?' . http_build_query($filters), 303);
    }
}
