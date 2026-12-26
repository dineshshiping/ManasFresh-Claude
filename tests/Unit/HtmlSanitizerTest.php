<?php
declare(strict_types=1);

namespace ManasFresh\Tests\Unit;

use ManasFresh\Services\HtmlSanitizer;
use PHPUnit\Framework\TestCase;

final class HtmlSanitizerTest extends TestCase
{
    public function testRemovesScriptsHandlersAndStyles(): void
    {
        $out = HtmlSanitizer::clean('<p onclick="x()" style="color:red">Hi<script>alert(1)</script><iframe src="//e"></iframe></p>');
        self::assertSame('<p>Hi</p>', $out);
    }

    public function testLinks(): void
    {
        self::assertSame('<a>x</a>', HtmlSanitizer::clean('<a href="javascript:alert(1)">x</a>'));
        self::assertSame('<a>x</a>', HtmlSanitizer::clean('<a href=" JaVaScRiPt:alert(1)">x</a>'));
        self::assertSame('<a href="https://evil.example/" rel="noopener nofollow">x</a>', HtmlSanitizer::clean('<a href="https://evil.example/" target="_blank">x</a>'));
        self::assertSame('<a href="https://shop.example.in/a">x</a>', HtmlSanitizer::clean('<a href="https://shop.example.in/a">x</a>'));
        self::assertSame('<a href="mailto:a@b.c">m</a>', HtmlSanitizer::clean('<a href="mailto:a@b.c">m</a>'));
        self::assertSame('<a href="products.php">p</a>', HtmlSanitizer::clean('<a href="products.php">p</a>'));
        self::assertSame('<a>p</a>', HtmlSanitizer::clean('<a href="//evil.example/">p</a>'));
    }

    public function testImagesOnlyFromOwnUploads(): void
    {
        self::assertSame('', HtmlSanitizer::clean('<img src="https://evil.example/x.png">'));
        self::assertSame('', HtmlSanitizer::clean('<img src="data:image/png;base64,AAAA">'));
        self::assertSame('<img src="/uploads/images/blog/abc.png" alt="a">', HtmlSanitizer::clean('<img src="/uploads/images/blog/abc.png" alt="a" onerror="x">'));
    }

    public function testUnknownTagsAreUnwrapped(): void
    {
        self::assertSame('<h2>T</h2><p>a b</p>', HtmlSanitizer::clean('<h2>T</h2><div><p>a <span>b</span></p></div>'));
        self::assertSame('T', HtmlSanitizer::clean('<h1>T</h1>'));
        self::assertSame('<ul><li>x</li></ul>', HtmlSanitizer::clean('<ul><li>x<!-- c --></li></ul>'));
    }
}
