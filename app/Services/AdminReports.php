<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Models\FinanceModel;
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
        $buckets = [];
        $totals = ['income' => 0, 'expense' => 0];
        for ($cursor = $start; $cursor < $end; $cursor = $cursor->modify($step)) {
            $buckets[$cursor->format($label)] = $totals;
        }
        $journal = FinanceModel::inRange($start->format('Y-m-d H:i:s'), $end->format('Y-m-d H:i:s'));
        foreach ($journal as $row) {
            $time = new DateTimeImmutable($row['transaction_date']);
            $bucketKey = $time->format($label);
            if (isset($buckets[$bucketKey])) {
                $buckets[$bucketKey][$row['type']] += $row['amount'];
            }
            $totals[$row['type']] += $row['amount'];
        }
        $counts = array_count_values(array_column($journal, 'type')) + ['income' => 0, 'expense' => 0];
        return compact('buckets', 'totals', 'journal', 'counts')
            + ['range' => $start->format('d/m/Y') . ' – ' . $end->modify('-1 day')->format('d/m/Y')];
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
        Database::transaction(static function () use ($key, $date, $type, $amount, $actorId, $note): void {
            if (FinanceModel::eventExists($key)) return;
            FinanceModel::insert([
                'transaction_code' => 'TC-' . $date->format('Ymd') . '-' . strtoupper(bin2hex(random_bytes(3))),
                'event_key' => $key,
                'type' => $type,
                'category' => $type === 'income' ? 'other_income' : 'operating_expense',
                'amount' => (int) $amount,
                'order_id' => null,
                'inventory_receipt_id' => null,
                'created_by' => $actorId,
                'description' => $note,
                'transaction_date' => $date->format('Y-m-d') . ' ' . date('H:i:s'),
            ]);
        }, 'READ COMMITTED');
    }

    public static function ranking(string $from, string $to, string $sort): array
    {
        return FinanceModel::topCustomers($from, $to, $sort);
    }
}
