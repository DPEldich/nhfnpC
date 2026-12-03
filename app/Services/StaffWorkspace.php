<?php
declare(strict_types=1);

namespace App\Services;

/**
 * Aggregates pending operational queues shown on the NV workspace landing screen.
 */
final class StaffWorkspace
{
    public static function summary(): array
    {
        return [
            'queues' => OperationalQueues::forRole('NV'),
        ];
    }
}
