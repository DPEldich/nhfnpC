<?php
declare(strict_types=1);

namespace App\Data;

final class AccountDirectory
{
    private static function initial(): array
    {
        // Include buyers registered by the storefront before the admin directory existed.
        return ['users' => array_merge(MockData::seed('users'), DemoStore::rows('users')),
            'suppliers' => MockData::seed('suppliers')];
    }

    public static function rows(string $table): array
    {
        $directory = DemoStore::rows('directory') ?: self::initial();
        return $directory[$table];
    }

    public static function change(callable $operation): mixed
    {
        return DemoStore::update('directory', static function (array &$directory) use ($operation) {
            if (!$directory) $directory = self::initial();
            return $operation($directory);
        });
    }
}
