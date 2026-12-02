<?php
declare(strict_types=1);

namespace App\Core;

use PDO;
use RuntimeException;
use Throwable;

/**
 * PDO Singleton ket noi MySQL/MariaDB.
 * Luon dat `SET time_zone = '+07:00'` va ho tro transaction muc co lap READ COMMITTED
 * dung theo quy tac trong `database_design.md`.
 */
final class Database
{
    private static ?PDO $instance = null;

    private function __construct() {}

    public static function connection(): PDO
    {
        if (self::$instance !== null) {
            return self::$instance;
        }

        $cfg = require APP_ROOT . '/config/database.php';
        $dsn = sprintf(
            'mysql:host=%s;port=%d;dbname=%s;charset=%s',
            $cfg['host'],
            $cfg['port'],
            $cfg['database'],
            $cfg['charset']
        );

        $pdo = new PDO($dsn, (string) $cfg['username'], (string) $cfg['password'], [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]);

        $tz = (string) ($cfg['timezone'] ?? '+07:00');
        $pdo->exec("SET time_zone = '{$tz}'");

        self::$instance = $pdo;
        return self::$instance;
    }

    /**
     * Thuc thi closure trong 1 transaction PDO an toan.
     * Dat `$isolation = 'READ COMMITTED'` cho cac nghiep vu Flash Sale, Kho FIFO, POS, Bao hanh.
     */
    public static function transaction(callable $callback, ?string $isolation = 'READ COMMITTED'): mixed
    {
        $pdo = self::connection();
        if ($pdo->inTransaction()) {
            throw new RuntimeException('Khong ho tro long transaction truc tiep tren cung ket noi.');
        }

        if ($isolation !== null) {
            $allowed = ['READ COMMITTED', 'REPEATABLE READ', 'SERIALIZABLE'];
            $level = strtoupper(trim($isolation));
            if (!in_array($level, $allowed, true)) {
                throw new RuntimeException('Muc co lap transaction khong hop le: ' . $isolation);
            }
            $pdo->exec('SET TRANSACTION ISOLATION LEVEL ' . $level);
        }

        $pdo->beginTransaction();
        try {
            $result = $callback($pdo);
            $pdo->commit();
            return $result;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }
}
