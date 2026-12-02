<?php
declare(strict_types=1);

namespace App\Services;

use App\Data\{DemoStore, MockData};
use DateTimeImmutable;
use DomainException;

final class AdminReports
{
    public const PERIODS = ['day' => 'Ngày', 'week' => 'Tuần', 'month' => 'Tháng', 'quarter' => 'Quý', 'year' => 'Năm'];

    public static function date(mixed $value): ?DateTimeImmutable
    {
        if (!is_string($value) || !preg_match('/^\d{4}-\d{2}-\d{2}$/D', $value)) return null;
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        return $date && $date->format('Y-m-d') === $value ? $date : null;
    }

    public static function finance(DateTimeImmutable $date, string $period): array
    {
        $month = (int) $date->format('n');
        [$start, $span, $step, $label] = match ($period) {
            'day' => [$date, '+1 day', '+1 hour', 'H:00'],
            'week' => [$date->modify('monday this week'), '+1 week', '+1 day', 'd/m'],
            'month' => [$date->modify('first day of this month'), '+1 month', '+1 day', 'd/m'],
            'quarter' => [$date->setDate((int) $date->format('Y'), $month - ($month - 1) % 3, 1), '+3 months', '+1 month', 'm/Y'],
            'year' => [$date->setDate((int) $date->format('Y'), 1, 1), '+1 year', '+1 month', 'm/Y'],
        };
        $end = $start->modify($span);
        $buckets = $journal = [];
        $totals = ['income' => 0, 'expense' => 0];
        for ($cursor = $start; $cursor < $end; $cursor = $cursor->modify($step)) {
            $buckets[$cursor->format($label)] = $totals;
        }
        $rows = array_merge(MockData::rows('financial_transactions'), DemoStore::rows('financial_transactions'));
        foreach ($rows as $row) {
            $time = new DateTimeImmutable($row['transaction_date']);
            if ($time < $start || $time >= $end) continue;
            $buckets[$time->format($label)][$row['type']] += $row['amount'];
            $totals[$row['type']] += $row['amount'];
            $journal[] = $row;
        }
        usort($journal, static fn ($a, $b) => [$b['transaction_date'], $b['id']] <=> [$a['transaction_date'], $a['id']]);
        $counts = array_count_values(array_column($journal, 'type')) + ['income' => 0, 'expense' => 0];
        return compact('buckets', 'totals', 'journal', 'counts') + ['range' => $start->format('d/m/Y') . ' – ' . $end->modify('-1 day')->format('d/m/Y')];
    }

    public static function record(int $actorId, array $form): void
    {
        $type = $form['type'] ?? '';
        $amount = $form['amount'] ?? '';
        $note = is_string($form['description'] ?? null) ? trim($form['description']) : '';
        $token = $form['event_token'] ?? '';
        $date = self::date($form['transaction_date'] ?? '');
        if (!in_array($type, ['income', 'expense'], true) || !is_string($amount) || !preg_match('/^[1-9]\d{0,12}$/D', $amount)
            || !$date || $note === '' || mb_strlen($note) > 255 || !is_string($token) || !preg_match('/^[a-f0-9]{32}$/D', $token)) {
            throw new DomainException('Kiểm tra loại phiếu, ngày ghi sổ, số tiền nguyên dương và nội dung (tối đa 255 ký tự).');
        }
        $key = 'manual:' . $token;
        DemoStore::update('financial_transactions', static function (array &$rows) use ($key, $date, $type, $amount, $actorId, $note) {
            if (in_array($key, array_column($rows, 'event_key'), true)) return;
            $id = max(array_column(array_merge(MockData::rows('financial_transactions'), $rows), 'id')) + 1;
            $rows[] = ['id' => $id, 'transaction_code' => 'TC-' . $date->format('Ymd') . '-' . str_pad((string) $id, 4, '0', STR_PAD_LEFT),
                'event_key' => $key, 'type' => $type, 'category' => $type === 'income' ? 'other_income' : 'operating_expense',
                'amount' => (int) $amount, 'order_id' => null, 'inventory_receipt_id' => null, 'created_by' => $actorId,
                'description' => $note, 'transaction_date' => $date->format('Y-m-d') . ' ' . date('H:i:s'), 'created_at' => date('Y-m-d H:i:s')];
        });
    }

    public static function ranking(array $orders, string $from, string $to, string $sort): array
    {
        $users = array_column(array_merge(MockData::rows('users'), DemoStore::rows('users')), 'full_name', 'id');
        $customers = [];
        foreach ($orders as $order) {
            $id = $order['customer_id'];
            if ($id === null || $order['payment_status'] !== 'paid' || $order['order_status'] !== 'completed') continue;
            $day = substr($order['completed_at'] ?? $order['created_at'], 0, 10);
            if ($day < $from || $day > $to) continue;
            $customers[$id] ??= ['id' => $id, 'name' => $users[$id] ?? $order['customer_name'], 'total' => 0, 'orders' => []];
            $customers[$id]['total'] += $order['total_amount'];
            $customers[$id]['orders'][] = $order;
        }
        usort($customers, static fn ($a, $b) => ($b['total'] <=> $a['total']) ?: ($a['id'] <=> $b['id']));
        $top = array_slice($customers, 0, 5);
        foreach ($top as $i => &$customer) $customer['rank'] = $i + 1;
        unset($customer);
        return $sort === 'asc' ? array_reverse($top) : $top;
    }
}
