<?php
declare(strict_types=1);

namespace App\Data;

/** One snapshot for all five related catalog tables, including their ID counters. */
final class ProductCatalog
{
    public const TABLES = ['products', 'product_variants', 'product_images', 'product_attributes', 'pc_prebuilt_items'];
    private static ?array $snapshot = null;

    public static function rows(string $table): array
    {
        self::$snapshot ??= DemoStore::rows('catalog');
        return self::$snapshot[$table] ?? MockData::seed($table);
    }

    /** Keep checkout validation and its order snapshot together while an editor waits. */
    public static function readConsistently(callable $operation): mixed
    {
        return DemoStore::withLock('catalog', LOCK_SH, static function () use ($operation) {
            self::$snapshot = null;
            return $operation();
        });
    }

    public static function change(callable $operation): mixed
    {
        try {
            return DemoStore::update('catalog', static function (array &$tables) use ($operation) {
                if (!$tables) {
                    foreach (self::TABLES as $name) {
                        $tables[$name] = MockData::seed($name);
                        $tables['sequence'][$name] = max([0, ...array_column($tables[$name], 'id')]);
                    }
                }
                return $operation($tables);
            });
        } finally {
            self::$snapshot = null;
        }
    }
}
