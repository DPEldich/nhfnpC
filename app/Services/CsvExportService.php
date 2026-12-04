<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\CsvWriter;
use App\Models\{InventoryModel, SerialModel};
use DateTimeImmutable;
use DomainException;

/**
 * Prepares normalized, role-enforced, filter-validated CSV export specs across 6 operational/reporting datasets.
 */
final class CsvExportService
{
    private const PAY_STATUSES = [
        'unpaid' => 'Chưa thanh toán',
        'paid' => 'Đã thanh toán',
        'refunded' => 'Đã hoàn tiền',
    ];

    private const SERIAL_STATES = [
        'in_stock' => 'Trong kho',
        'reserved' => 'Đã giữ',
        'sold' => 'Đã bán',
        'warranty_processing' => 'Đang bảo hành',
        'quarantine' => 'Cách ly',
        'returned_to_supplier' => 'Đã trả NCC',
        'defective' => 'Lỗi',
    ];

    private const FINANCE_CATEGORIES = [
        'order_sale' => 'Thu bán hàng',
        'stock_import' => 'Chi nhập hàng',
        'order_refund' => 'Hoàn tiền đơn hàng',
        'operating_expense' => 'Chi vận hành',
        'other_income' => 'Thu khác',
    ];

    /**
     * Validates dataset and filters completely before returning a ready-to-stream spec.
     *
     * @return array{filename: string, headers: string[], rows: iterable<mixed>, mapper: callable}
     */
    public static function prepare(array $input): array
    {
        $dataset = self::str($input['dataset'] ?? '');
        $stamp = date('Ymd-His');

        return match ($dataset) {
            'orders' => self::orders($input, $stamp),
            'stock' => self::stock($input, $stamp),
            'serials' => self::serials($input, $stamp),
            'finance' => self::finance($input, $stamp),
            'top5', 'top_customers' => self::top5($input, $stamp),
            'sales' => self::sales($input, $stamp),
            default => throw new DomainException('Tập dữ liệu xuất CSV không hợp lệ.'),
        };
    }

    private static function orders(array $input, string $stamp): array
    {
        $filters = [];
        foreach (['q', 'status', 'channel', 'from', 'to', 'province', 'district'] as $key) {
            $filters[$key] = self::str($input[$key] ?? '');
        }
        if ($filters['province'] !== '') {
            $filters['province'] = OrderManagement::normalizeProvince($filters['province']);
        }
        if ($filters['district'] !== '') {
            $filters['district'] = OrderManagement::normalizeDistrict($filters['district']);
        }
        if ($filters['status'] !== '' && !isset(AccountOrders::STATUS[$filters['status']])) {
            throw new DomainException('Tình trạng đơn hàng lọc không hợp lệ.');
        }
        if ($filters['channel'] !== '' && !in_array($filters['channel'], ['online', 'offline_pos'], true)) {
            throw new DomainException('Kênh bán lọc không hợp lệ.');
        }
        if (($filters['from'] !== '' && !AdminReports::date($filters['from']))
            || ($filters['to'] !== '' && !AdminReports::date($filters['to']))
            || ($filters['from'] !== '' && $filters['to'] !== '' && $filters['from'] > $filters['to'])) {
            throw new DomainException('Khoảng ngày không hợp lệ. Ngày bắt đầu phải trước hoặc bằng ngày kết thúc.');
        }

        $result = OrderManagement::search($filters);

        return [
            'filename' => "don-hang-{$stamp}.csv",
            'headers' => [
                'Mã đơn', 'Ngày tạo', 'Ngày hoàn tất', 'Kênh bán', 'Khách hàng',
                'Điện thoại', 'Quận / Huyện', 'Tỉnh / Thành phố',
                'Tạm tính', 'Giảm giá', 'Phí vận chuyển', 'Tổng tiền',
                'Thanh toán', 'Tình trạng',
            ],
            'rows' => $result['rows'],
            'mapper' => static fn (array $r): array => [
                $r['order_code'],
                (string) $r['created_at'],
                (string) ($r['completed_at'] ?? ''),
                $r['order_channel'] === 'online' ? 'Online' : 'POS tại quầy',
                $r['customer_name'],
                $r['customer_phone'],
                $r['order_channel'] !== 'online' ? 'Tại quầy' : $r['district'],
                $r['province'],
                CsvWriter::numeric($r['subtotal']),
                CsvWriter::numeric($r['discount_amount']),
                CsvWriter::numeric($r['shipping_fee']),
                CsvWriter::numeric($r['total_amount']),
                self::PAY_STATUSES[$r['payment_status']] ?? $r['payment_status'],
                !empty($r['returned_at'])
                    ? 'Đã trả hàng'
                    : (AccountOrders::STATUS[$r['order_status']] ?? $r['order_status']),
            ],
        ];
    }

