<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

final class CartModel
{
    public static function findByUser(int $userId, bool $forUpdate = false): ?array
    {
        $lock = $forUpdate ? ' FOR UPDATE' : '';
        $row = Database::fetchOne("SELECT * FROM carts WHERE user_id = ? LIMIT 1{$lock}", [$userId]);
        return $row ? self::normalizeCart($row) : null;
    }

    /**
     * Phai duoc goi ben trong transaction sau khi da khoa `users` (`UserModel::lockOwner`).
     * Dam bao tao gio hang dau tien an toan va khoa ban ghi `carts` truoc moi ghi du lieu.
     */
    public static function ensureAndLockByUser(int $userId): array
    {
        $cart = self::findByUser($userId, true);
        if ($cart) {
            return $cart;
        }
        Database::execute(
            'INSERT INTO carts (user_id, session_id, coupon_code, version) VALUES (?, NULL, NULL, 1)',
            [$userId]
        );
        return [
            'id' => Database::lastInsertId(),
            'user_id' => $userId,
            'coupon_code' => '',
            'version' => 1,
        ];
    }

    public static function itemsByCartId(int $cartId): array
    {
        $rows = Database::fetchAll(
            'SELECT pv.sku, ci.quantity, ci.variant_id
             FROM cart_items ci
             JOIN product_variants pv ON pv.id = ci.variant_id
             WHERE ci.cart_id = ?
             ORDER BY ci.id ASC',
            [$cartId]
        );
        $items = [];
        foreach ($rows as $row) {
            $items[$row['sku']] = (int) $row['quantity'];
        }
        return $items;
    }

    public static function itemsByUser(int $userId): array
    {
        $rows = Database::fetchAll(
            'SELECT pv.sku, ci.quantity, ci.variant_id
             FROM carts c
             JOIN cart_items ci ON ci.cart_id = c.id
             JOIN product_variants pv ON pv.id = ci.variant_id
             WHERE c.user_id = ?
             ORDER BY ci.id ASC',
            [$userId]
        );
        $items = [];
        foreach ($rows as $row) {
            $items[$row['sku']] = (int) $row['quantity'];
        }
        return $items;
    }

    public static function countByUser(int $userId): int
    {
        return (int) Database::fetchValue(
            'SELECT COALESCE(SUM(ci.quantity), 0)
             FROM carts c
             JOIN cart_items ci ON ci.cart_id = c.id
             JOIN product_variants pv ON pv.id = ci.variant_id
             JOIN products p ON p.id = pv.product_id
             WHERE c.user_id = ? AND p.deleted_at IS NULL AND p.is_active = 1 AND pv.is_active = 1',
            [$userId]
        );
    }

    public static function replaceLockedItems(int $cartId, array $skuToQty, array $skuToVariantId, ?string $couponCode): int
    {
        Database::execute('DELETE FROM cart_items WHERE cart_id = ?', [$cartId]);
        foreach ($skuToQty as $sku => $qty) {
            $vid = $skuToVariantId[$sku] ?? null;
            if (!$vid || $qty < 1) {
                continue;
            }
            Database::execute(
                'INSERT INTO cart_items (cart_id, variant_id, quantity) VALUES (?, ?, ?)',
                [$cartId, $vid, $qty]
            );
        }
        Database::execute(
            'UPDATE carts SET coupon_code = ?, version = version + 1, updated_at = NOW() WHERE id = ?',
            [$couponCode !== '' ? $couponCode : null, $cartId]
        );
        return (int) Database::fetchValue('SELECT version FROM carts WHERE id = ?', [$cartId]);
    }

    public static function setLockedCoupon(int $cartId, ?string $couponCode): int
    {
        Database::execute(
            'UPDATE carts SET coupon_code = ?, version = version + 1, updated_at = NOW() WHERE id = ?',
            [$couponCode !== '' ? $couponCode : null, $cartId]
        );
        return (int) Database::fetchValue('SELECT version FROM carts WHERE id = ?', [$cartId]);
    }

    public static function clearLockedCart(int $cartId): int
    {
        Database::execute('DELETE FROM cart_items WHERE cart_id = ?', [$cartId]);
        Database::execute(
            'UPDATE carts SET coupon_code = NULL, version = version + 1, updated_at = NOW() WHERE id = ?',
            [$cartId]
        );
        return (int) Database::fetchValue('SELECT version FROM carts WHERE id = ?', [$cartId]);
    }

    public static function clearByUser(int $userId): void
    {
        Database::transaction(static function () use ($userId): void {
            if (!UserModel::lockOwner($userId)) {
                return;
            }
            $cart = self::findByUser($userId, true);
            if ($cart) {
                self::clearLockedCart($cart['id']);
            }
        }, 'READ COMMITTED');
    }

    private static function normalizeCart(array $row): array
    {
        return [
            'id' => (int) $row['id'],
            'user_id' => $row['user_id'] === null ? null : (int) $row['user_id'],
            'coupon_code' => (string) ($row['coupon_code'] ?? ''),
            'version' => array_key_exists('version', $row) && $row['version'] !== null ? (int) $row['version'] : 1,
        ];
    }
}
