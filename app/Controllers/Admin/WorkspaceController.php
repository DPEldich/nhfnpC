<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\View;
use App\Data\{DemoStore, MockData};
use App\Services\{AccountOrders, AdminAccess, BuyerOrders};

final class WorkspaceController
{
    public function show(string $key): void
    {
        $page = AdminAccess::page($key);
        [$columns, $rows] = match ($key) {
            'products' => [['Sản phẩm', 'Thương hiệu', 'Giá niêm yết'], array_map(static fn ($p) =>
                [$p['name'], $p['brand'], format_vnd($p['default_variant']['price'])], MockData::products())],
            'orders', 'pos' => [['Mã đơn', 'Khách hàng', 'Tình trạng', 'Tổng cộng'], $this->orders($key)],
            'users' => [['Họ tên', 'Email', 'Điện thoại'], array_map(static fn ($u) =>
                [$u['full_name'], $u['email'], $u['phone']], array_merge(MockData::rows('users'), DemoStore::rows('users')))],
            'inventory' => [['SKU', 'Biến thể', 'Tồn kho'], array_map(static fn ($v) =>
                [$v['sku'], $v['variant_name'], $v['stock_quantity']], MockData::rows('product_variants'))],
            'promotions' => [['Chương trình', 'Từ ngày', 'Đến ngày'], array_map(static fn ($p) =>
                [$p['name'], date('d/m/Y', strtotime($p['start_at'])), date('d/m/Y', strtotime($p['end_at']))],
                array_merge(MockData::rows('promotions'), MockData::rows('flash_sales')))],
            'support' => [['Sản phẩm', 'Câu hỏi'], $this->questions()],
            'warranty', 'ncc-portal' => [['Mã phiếu', 'Mô tả sự cố', 'Tình trạng'], $this->claims($page['user'])],
        };
        View::render('admin/workspace', $page + compact('columns', 'rows'), 'admin');
    }

    private function questions(): array
    {
        $products = array_column(MockData::rows('products'), 'name', 'id');
        $questions = array_filter(MockData::rows('product_questions'), static fn ($q) => !$q['parent_id']);
        return array_map(static fn ($q) => [$products[$q['product_id']], $q['content']], $questions);
    }

    private function orders(string $page): array
    {
        $orders = BuyerOrders::all();
        if ($page === 'pos') $orders = array_filter($orders, static fn ($o) => $o['order_channel'] === 'offline_pos');
        return array_map(static fn ($o) => [$o['order_code'], $o['customer_name'],
            AccountOrders::STATUS[$o['order_status']], format_vnd($o['total_amount'])], $orders);
    }

    private function claims(array $user): array
    {
        $claims = MockData::rows('warranty_claims');
        if ($user['role'] === 'NCC') {
            $supplier = array_column(MockData::rows('suppliers'), 'id', 'user_id')[$user['id']] ?? 0;
            $sent = array_column(array_filter(MockData::rows('warranty_logs'), static fn ($log) =>
                $log['new_status'] === 'sent_to_supplier'), 'warranty_claim_id');
            $claims = array_filter($claims, static fn ($c) => $c['supplier_id'] === $supplier && in_array($c['id'], $sent, true));
        }
        return array_map(static fn ($c) => [$c['claim_code'], $c['issue_description'], AccountOrders::CLAIM_STATUS[$c['status']]], $claims);
    }
}
