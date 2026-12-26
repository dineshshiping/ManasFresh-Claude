<?php
declare(strict_types=1);

namespace ManasFresh\Tests\Unit;

use ManasFresh\Core\Config;
use ManasFresh\Core\Request;
use ManasFresh\Core\Url;
use PHPUnit\Framework\TestCase;

final class RequestUrlTest extends TestCase
{
    protected function tearDown(): void
    {
        unset($_SERVER['HTTP_X_FORWARDED_FOR']);
        $_SERVER['REMOTE_ADDR'] = '127.0.0.1';
        Config::override(['base_url' => 'https://shop.example.in/', 'environment' => 'testing']);
        Url::setBase('https://shop.example.in/');
    }

    public function testCidr(): void
    {
        self::assertTrue(Request::ipInCidr('10.1.2.3', '10.0.0.0/8'));
        self::assertFalse(Request::ipInCidr('11.1.2.3', '10.0.0.0/8'));
        self::assertTrue(Request::ipInCidr('2001:db8::1', '2001:db8::/32'));
        self::assertFalse(Request::ipInCidr('10.0.0.1', '2001:db8::/32'));
        self::assertTrue(Request::ipInCidr('192.168.1.7', '192.168.1.7'));
    }

    public function testClientIpUsesForwardedOnlyFromTrustedProxy(): void
    {
        Config::override(['base_url' => 'https://shop.example.in/', 'trusted_proxies' => ['10.0.0.0/8']]);
        $_SERVER['REMOTE_ADDR'] = '203.0.113.9';
        $_SERVER['HTTP_X_FORWARDED_FOR'] = '1.2.3.4';
        self::assertSame('203.0.113.9', Request::clientIp(), 'untrusted peer: header ignored');
        $_SERVER['REMOTE_ADDR'] = '10.0.0.5';
        $_SERVER['HTTP_X_FORWARDED_FOR'] = '6.6.6.6, 198.51.100.7, 10.0.0.9';
        self::assertSame('198.51.100.7', Request::clientIp(), 'right-most untrusted hop');
    }

    public function testSafeNext(): void
    {
        Url::setBase('https://shop.example.in/shop/');
        self::assertSame('/shop/cart.php', Url::safeNext('/shop/cart.php'));
        self::assertSame('/shop/product.php?slug=a', Url::safeNext('/shop/product.php?slug=a'));
        self::assertSame('/shop/', Url::safeNext('https://evil.example/'));
        self::assertSame('/shop/', Url::safeNext('//evil.example/'));
        self::assertSame('/shop/', Url::safeNext('/\\evil.example'));
        self::assertSame('/shop/', Url::safeNext('/other/app'));
        self::assertSame('/shop/', Url::safeNext('javascript:alert(1)'));
        self::assertSame('/shop/products.php', Url::to('products.php'));
        self::assertSame('/shop/', Url::basePath());
    }

    public function testConfigFileFormat(): void
    {
        $data = Config::parse(Config::HEADER . "\n" . '{"db":{"host":"x"},"base_url":"https://a/"}');
        self::assertSame('x', $data['db']['host']);
        self::assertStringStartsWith('<?php /* ManasFresh private configuration (generated). Do not publish. */ exit; ?>', Config::HEADER);
    }
}