    private static function stock(array $input, string $stamp): array
    {
        $q = self::str($input['q'] ?? '');
        $stock = self::str($input['stock'] ?? '');
        $ptype = self::str($input['ptype'] ?? '');

        if (!in_array($stock, ['', 'low', 'out', 'in'], true)) {
            throw new DomainException('Bộ lọc mức tồn kho không hợp lệ.');
        }
        if ($ptype !== '' && !isset(ProductEditor::TYPES[$ptype])) {
            throw new DomainException('Loại sản phẩm lọc không hợp lệ.');
        }

        $ops = OperationalQueues::settings();
        $min = $ops['low_stock_min'];
        $max = $ops['low_stock_max'];
        $stmt = InventoryModel::sellableStockStatement($q, $stock, $ptype, $min, $max);

        return [
            'filename' => "ton-kho-{$stamp}.csv",
            'headers' => [
                'SKU', 'Sản phẩm', 'Biến thể', 'Loại sản phẩm', 'Danh mục',
                'Thương hiệu', 'Cách tính tồn', 'Tồn khả dụng', 'Trạng thái tồn',
            ],
            'rows' => $stmt,
            'mapper' => static function (array $raw) use ($min, $max): array {
                $r = InventoryModel::normalizeStockRow($raw);
                $avail = $r['available_qty'];
                $statusText = $avail <= 0
                    ? 'Hết hàng'
                    : (($avail >= $min && $avail <= $max) ? 'Sắp hết' : 'Đủ hàng');
                return [
                    $r['sku'],
                    $r['product_name'],
                    $r['variant_name'],
                    ProductEditor::TYPES[$r['product_type']] ?? $r['product_type'],
                    $r['category_name'],
                    $r['brand_name'],
                    $r['product_type'] === 'prebuilt_pc' ? 'Tính theo BOM' : 'Tồn trực tiếp',
                    CsvWriter::numeric($avail),
                    $statusText,
                ];
            },
        ];
    }

    private static function serials(array $input, string $stamp): array
    {
        $q = self::str($input['q'] ?? '');
        $status = self::str($input['status'] ?? '');

        if ($status !== '' && !isset(self::SERIAL_STATES[$status])) {
            throw new DomainException('Trạng thái serial không hợp lệ.');
        }

        $stmt = SerialModel::browseStatement($status, $q);

        return [
            'filename' => "serial-{$stamp}.csv",
            'headers' => [
                'Serial', 'SKU', 'Sản phẩm', 'Trạng thái',
                'Bắt đầu bảo hành', 'Hết bảo hành', 'Ngày ghi nhận',
            ],
            'rows' => $stmt,
            'mapper' => static fn (array $r): array => [
                $r['serial_code'],
                (string) ($r['sku'] ?? ''),
                (string) ($r['product_name'] ?? ''),
                self::SERIAL_STATES[$r['status']] ?? $r['status'],
                (string) ($r['warranty_start_date'] ?? ''),
                (string) ($r['warranty_end_date'] ?? ''),
                (string) ($r['created_at'] ?? ''),
            ],
        ];
    }

    private static function finance(array $input, string $stamp): array
    {
        $rawDate = self::str($input['date'] ?? '');
        $date = $rawDate === '' ? new DateTimeImmutable('today') : AdminReports::date($rawDate);
        if (!$date) {
            throw new DomainException('Ngày báo cáo thu chi không hợp lệ.');
        }

        $period = self::str($input['period'] ?? 'week');
        if ($period === '') {
            $period = 'week';
        }
        if (!isset(AdminReports::PERIODS[$period])) {
            throw new DomainException('Kỳ thống kê thu chi không hợp lệ.');
        }

        $report = AdminReports::finance($date, $period);
        $range = $report['range'];

        return [
            'filename' => "thu-chi-{$period}-{$date->format('Ymd')}-{$stamp}.csv",
            'headers' => [
                'Kỳ báo cáo', 'Ngày ghi sổ', 'Mã chứng từ', 'Loại',
                'Nhóm giao dịch', 'Nội dung', 'Số tiền',
            ],
            'rows' => $report['journal'],
            'mapper' => static fn (array $r): array => [
                $range,
                (string) $r['transaction_date'],
                $r['transaction_code'],
                $r['type'] === 'income' ? 'Thu' : 'Chi',
                self::FINANCE_CATEGORIES[$r['category']] ?? $r['category'],
                (string) ($r['description'] ?? ''),
                CsvWriter::numeric($r['amount']),
            ],
        ];
    }

