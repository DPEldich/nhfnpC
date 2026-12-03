<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\View;
use App\Models\{ContentModel, ProductModel, SupplierModel, WarrantyModel};
use App\Services\{AccountOrders, AdminAccess, WarrantyDesk};

final class WorkspaceController
{
    public function show(string $key): void
    {
        $page = AdminAccess::page($key);
        [$columns, $rows] = match ($key) {
            'support' => [['Sản phẩm', 'Câu hỏi'], $this->questions()],
            'warranty', 'ncc-portal' => [['Mã phiếu', 'Mô tả sự cố', 'Tình trạng'], $this->claims($page['user'])],
        };
        View::render('admin/workspace', $page + compact('columns', 'rows'), 'admin');
    }

    private function questions(): array
    {
        $products = array_column(ProductModel::all(), 'name', 'id');
        $questions = array_filter(ContentModel::allQuestions(), static fn ($q) => !$q['parent_id']);
        return array_map(static fn ($q) => [$products[$q['product_id']] ?? '', $q['content']], $questions);
    }

    private function claims(array $user): array
    {
        $claims = WarrantyModel::all();
        if ($user['role'] === 'NCC') {
            $supplier = SupplierModel::findByUserId($user['id'])['id'] ?? 0;
            $claims = array_filter($claims, static fn ($c) => $c['supplier_id'] === $supplier && WarrantyDesk::visible($c, $user));
        }
        return array_map(static fn ($c) => [$c['claim_code'], $c['issue_description'], AccountOrders::CLAIM_STATUS[$c['status']]], $claims);
    }
}
