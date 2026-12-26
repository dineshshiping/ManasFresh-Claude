<?php
declare(strict_types=1);

/**
 * POST multipart {order_id, purpose, file, bank_reference?}. JPEG/PNG/WebP or PDF, max 5 MB.
 * An Idempotency-Key header is optional; when sent, retries replay the stored response.
 */

require dirname(__DIR__, 2) . '/includes/bootstrap.php';

use ManasFresh\Core\Request;
use ManasFresh\Core\Validator;
use ManasFresh\Http\Api;
use ManasFresh\Http\ApiContext;
use ManasFresh\Services\Idempotency;
use ManasFresh\Services\Payment;
use ManasFresh\Services\Upload;

Api::run(['methods' => ['POST'], 'auth' => true, 'max_bytes' => 7 * 1024 * 1024], static function (ApiContext $c): array {
    $f = $c->form(['order_id', 'purpose', 'bank_reference'], ['file']);
    $user = $c->user();
    $v = new Validator($f);
    $orderId = $v->int('order_id', 1, PHP_INT_MAX);
    $purpose = $v->enum('purpose', ['full', 'advance', 'balance']);
    $v->throwIfErrors();
    $file = Upload::fromRequest('file');
    $c->message = 'Payment proof uploaded. We will verify it shortly.';
    $run = static fn() => Payment::uploadProof($user, (int) $orderId, (string) $purpose, $file, $f['bank_reference'] ?? null);
    if (Request::header('Idempotency-Key') !== null) {
        return $c->idempotent('checkout.payment_proof', Idempotency::requestHashMultipart($f, $_FILES), static fn() => $run());
    }
    return $run();
});
