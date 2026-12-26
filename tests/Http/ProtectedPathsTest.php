<?php
declare(strict_types=1);

namespace ManasFresh\Tests\Http;

use PHPUnit\Framework\Attributes\DataProvider;

final class ProtectedPathsTest extends HttpTestCase
{
    public static function paths(): array
    {
        return array_map(static fn($p) => [$p], [
            'includes/bootstrap.php', 'includes/Core/Config.php', 'database/schema.sql', 'database/seed.sql', 'storage/logs/', 'storage/private/',
            'storage/private/config.php', 'bin/cron.php', 'tests/bootstrap.php', 'config/config.example.json', 'vendor/autoload.php',
            'composer.json', 'composer.lock', 'phpunit.xml', 'README.md', '.env', '.git/config', '.htaccess', 'install/../includes/helpers.php',
        ]);
    }

    #[DataProvider('paths')]
    public function testIsNotServed(string $path): void
    {
        $r = $this->http('GET', $path);
        self::assertContains($r['status'], [403, 404], $path . ' returned ' . $r['status']);
        self::assertStringNotContainsString('<?php', $r['body']);
        self::assertStringNotContainsString('CREATE TABLE', $r['body']);
    }

    public function testInstallerIsGoneAfterInstall(): void
    {
        self::assertSame(404, $this->http('GET', 'install/')['status']);
        self::assertSame(404, $this->http('GET', 'install/reset.php')['status']);
    }

    public function testPhpInUploadsIsNotExecuted(): void
    {
        $dir = getenv('MF_HTTP_DOCROOT') ?: dirname(__DIR__, 2);
        $file = $dir . '/uploads/images/products/zz-test.php';
        if (!@file_put_contents($file, '<?php echo "EXECUTED-" . (6*7);')) {
            self::markTestSkipped('Cannot write into the served uploads directory');
        }
        try {
            $r = $this->http('GET', 'uploads/images/products/zz-test.php');
            self::assertStringNotContainsString('EXECUTED-42', $r['body']);
            self::assertContains($r['status'], [403, 404]);
        } finally {
            @unlink($file);
        }
    }

    public function testSitemapAndRobots(): void
    {
        $r = $this->http('GET', 'robots.txt');
        self::assertSame(200, $r['status']);
        self::assertStringContainsString('Disallow: ', $r['body']);
        self::assertStringContainsString('admin/', $r['body']);
        self::assertStringContainsString('Sitemap: ', $r['body']);
        $s = $this->http('GET', 'sitemap.xml');
        self::assertSame(200, $s['status']);
        self::assertStringContainsString('<urlset', $s['body']);
    }
}
