<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

final class BuildPcModel
{
    public static function listByUser(int $userId): array
    {
        $builds = Database::fetchAll(
            'SELECT * FROM pc_builds WHERE user_id = ? ORDER BY id ASC',
            [$userId]
        );
        if (!$builds) {
            return [];
        }
        $ids = array_map(static fn ($b) => (int) $b['id'], $builds);
        $in = implode(',', array_fill(0, count($ids), '?'));
        $items = Database::fetchAll(
            "SELECT build_id, variant_id, quantity FROM pc_build_items WHERE build_id IN ({$in}) ORDER BY id ASC",
            $ids
        );
        $byBuild = [];
        foreach ($items as $i) {
            $byBuild[(int) $i['build_id']][(int) $i['variant_id']] = (int) $i['quantity'];
        }
        $out = [];
        foreach ($builds as $b) {
            $id = (int) $b['id'];
            $out[] = [
                'id' => (string) $id,
                'name' => $b['name'],
                'revision' => self::revision($b),
                'items' => $byBuild[$id] ?? [],
            ];
        }
        return $out;
    }

    public static function lockByIdForUser(int $buildId, int $userId): ?array
    {
        $row = Database::fetchOne(
            'SELECT * FROM pc_builds WHERE id = ? AND user_id = ? FOR UPDATE',
            [$buildId, $userId]
        );
        if (!$row) {
            return null;
        }
        $row['revision'] = self::revision($row);
        return $row;
    }

    public static function save(int $userId, ?int $buildId, string $name, array $variantQty, array $variantSlots, ?int $expectedRevision = null): array
    {
        if ($buildId === null) {
            Database::execute('INSERT INTO pc_builds (user_id, name) VALUES (?, ?)', [$userId, $name]);
            $buildId = Database::lastInsertId();
        } else {
            $sql = 'UPDATE pc_builds SET name = ?, revision = revision + 1, updated_at = NOW() WHERE id = ? AND user_id = ?';
            $params = [$name, $buildId, $userId];
            if ($expectedRevision !== null) {
                $sql .= ' AND revision = ?';
                $params[] = $expectedRevision;
            }
            if (Database::execute($sql, $params) !== 1) {
                throw new \DomainException('Cấu hình đã thay đổi. Hãy tải lại trang.');
            }
            Database::execute('DELETE FROM pc_build_items WHERE build_id = ?', [$buildId]);
        }
        foreach ($variantQty as $vid => $qty) {
            $slot = $variantSlots[(int) $vid] ?? 'other';
            Database::execute(
                'INSERT INTO pc_build_items (build_id, slot_type, variant_id, quantity) VALUES (?, ?, ?, ?)',
                [$buildId, $slot, (int) $vid, (int) $qty]
            );
        }
        $saved = Database::fetchOne('SELECT * FROM pc_builds WHERE id = ?', [$buildId]);
        return [
            'id' => (string) $buildId,
            'name' => $saved['name'],
            'revision' => self::revision($saved),
            'items' => $variantQty,
        ];
    }

    public static function delete(int $buildId, int $userId, ?int $expectedRevision = null): void
    {
        $sql = 'DELETE FROM pc_builds WHERE id = ? AND user_id = ?';
        $params = [$buildId, $userId];
        if ($expectedRevision !== null) {
            $sql .= ' AND revision = ?';
            $params[] = $expectedRevision;
        }
        if (Database::execute($sql, $params) !== 1) {
            throw new \DomainException('Cấu hình đã thay đổi. Hãy tải lại trang.');
        }
    }

    private static function revision(array $row): int
    {
        if (array_key_exists('revision', $row) && $row['revision'] !== null) {
            return (int) $row['revision'];
        }
        return (int) (strtotime((string) ($row['updated_at'] ?: $row['created_at'] ?: '')) ?: 1);
    }
}