    private static function top5(array $input, string $stamp): array
    {
        $rawDate = self::str($input['date'] ?? '');
        $anchor = $rawDate === '' ? new DateTimeImmutable('today') : AdminReports::date($rawDate);
        if (!$anchor) {
            throw new DomainException('Ngày mốc báo cáo không hợp lệ.');
        }

        $rawFrom = self::str($input['from'] ?? '');
        $rawTo = self::str($input['to'] ?? '');
        $fromDate = $rawFrom === '' ? $anchor->modify('first day of this month') : AdminReports::date($rawFrom);
        $toDate = $rawTo === '' ? $anchor->modify('last day of this month') : AdminReports::date($rawTo);
        if (!$fromDate || !$toDate) {
            throw new DomainException('Ngày lọc Top 5 không hợp lệ (định dạng YYYY-MM-DD).');
        }
        if ($fromDate > $toDate) {
            throw new DomainException('Khoảng ngày không hợp lệ: Từ ngày phải trước hoặc bằng Đến ngày.');
        }

        $sort = self::str($input['sort'] ?? 'desc');
        if ($sort === '') {
            $sort = 'desc';
        }
        if (!in_array($sort, ['asc', 'desc'], true)) {
            throw new DomainException('Thứ tự sắp xếp không hợp lệ.');
        }

        $from = $fromDate->format('Y-m-d');
        $to = $toDate->format('Y-m-d');
        $customers = AdminReports::ranking($from, $to, $sort);

        $rows = [];
        foreach ($customers as $customer) {
            $orderCount = count($customer['orders']);
            if ($orderCount === 0) {
                $rows[] = [$customer, null, $orderCount];
                continue;
            }
            foreach ($customer['orders'] as $order) {
                $rows[] = [$customer, $order, $orderCount];
            }
        }

        return [
            'filename' => "top5-khach-hang-{$fromDate->format('Ymd')}-{$toDate->format('Ymd')}-{$stamp}.csv",
            'headers' => [
                'Hạng', 'Khách hàng', 'Số đơn', 'Tổng mua khách hàng',
                'Mã đơn hàng', 'Ngày đặt', 'Ngày hoàn tất', 'Kênh bán', 'Giá trị đơn',
            ],
            'rows' => $rows,
            'mapper' => static function (array $entry): array {
                [$customer, $order, $orderCount] = $entry;
                return [
                    CsvWriter::numeric($customer['rank']),
                    $customer['name'],
                    CsvWriter::numeric($orderCount),
                    CsvWriter::numeric($customer['total']),
                    $order['order_code'] ?? '',
                    (string) ($order['created_at'] ?? ''),
                    (string) ($order['completed_at'] ?? ''),
                    $order ? (($order['order_channel'] ?? '') === 'online' ? 'Online' : 'POS tại quầy') : '',
                    $order ? CsvWriter::numeric($order['total_amount']) : '',
                ];
            },
        ];
    }

    private static function sales(array $input, string $stamp): array
    {
        $filters = SalesReportService::normalizeFilters($input);
        $report = SalesReportService::generate($filters);

        return [
            'filename' => "bao-cao-ban-hang-{$filters['from']}-{$filters['to']}-{$stamp}.csv",
            'headers' => [
                'Từ ngày', 'Đến ngày', 'SKU lúc bán', 'Tên sản phẩm lúc bán',
                'Danh mục', 'Thương hiệu', 'SL bán', 'Doanh thu thuần',
                'Giá vốn ghi nhận', 'Lãi gộp', 'Trạng thái giá vốn',
            ],
            'rows' => $report['rows'],
            'mapper' => static fn (array $r): array => [
                $filters['from'],
                $filters['to'],
                $r['sku'],
                $r['product_name'],
                $r['category_label'],
                $r['brand_name'],
                CsvWriter::numeric($r['qty']),
                CsvWriter::numeric($r['net_csv']),
                $r['cost_available'] ? CsvWriter::numeric($r['cost_csv']) : '',
                $r['cost_available'] ? CsvWriter::numeric($r['profit_csv']) : '',
                $r['cost_available'] ? 'Đầy đủ' : 'Chưa xác định',
            ],
        ];
    }

    private static function str(mixed $value): string
    {
        return is_string($value) ? trim($value) : '';
    }
}
