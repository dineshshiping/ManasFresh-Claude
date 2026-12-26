<?php
declare(strict_types=1);

namespace ManasFresh\Tests\Unit;

use ManasFresh\Install\Migrator;
use ManasFresh\Install\InstallException;
use ManasFresh\Install\SqlSplitter;
use PHPUnit\Framework\TestCase;

final class SqlSplitterTest extends TestCase
{
    public function testQuotesAndComments(): void
    {
        $sql = "-- leading comment; with semicolon\n"
            . "CREATE TABLE `a;b` (x INT); # hash; comment\n"
            . "/* block; comment */ INSERT INTO t VALUES ('it''s; ok', \"dq;\\\"x\"), -- inner; comment\n ('b\\'c;', 2);\n"
            . "SELECT 1--2;\n";
        $s = SqlSplitter::split($sql);
        self::assertCount(3, $s);
        self::assertSame('CREATE TABLE `a;b` (x INT)', $s[0]);
        self::assertStringContainsString("'it''s; ok'", $s[1]);
        self::assertStringContainsString("('b\\'c;', 2)", $s[1]);
        self::assertStringNotContainsString('inner; comment', $s[1]);
        self::assertSame('SELECT 1--2', $s[2], '-- without a following space is not a comment');
    }

    public function testProjectFilesSplit(): void
    {
        $schema = SqlSplitter::split((string) file_get_contents(MF_ROOT . '/database/schema.sql'));
        self::assertCount(25, $schema, '23 tables + 2 triggers');
        $seed = SqlSplitter::split((string) file_get_contents(MF_ROOT . '/database/seed.sql'));
        self::assertCount(4, $seed);
        $reset = SqlSplitter::split((string) file_get_contents(MF_ROOT . '/database/reset.sql'));
        self::assertCount(25, $reset);
    }

    public function testMigrationsMustBeAdditive(): void
    {
        self::assertCount(2, Migrator::assertAdditive("CREATE TABLE x (id INT, y INT, FOREIGN KEY (y) REFERENCES z(id) ON DELETE CASCADE); INSERT IGNORE INTO settings (setting_key) VALUES ('drop table x');", '0003_x'));
        foreach (['DROP TABLE x', 'TRUNCATE x', 'DELETE FROM x', 'ALTER TABLE x DROP COLUMN y', 'UPDATE x SET y = 1', 'ALTER TABLE x MODIFY y INT'] as $bad) {
            try {
                Migrator::assertAdditive($bad, '0003_bad');
                self::fail($bad . ' should be rejected');
            } catch (InstallException $e) {
                self::assertSame('MIGRATION_REJECTED', $e->errorCode);
            }
        }
    }
}
