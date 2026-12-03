<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Streaming CSV writer with UTF-8 BOM and formula-injection sanitization.
 */
final class CsvWriter
{
    /**
     * Marks an integer, float, or canonical numeric string to bypass formula quoting.
     */
    public static function numeric(int|float|string|null $value): array
    {
        return ['__csv_numeric' => true, 'value' => $value];
    }

    /**
     * Sanitizes untrusted cell text against spreadsheet formula execution.
     */
    public static function sanitizeText(string $value): string
    {
        if ($value === '') {
            return '';
        }

        if (preg_match('/^(?:[\t\r\n]|[\p{Z}\s]*[=+\-@\x{FF1D}\x{FF0B}\x{FF0D}\x{FF20}])/u', $value) === 1) {
            return "'" . $value;
        }

        return $value;
    }

    /**
     * Formats one cell value while preserving numeric columns for CSV consumers.
     */
    public static function formatCell(mixed $cell): string
    {
        if ($cell === null) {
            return '';
        }

        if (is_array($cell) && !empty($cell['__csv_numeric'])) {
            $raw = $cell['value'] ?? null;
            if ($raw === null || $raw === '') {
                return '';
            }
            $str = trim((string) $raw);
            return preg_match('/^-?\d+(?:\.\d+)?$/', $str) === 1
                ? $str
                : self::sanitizeText((string) $raw);
        }

        if (is_int($cell) || is_float($cell)) {
            return (string) $cell;
        }

        if (is_bool($cell)) {
            return $cell ? '1' : '0';
        }

        return self::sanitizeText((string) $cell);
    }

    /**
     * Streams CSV headers and all rows without truncation.
     *
     * @param string[] $headers
     * @param iterable<int, array<mixed>> $rows
     * @param callable(mixed): array<mixed>|null $mapper
     */
    public static function stream(
        string $filename,
        array $headers,
        iterable $rows,
        ?callable $mapper = null
    ): void {
        while (ob_get_level() > 0) {
            ob_end_clean();
        }

        $safeName = preg_replace('/[^A-Za-z0-9._-]/', '-', $filename) ?: 'export.csv';
        header('Content-Type: text/csv; charset=UTF-8');
        header(
            'Content-Disposition: attachment; filename="' . $safeName
            . '"; filename*=UTF-8\'\'' . rawurlencode($safeName)
        );
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: no-store, no-cache, must-revalidate');
        header('Pragma: no-cache');

        $out = fopen('php://output', 'wb');
        if ($out === false) {
            return;
        }

        fwrite($out, "\xEF\xBB\xBF");
        fputcsv($out, array_map([self::class, 'formatCell'], $headers), ',', '"', '');

        foreach ($rows as $row) {
            $cells = $mapper !== null ? $mapper($row) : $row;
            fputcsv($out, array_map([self::class, 'formatCell'], $cells), ',', '"', '');
        }

        fclose($out);
    }
}
