<?php
declare(strict_types=1);

namespace ManasFresh\Tests\Http;

use CURLFile;

final class UploadTest extends HttpTestCase
{
    public function testPdfProofIsAcceptedAndDownloadedAsAttachment(): void
    {
        $id = $this->pendingUpiOrder();
        $pdf = tempnam(sys_get_temp_dir(), 'mfpdf');
        file_put_contents($pdf, "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF\n");
        $r = $this->upload('checkout/payment-proof.php', ['order_id' => (string) $id, 'purpose' => 'full', 'file' => new CURLFile($pdf, 'application/pdf', 'proof.pdf')]);
        self::assertSame(200, $r['status'], $r['body']);
        self::assertSame('proof_uploaded', $r['json']['data']['payment_status']);
        $pid = $r['json']['data']['payments'][0]['id'];
        $d = $this->http('GET', 'user/proof.php?payment_id=' . $pid);
        self::assertSame(200, $d['status']);
        self::assertStringStartsWith('attachment', $d['headers']['content-disposition'] ?? '');
        self::assertSame('nosniff', $d['headers']['x-content-type-options'] ?? '');
        self::assertStringStartsWith('%PDF-', $d['body']);
    }

    public function testOversizedAndAnimatedImagesAreRejected(): void
    {
        $id = $this->pendingUpiOrder();
        $big = self::pngFile(4001, 2);
        $r = $this->upload('checkout/payment-proof.php', ['order_id' => (string) $id, 'purpose' => 'full', 'file' => new CURLFile($big, 'image/png', 'big.png')]);
        self::assertSame(422, $r['status'], $r['body']);
        self::assertSame('IMAGE_TOO_LARGE', $r['json']['error_code']);

        // RIFF....WEBP VP8X with the animation flag (0x02), 1x1 canvas
        $vp8x = 'VP8X' . pack('V', 10) . chr(0x02) . "\0\0\0" . "\0\0\0" . "\0\0\0";
        $webp = 'RIFF' . pack('V', 4 + strlen($vp8x)) . 'WEBP' . $vp8x;
        $f = tempnam(sys_get_temp_dir(), 'mfwebp');
        file_put_contents($f, $webp);
        $r = $this->upload('checkout/payment-proof.php', ['order_id' => (string) $id, 'purpose' => 'full', 'file' => new CURLFile($f, 'image/webp', 'anim.webp')]);
        self::assertContains($r['status'], [415, 422], $r['body']);

        $php = tempnam(sys_get_temp_dir(), 'mfphp');
        file_put_contents($php, '<?php echo 1;');
        $r = $this->upload('checkout/payment-proof.php', ['order_id' => (string) $id, 'purpose' => 'full', 'file' => new CURLFile($php, 'image/png', 'shell.php.png')]);
        self::assertContains($r['status'], [415, 422]);
    }

    public function testMultipartRetryWithNewBoundaryReplays(): void
    {
        $id = $this->pendingUpiOrder();
        $png = self::pngFile();
        $key = 'retry-' . bin2hex(random_bytes(6));
        $fields = fn() => ['order_id' => (string) $id, 'purpose' => 'full', 'bank_reference' => 'UTR1', 'file' => new CURLFile($png, 'image/png', 'p.png')];
        $a = $this->upload('checkout/payment-proof.php', $fields(), ['Idempotency-Key' => $key]);
        $b = $this->upload('checkout/payment-proof.php', $fields(), ['Idempotency-Key' => $key]);
        self::assertSame(200, $a['status'], $a['body']);
        self::assertSame(200, $b['status'], $b['body']);
        self::assertSame('true', $b['headers']['idempotent-replayed'] ?? null);
        self::assertSame($a['json'], $b['json']);
    }

    public function testProofOnVerifiedRowIsRejected(): void
    {
        $id = $this->pendingUpiOrder();
        if (!self::$db) {
            self::markTestSkipped('needs DB');
        }
        self::$db->prepare("UPDATE order_payments SET status = 'verified' WHERE order_id = ?")->execute([$id]);
        $r = $this->upload('checkout/payment-proof.php', ['order_id' => (string) $id, 'purpose' => 'full', 'file' => new CURLFile(self::pngFile(), 'image/png', 'p.png')]);
        try {
            self::assertSame(409, $r['status'], $r['body']);
            self::assertSame('PAYMENT_CLOSED', $r['json']['error_code']);
        } finally {
            // put the row back so the site's data still reconciles
            self::$db->prepare("UPDATE order_payments SET status = 'awaiting_payment' WHERE order_id = ?")->execute([$id]);
        }
    }
}
