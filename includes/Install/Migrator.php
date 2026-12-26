<?php
declare(strict_types=1);

namespace ManasFresh\Install;

use PDO;
use PDOException;

/**
 * Applies the baseline (0001_schema, 0002_seed) and later additive migrations, tracked in
 * schema_migrations with SHA-256 checksums. Resumable: objects that already exist are skipped and
 * the failing statement number is stored in failed_step.
 */
final class Migrator
{
    public const TABLES = [
        'schema_migrations', 'users', 'settings', 'categories', 'products', 'shipping_zones', 'shipping_rates', 'pincodes',
        'addresses', 'cart', 'orders', 'order_items', 'order_status_logs', 'document_sequences', 'wallet_requests',
        'wallet_transactions', 'order_payments', 'blog_posts', 'hero_slides', 'otp_attempts', 'idempotency_keys',
        'admin_audit_logs', 'email_outbox',
    ];
    public const TRIGGERS = ['trg_wallet_transactions_no_update', 'trg_wallet_transactions_no_delete'];

    public function __construct(private readonly PDO $pdo, private readonly string $dbDir = MF_ROOT . '/database')
    {
    }

    public function dbName(): string
    {
        return (string) $this->pdo->query('SELECT DATABASE()')->fetchColumn();
    }

    /** @return list<string> */
    public function existingTables(): array
    {
        $st = $this->pdo->prepare('SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = ?');
        $st->execute([$this->dbName()]);
        return $st->fetchAll(PDO::FETCH_COLUMN);
    }

    /** Tables in the database that are not ManasFresh tables. */
    public function foreignTables(): array
    {
        $own = array_map('strtolower', self::TABLES);
        return array_values(array_filter($this->existingTables(), static fn($t) => !in_array(strtolower($t), $own, true)));
    }

    public function tableExists(string $t): bool
    {
        $st = $this->pdo->prepare('SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ?');
        $st->execute([$this->dbName(), $t]);
        return (int) $st->fetchColumn() > 0;
    }

    public function triggerExists(string $t): bool
    {
        $st = $this->pdo->prepare('SELECT COUNT(*) FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA = ? AND TRIGGER_NAME = ?');
        $st->execute([$this->dbName(), $t]);
        return (int) $st->fetchColumn() > 0;
    }

    public function existingTriggers(): array
    {
        $st = $this->pdo->prepare('SELECT TRIGGER_NAME FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA = ?');
        $st->execute([$this->dbName()]);
        return $st->fetchAll(PDO::FETCH_COLUMN);
    }

    public static function checksum(string $file): string
    {
        return hash_file('sha256', $file) ?: '';
    }

    /**
     * Returns a human message when CREATE TRIGGER will fail because of binary logging, else null.
     */
    public function triggerPrivilegeProblem(): ?string
    {
        $row = $this->pdo->query('SELECT @@log_bin AS log_bin, @@log_bin_trust_function_creators AS trust')->fetch(PDO::FETCH_ASSOC);
        $logBin = in_array(strtoupper((string) ($row['log_bin'] ?? '0')), ['1', 'ON'], true);
        $trust = in_array(strtoupper((string) ($row['trust'] ?? '0')), ['1', 'ON'], true);
        if (!$logBin || $trust) {
            return null;
        }
        if ($this->hasSuper()) {
            return null;
        }
        return self::triggerHelp();
    }

    public static function triggerHelp(): string
    {
        return 'Binary logging is enabled on this MySQL/MariaDB server and the database user does not have the SUPER privilege, '
            . 'so the server refuses to create the two wallet-ledger triggers. Fix: ask your host (or run as an administrator) '
            . '"SET GLOBAL log_bin_trust_function_creators = 1;" (also add log_bin_trust_function_creators=1 to my.cnf), '
            . 'or grant SUPER to the database user. Then click "Retry" - the installer continues from this step.';
    }

    private function hasSuper(): bool
    {
        try {
            $grants = $this->pdo->query('SHOW GRANTS')->fetchAll(PDO::FETCH_COLUMN);
        } catch (PDOException) {
            return false;
        }
        foreach ($grants as $g) {
            if (preg_match('/GRANT\s+(ALL PRIVILEGES|.*\bSUPER\b).*\bON\s+\*\.\*/i', (string) $g)) {
                return true;
            }
        }
        return false;
    }

    private function migrationRow(string $id): ?array
    {
        if (!$this->tableExists('schema_migrations')) {
            return null;
        }
        $st = $this->pdo->prepare('SELECT * FROM schema_migrations WHERE migration_id = ?');
        $st->execute([$id]);
        $r = $st->fetch(PDO::FETCH_ASSOC);
        return $r ?: null;
    }

