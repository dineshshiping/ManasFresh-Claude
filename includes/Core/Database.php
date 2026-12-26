<?php
declare(strict_types=1);

namespace ManasFresh\Core;

use PDO;
use PDOException;
use PDOStatement;

/**
 * Thin PDO wrapper: prepared statements only, UTC session time zone, nested transactions with
 * deadlock retry (MySQL error 1213, up to 4 retries).
 */
final class Database
{
    private static ?PDO $pdo = null;
    private static int $depth = 0;
    /** @var list<callable> */
    private static array $afterCommit = [];

    public const SQL_MODE = 'STRICT_TRANS_TABLES,NO_ZERO_IN_DATE,NO_ZERO_DATE,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION';

    public static function connect(array $db): PDO
    {
        $host = (string) ($db['host'] ?? '127.0.0.1');
        $port = (int) ($db['port'] ?? 3306);
        $name = (string) ($db['name'] ?? '');
        $dsn = 'mysql:host=' . $host . ';port=' . $port . ($name !== '' ? ';dbname=' . $name : '') . ';charset=utf8mb4';
        $pdo = new PDO($dsn, (string) ($db['user'] ?? ''), (string) ($db['password'] ?? ''), [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
            PDO::ATTR_STRINGIFY_FETCHES => false,
            PDO::ATTR_TIMEOUT => 10,
        ]);
        $pdo->exec("SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci");
        $pdo->exec("SET time_zone = '+00:00'");
        $pdo->exec("SET SESSION sql_mode = '" . self::SQL_MODE . "'");
        return $pdo;
    }

    public static function pdo(): PDO
    {
        if (self::$pdo === null) {
            $db = Config::get('db');
            if (!is_array($db)) {
                throw new \RuntimeException('Database is not configured. Run the installer.');
            }
            self::$pdo = self::connect($db);
        }
        return self::$pdo;
    }

    public static function setPdo(?PDO $pdo): void
    {
        self::$pdo = $pdo;
        self::$depth = 0;
        self::$afterCommit = [];
    }

    public static function isConnected(): bool
    {
        return self::$pdo !== null;
    }

    public static function query(string $sql, array $params = []): PDOStatement
    {
        $stmt = self::pdo()->prepare($sql);
        if (array_is_list($params)) {
            foreach ($params as $i => $v) {
                $stmt->bindValue($i + 1, is_bool($v) ? (int) $v : $v, self::type($v));
            }
        } else {
            foreach ($params as $k => $v) {
                $stmt->bindValue(str_starts_with((string) $k, ':') ? (string) $k : ':' . $k, is_bool($v) ? (int) $v : $v, self::type($v));
            }
        }
        $stmt->execute();
        return $stmt;
    }

    private static function type(mixed $v): int
    {
        return match (true) {
            is_int($v) => PDO::PARAM_INT,
            is_bool($v) => PDO::PARAM_INT,
            $v === null => PDO::PARAM_NULL,
            default => PDO::PARAM_STR,
        };
    }

    public static function fetch(string $sql, array $params = []): ?array
    {
        $row = self::query($sql, $params)->fetch();
        return $row === false ? null : $row;
    }

    public static function fetchAll(string $sql, array $params = []): array
    {
        return self::query($sql, $params)->fetchAll();
    }

    public static function fetchValue(string $sql, array $params = []): mixed
    {
        $v = self::query($sql, $params)->fetchColumn();
        return $v === false ? null : $v;
    }

    public static function fetchColumn(string $sql, array $params = []): array
    {
        return self::query($sql, $params)->fetchAll(PDO::FETCH_COLUMN);
    }

    public static function execute(string $sql, array $params = []): int
    {
        return self::query($sql, $params)->rowCount();
    }

    public static function insert(string $sql, array $params = []): int
    {
        self::query($sql, $params);
        return (int) self::pdo()->lastInsertId();
    }

    public static function inTransaction(): bool
    {
        return self::$depth > 0;
    }

    /** Run a callback once the outermost transaction commits (e.g. delete a replaced file). */
    public static function afterCommit(callable $fn): void
    {
        if (self::$depth === 0) {
            $fn();
            return;
        }
        self::$afterCommit[] = $fn;
    }

    /**
     * Run $fn in a transaction. Nested calls join the outer transaction. The outermost call retries on
     * deadlock (1213) up to 4 times.
     *
     * @template T
     * @param callable():T $fn
     * @return T
     */
    public static function transaction(callable $fn): mixed
    {
        if (self::$depth > 0) {
            return $fn();
        }
        $attempt = 0;
        while (true) {
            $attempt++;
            $pdo = self::pdo();
            $pdo->beginTransaction();
            self::$depth = 1;
            self::$afterCommit = [];
            try {
                $result = $fn();
                $pdo->commit();
                self::$depth = 0;
                $callbacks = self::$afterCommit;
                self::$afterCommit = [];
                foreach ($callbacks as $cb) {
                    try {
                        $cb();
                    } catch (\Throwable $e) {
                        Logger::error('afterCommit callback failed', ['error' => $e->getMessage()]);
                    }
                }
                return $result;
            } catch (\Throwable $e) {
                self::$depth = 0;
                self::$afterCommit = [];
                if ($pdo->inTransaction()) {
                    try {
                        $pdo->rollBack();
                    } catch (PDOException) {
                        // connection already rolled back by the server
                    }
                }
                if (self::isDeadlock($e) && $attempt <= 4) {
                    usleep(random_int(20000, 120000) * $attempt);
                    continue;
                }
                throw $e;
            }
        }
    }

    public static function isDeadlock(\Throwable $e): bool
    {
        return $e instanceof PDOException && (int) ($e->errorInfo[1] ?? 0) === 1213;
    }

    public static function isDuplicateKey(\Throwable $e): bool
    {
        return $e instanceof PDOException && (int) ($e->errorInfo[1] ?? 0) === 1062;
    }

    /** Build "?, ?, ?" for an IN() list. */
    public static function placeholders(int $count): string
    {
        return implode(', ', array_fill(0, max(1, $count), '?'));
    }
}
