<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\{Request, View};
use App\Models\CategoryModel;
use App\Services\{AdminAccess, SalesReportService};
use DomainException;

final class SalesReportController
{
    public function index(): void
    {
        $page = AdminAccess::page('sales-report');
        header('Cache-Control: no-store');

        $rawInput = [
            'from' => Request::get('from'),
            'to' => Request::get('to'),
            'category' => Request::get('category'),
            'brand' => Request::get('brand'),
            'channel' => Request::get('channel'),
        ];

        $error = '';
        [$filters, $report] = $this->emptyState($rawInput);

        try {
            $filters = SalesReportService::normalizeFilters($rawInput);
            $report = SalesReportService::generate($filters);
        } catch (DomainException $e) {
            http_response_code(422);
            $error = $e->getMessage();
        }

        View::render('admin/sales_report', $page + $report + [
            'filters' => $filters,
            'defaults' => SalesReportService::defaultRange(),
            'categories' => $this->markInactiveCategories(CategoryModel::treeIncludingInactive()),
            'brands' => CategoryModel::brandsIncludingInactive(),
            'channels' => SalesReportService::CHANNELS,
            'error' => $error,
            'pageStyles' => ['css/retail.css'],
        ], 'admin');
    }

    /**
     * @return array{0: array<string, mixed>, 1: array<string, mixed>}
     */
    private function emptyState(array $rawInput): array
    {
        $filters = SalesReportService::defaultRange() + [
            'to_exclusive' => '',
            'category' => '',
            'category_id' => null,
            'category_ids' => null,
            'brand' => '',
            'brand_id' => null,
            'channel' => '',
        ];
        foreach (['from', 'to', 'category', 'brand', 'channel'] as $k) {
            if (is_string($rawInput[$k]) && trim($rawInput[$k]) !== '') {
                $filters[$k] = trim($rawInput[$k]);
            }
        }
        $report = [
            'rows' => [],
            'summary' => [
                'order_count' => 0, 'sku_count' => 0, 'total_qty' => 0,
                'net_minor' => '0', 'cost_minor' => '0', 'profit_minor' => '0',
                'cost_available' => true, 'unavailable_row_count' => 0, 'unavailable_item_count' => 0,
                'net_display' => '0 ₫', 'cost_display' => '0 ₫', 'profit_display' => '0 ₫',
            ],
        ];
        return [$filters, $report];
    }

    private function markInactiveCategories(array $tree): array
    {
        foreach ($tree as &$parent) {
            if (empty($parent['is_active'])) {
                $parent['name'] .= ' (Ngừng)';
            }
            foreach ($parent['children'] ?? [] as &$child) {
                if (empty($child['is_active'])) {
                    $child['name'] .= ' (Ngừng)';
                }
            }
            unset($child);
        }
        unset($parent);
        return $tree;
    }
}