    private function mark(string $id, string $checksum, string $status, ?int $failedStep = null, ?string $error = null): void
    {
        $st = $this->pdo->prepare(
            "INSERT INTO schema_migrations (migration_id, checksum, status, failed_step, started_at, completed_at, error_message)
             VALUES (?, ?, ?, ?, UTC_TIMESTAMP(), " . ($status === 'applied' ? 'UTC_TIMESTAMP()' : 'NULL') . ', ?)
             ON DUPLICATE KEY UPDATE checksum = VALUES(checksum), status = VALUES(status), failed_step = VALUES(failed_step),
                completed_at = ' . ($status === 'applied' ? 'UTC_TIMESTAMP()' : 'NULL') . ', error_message = VALUES(error_message)'
        );
        $st->execute([$id, $checksum, $status, $failedStep, $error !== null ? mb_substr($error, 0, 500) : null]);
    }

    public function isApplied(string $id): bool
    {
        $r = $this->migrationRow($id);
        return $r !== null && $r['status'] === 'applied';
    }

    /**
     * Install schema + seed (fresh install, resumable).
     *
     * @return array{schema:string,seed:string,statements:int,skipped:int}
     * @throws InstallException
     */
    public function installBaseline(): array
    {
        $foreign = $this->foreignTables();
        if ($foreign !== []) {
            throw new InstallException('FOREIGN_TABLES', 'This database already contains other tables (' . implode(', ', array_slice($foreign, 0, 8)) . (count($foreign) > 8 ? ', …' : '') . '). Use an empty, dedicated database for ManasFresh.');
        }
        $schemaFile = $this->dbDir . '/schema.sql';
        $seedFile = $this->dbDir . '/seed.sql';
        $statements = SqlSplitter::split((string) file_get_contents($schemaFile));
        $sum = self::checksum($schemaFile);
        $skipped = 0;
        $done = 0;
        $result = ['schema' => 'already applied', 'seed' => 'already applied', 'statements' => 0, 'skipped' => 0];

        if (!$this->isApplied('0001_schema')) {
            foreach ($statements as $idx => $stmt) {
                $step = $idx + 1;
                $clean = SqlSplitter::stripLiterals($stmt);
                if (preg_match('/^\s*CREATE\s+TABLE\s+(?:IF\s+NOT\s+EXISTS\s+)?`?(\w+)`?/i', $stmt, $m)) {
                    if ($this->tableExists($m[1])) {
                        $skipped++;
                        continue;
                    }
                    $kind = 'table';
                    $name = $m[1];
                } elseif (preg_match('/^\s*CREATE\s+(?:DEFINER\s*=\s*\S+\s+)?TRIGGER\s+`?(\w+)`?/i', $stmt, $m)) {
                    if ($this->triggerExists($m[1])) {
                        $skipped++;
                        continue;
                    }
                    $problem = $this->triggerPrivilegeProblem();
                    if ($problem !== null) {
                        $this->safeMark('0001_schema', $sum, 'failed', $step, 'Trigger privilege: binary logging without SUPER');
                        throw new InstallException('TRIGGER_PRIVILEGE', $problem, $step);
                    }
                    $kind = 'trigger';
                    $name = $m[1];
                } else {
                    if (!preg_match('/^\s*CREATE\s/i', $clean)) {
                        throw new InstallException('SCHEMA_INVALID', 'schema.sql may contain only CREATE TABLE / CREATE TRIGGER statements (statement ' . $step . ').', $step);
                    }
                    $kind = 'other';
                    $name = '';
                }
                try {
                    $this->pdo->exec($stmt);
                } catch (PDOException $e) {
                    $code = (int) ($e->errorInfo[1] ?? 0);
                    $this->safeMark('0001_schema', $sum, 'failed', $step, $e->getMessage());
                    if ($code === 1419 || $code === 1227) {
                        throw new InstallException('TRIGGER_PRIVILEGE', self::triggerHelp(), $step);
                    }
                    throw new InstallException('SCHEMA_FAILED', 'Statement ' . $step . ' failed: ' . $e->getMessage(), $step);
                }
                if (($kind === 'table' && !$this->tableExists($name)) || ($kind === 'trigger' && !$this->triggerExists($name))) {
                    $this->safeMark('0001_schema', $sum, 'failed', $step, 'Object not found after creation: ' . $name);
                    throw new InstallException('SCHEMA_VERIFY_FAILED', 'Statement ' . $step . ' ran but ' . $name . ' was not found in information_schema.', $step);
                }
                $done++;
                if ($kind === 'table' && $name === 'schema_migrations') {
                    $this->mark('0001_schema', $sum, 'running');
                }
            }
            $this->mark('0001_schema', $sum, 'applied');
            $result['schema'] = 'applied';
        }

        if (!$this->isApplied('0002_seed')) {
            $seedSum = self::checksum($seedFile);
            $seedStatements = SqlSplitter::split((string) file_get_contents($seedFile));
            $this->pdo->beginTransaction();
            try {
                foreach ($seedStatements as $stmt) {
                    $this->pdo->exec($stmt);
                }
                $this->mark('0002_seed', $seedSum, 'applied');
                $this->pdo->commit();
            } catch (PDOException $e) {
                if ($this->pdo->inTransaction()) {
                    $this->pdo->rollBack();
                }
                $this->safeMark('0002_seed', $seedSum, 'failed', null, $e->getMessage());
                throw new InstallException('SEED_FAILED', 'Loading default data failed: ' . $e->getMessage());
            }
            $result['seed'] = 'applied';
        }
        $result['statements'] = $done;
        $result['skipped'] = $skipped;
        return $result;
    }

    private function safeMark(string $id, string $sum, string $status, ?int $step, ?string $err): void
    {
        try {
            if ($this->tableExists('schema_migrations')) {
                $this->mark($id, $sum, $status, $step, $err);
            }
        } catch (\Throwable) {
        }
    }

    /** @return list<array{id:string,file:string,checksum:string}> */
    public function migrationFiles(): array
    {
        $out = [];
        foreach (glob($this->dbDir . '/migrations/[0-9][0-9][0-9][0-9]_*.sql') ?: [] as $f) {
            $id = basename($f, '.sql');
            if ((int) substr($id, 0, 4) < 3) {
                continue;
            }
            $out[] = ['id' => $id, 'file' => $f, 'checksum' => self::checksum($f)];
        }
        usort($out, static fn($a, $b) => strcmp($a['id'], $b['id']));
        return $out;
    }

    /** @return list<array{id:string,file:string,checksum:string}> */
    public function pending(): array
    {
        return array_values(array_filter($this->migrationFiles(), fn($m) => !$this->isApplied($m['id'])));
    }

    /** Reject anything that is not additive. */
    public static function assertAdditive(string $sql, string $id): array
    {
        $stmts = SqlSplitter::split($sql);
        foreach ($stmts as $i => $s) {
            $clean = SqlSplitter::stripLiterals($s);
            // "ON DELETE CASCADE" in a foreign key definition is not a data deletion.
            $check = (string) preg_replace('/\bON\s+(DELETE|UPDATE)\b/i', ' ', $clean);
            if (preg_match('/\b(DROP|TRUNCATE|DELETE)\b/i', $check)) {
                throw new InstallException('MIGRATION_REJECTED', "Migration {$id} statement " . ($i + 1) . ' contains DROP, TRUNCATE or DELETE. Only additive migrations are allowed.');
            }
            if (!preg_match('/^\s*(CREATE\s+TABLE|ALTER\s+TABLE|INSERT\s+IGNORE|CREATE\s+(UNIQUE\s+|FULLTEXT\s+)?INDEX)\b/i', $clean)) {
                throw new InstallException('MIGRATION_REJECTED', "Migration {$id} statement " . ($i + 1) . ' is not additive (allowed: CREATE TABLE, ALTER TABLE ... ADD, INSERT IGNORE, CREATE INDEX).');
            }
            if (preg_match('/^\s*ALTER\s+TABLE/i', $clean) && preg_match('/\b(CHANGE|MODIFY|RENAME)\b/i', $clean)) {
                throw new InstallException('MIGRATION_REJECTED', "Migration {$id} statement " . ($i + 1) . ' changes existing columns. Only ADD is allowed.');
            }
        }
        return $stmts;
    }

    /** Apply pending additive migrations. @return list<string> applied ids */
    public function applyPending(): array
    {
        if (!$this->isApplied('0001_schema') || !$this->isApplied('0002_seed')) {
            throw new InstallException('NOT_INSTALLED', 'The baseline schema is not installed. Run the installer first.');
        }
        foreach ($this->migrationFiles() as $m) {
            $row = $this->migrationRow($m['id']);
            if ($row && $row['status'] === 'applied' && !hash_equals($row['checksum'], $m['checksum'])) {
                throw new InstallException('CHECKSUM_MISMATCH', "Migration {$m['id']} was changed after it was applied. Restore the original file and add a new migration instead.");
            }
        }
        $applied = [];
        foreach ($this->pending() as $m) {
            $stmts = self::assertAdditive((string) file_get_contents($m['file']), $m['id']);
            $row = $this->migrationRow($m['id']);
            $start = $row && $row['status'] === 'failed' && $row['failed_step'] !== null && hash_equals($row['checksum'], $m['checksum']) ? (int) $row['failed_step'] - 1 : 0;
            $this->mark($m['id'], $m['checksum'], 'running');
            foreach ($stmts as $i => $s) {
                if ($i < $start) {
                    continue;
                }
                try {
                    $this->pdo->exec($s);
                } catch (PDOException $e) {
                    $code = (int) ($e->errorInfo[1] ?? 0);
                    // 1050 table exists, 1060 duplicate column, 1061 duplicate key: already applied on a previous try
                    if (in_array($code, [1050, 1060, 1061], true)) {
                        continue;
                    }
                    $this->mark($m['id'], $m['checksum'], 'failed', $i + 1, $e->getMessage());
                    throw new InstallException('MIGRATION_FAILED', "Migration {$m['id']} failed at statement " . ($i + 1) . ': ' . $e->getMessage(), $i + 1);
                }
            }
            $this->mark($m['id'], $m['checksum'], 'applied');
            $applied[] = $m['id'];
        }
        return $applied;
    }

    /** Drop everything (reset.sql), always restoring FOREIGN_KEY_CHECKS on this connection. */
    public function reset(): void
    {
        try {
            foreach (SqlSplitter::split((string) file_get_contents($this->dbDir . '/reset.sql')) as $s) {
                $this->pdo->exec($s);
            }
        } finally {
            $this->pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
        }
    }
}
