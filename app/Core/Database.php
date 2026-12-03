<?php
declare(strict_types=1);

namespace App\Core;

use PDO;
use PDOException;
use RuntimeException;
use Throwable;

/**
 * PDO Singleton ket noi MySQL/MariaDB.
 * Luon dat `SET time_zone = '+07:00'`, tat stringify int, va ho tro transaction
 * muc co lap READ COMMITTED (ke ca SAVEPOINT khi goi long Service).
 */
final class Database
{
    private static ?PDO $instance = null;
    private static int $txDepth = 0;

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
            PDO::ATTR_STRINGIFY_FETCHES  => false,
        ]);

        $tz = (string) ($cfg['timezone'] ?? '+07:00');
        $pdo->exec("SET time_zone = '{$tz}'");

        self::$instance = $pdo;
        return self::$instance;
    }

    public static function fetchAll(string $sql, array $params = []): array
    {
        $stmt = self::connection()->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public static function fetchOne(string $sql, array $params = []): ?array
    {
        $stmt = self::connection()->prepare($sql);
        $stmt->execute($params);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }

    public static function fetchValue(string $sql, array $params = []): mixed
    {
        $stmt = self::connection()->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchColumn();
    }

    public static function statement(string $sql, array $params = []): \PDOStatement
    {
        $stmt = self::connection()->prepare($sql);
        $stmt->execute($params);
        return $stmt;
    }

    public static function execute(string $sql, array $params = []): int
    {
        try {
            $stmt = self::connection()->prepare($sql);
            $stmt->execute($params);
            return $stmt->rowCount();
        } catch (PDOException $e) {
            throw DbError::translate($e);
        }
    }

    public static function lastInsertId(): int
    {
        return (int) self::connection()->lastInsertId();
    }

    public static function transactionDepth(): int
    {
        return self::$txDepth;
    }

    /**
     * Thuc thi closure trong 1 transaction PDO an toan.
     * Ho tro SAVEPOINT neu da o trong transaction.
     * Bao toan txDepth khi setup loi va giu nguyen ngoai le goc neu rollback that bai.
     */
    public static function transaction(callable $callback, ?string $isolation = 'READ COMMITTED'): mixed
    {
        $pdo = self::connection();
        $outer = self::$txDepth === 0 && !$pdo->inTransaction();
        $level = null;

        if ($outer && $isolation !== null) {
            $allowed = ['READ COMMITTED', 'REPEATABLE READ', 'SERIALIZABLE'];
            $level = strtoupper(trim($isolation));
            if (!in_array($level, $allowed, true)) {
                throw new RuntimeException('Muc co lap transaction khong hop le: ' . $isolation);
            }
        }

        $nextDepth = self::$txDepth + 1;
        $sp = 'sp_' . $nextDepth;

        if ($outer) {
            if ($level !== null) {
                $pdo->exec('SET TRANSACTION ISOLATION LEVEL ' . $level);
            }
            $pdo->beginTransaction();
        } else {
            $pdo->exec('SAVEPOINT ' . $sp);
        }

        self::$txDepth = $nextDepth;

        try {
            $result = $callback($pdo);
            if ($outer) {
                $pdo->commit();
            } else {
                $pdo->exec('RELEASE SAVEPOINT ' . $sp);
            }
            return $result;
        } catch (Throwable $e) {
            try {
                if ($outer) {
                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                } elseif ($pdo->inTransaction()) {
                    $pdo->exec('ROLLBACK TO SAVEPOINT ' . $sp);
                    $pdo->exec('RELEASE SAVEPOINT ' . $sp);
                }
            } catch (Throwable $rollbackError) {
                error_log(sprintf(
                    '[nhfnpC][tx-rollback] %s: %s (original %s)',
                    get_class($rollbackError),
                    ErrorHandler::sanitizeMessage($rollbackError->getMessage()),
                    get_class($e)
                ));
            }
            if ($e instanceof PDOException) {
                throw DbError::translate($e);
            }
            throw $e;
        } finally {
            self::$txDepth = $outer ? 0 : max(0, self::$txDepth - 1);
        }
    }
}
