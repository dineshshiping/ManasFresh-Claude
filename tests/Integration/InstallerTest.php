<?php
declare(strict_types=1);

namespace ManasFresh\Tests\Integration;

use ManasFresh\Core\Database;
use ManasFresh\Install\InstallException;
use ManasFresh\Install\Migrator;
use ManasFresh\Services\DocumentNumber;

final class InstallerTest extends IntegrationTestCase
{
    public function testBaselineCreated23TablesAnd2Triggers(): void
    {
        $m = new Migrator(self::$pdo);
        self::assertSame([], array_diff(Migrator::TABLES, array_map('strtolower', $m->existingTables())));
        self::assertSame([], array_diff(Migrator::TRIGGERS, $m->existingTriggers()));
        self::assertTrue($m->isApplied('0001_schema'));
        self::assertTrue($m->isApplied('0002_seed'));
        self::assertSame(1, (int) Database::fetchValue("SELECT COUNT(*) FROM shipping_zones WHERE is_fallback = 1 AND status = 'active'"));
    }

    public function testResumeSkipsExistingObjects(): void
    {
        $m = new Migrator(self::$pdo);
        self::$pdo->exec('DROP TRIGGER trg_wallet_transactions_no_delete');
        self::$pdo->exec("UPDATE schema_migrations SET status = 'failed', failed_step = 25 WHERE migration_id = '0001_schema'");
        $r = $m->installBaseline();
        self::assertSame('applied', $r['schema']);
        self::assertSame(1, $r['statements'], 'only the missing trigger is created');
        self::assertSame(24, $r['skipped']);
        self::assertSame('already applied', $r['seed']);
        self::assertTrue($m->triggerExists('trg_wallet_transactions_no_delete'));
    }

    public function testRefusesForeignTables(): void
    {
        self::$pdo->exec('CREATE TABLE wp_posts (id INT)');
        try {
            (new Migrator(self::$pdo))->installBaseline();
            self::fail('expected FOREIGN_TABLES');
        } catch (InstallException $e) {
            self::assertSame('FOREIGN_TABLES', $e->errorCode);
        } finally {
            self::$pdo->exec('DROP TABLE wp_posts');
        }
    }

    public function testMigrationsAreTrackedWithChecksums(): void
    {
        $dir = sys_get_temp_dir() . '/mf-db-' . getmypid();
        @mkdir($dir . '/migrations', 0700, true);
        foreach (['schema.sql', 'seed.sql', 'reset.sql'] as $f) {
            copy(MF_ROOT . '/database/' . $f, $dir . '/' . $f);
        }
        file_put_contents($dir . '/migrations/0003_add_test_table.sql', "CREATE TABLE mf_test_extra (id INT PRIMARY KEY);\nINSERT IGNORE INTO settings (setting_key, setting_value, setting_type, autoload) VALUES ('test_new_setting', '1', 'boolean', 0);\n");
        $m = new Migrator(self::$pdo, $dir);
        self::assertSame(['0003_add_test_table'], $m->applyPending());
        self::assertSame([], $m->applyPending());
        file_put_contents($dir . '/migrations/0003_add_test_table.sql', "CREATE TABLE mf_test_extra (id INT PRIMARY KEY, x INT);\n");
        try {
            $m->applyPending();
            self::fail('checksum change must be detected');
        } catch (InstallException $e) {
            self::assertSame('CHECKSUM_MISMATCH', $e->errorCode);
        }
        file_put_contents($dir . '/migrations/0004_bad.sql', "DELETE FROM settings;\n");
        unlink($dir . '/migrations/0003_add_test_table.sql');
        try {
            $m->applyPending();
            self::fail('destructive migration must be rejected');
        } catch (InstallException $e) {
            self::assertSame('MIGRATION_REJECTED', $e->errorCode);
        }
        self::$pdo->exec('DROP TABLE mf_test_extra');
        self::$pdo->exec("DELETE FROM schema_migrations WHERE migration_id = '0003_add_test_table'");
    }

    public function testDocumentSequencePerFinancialYearAndExhaustion(): void
    {
        $a = Database::transaction(static fn() => DocumentNumber::allocate('credit_note', new \DateTimeImmutable('2030-03-31 23:00:00', new \DateTimeZone('Asia/Kolkata'))));
        $b = Database::transaction(static fn() => DocumentNumber::allocate('credit_note', new \DateTimeImmutable('2030-04-01 00:30:00', new \DateTimeZone('Asia/Kolkata'))));
        self::assertSame('MFC/2930/000001', $a);
        self::assertSame('MFC/3031/000001', $b);
        Database::execute("UPDATE document_sequences SET last_number = 999999 WHERE doc_type = 'credit_note' AND fiscal_year = '3031'");
        $this->expectException(\ManasFresh\Core\ApiException::class);
        Database::transaction(static fn() => DocumentNumber::allocate('credit_note', new \DateTimeImmutable('2030-05-01', new \DateTimeZone('Asia/Kolkata'))));
    }
}
