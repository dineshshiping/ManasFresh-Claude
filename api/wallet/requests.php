<?php
declare(strict_types=1);

/**
 * GET: top-ups and withdrawals with status (+ top-up payment instructions via ?amount=).
 * POST multipart {amount, file, reference_note?} + Idempotency-Key: new top-up request.
 */

require dirname(__DIR__, 2) . '/includes/bootstrap.php';

use ManasFresh\Core\Validator;
use ManasFresh\Http\Api;
use ManasFresh\Http\ApiContext;
use ManasFresh\Services\Idempotency;
use ManasFresh\Services\Upload;
use ManasFresh\Services\Wallet;

Api::run(['methods' => ['GET', 'POST'], 'auth' => true, 'max_bytes' => 7 * 1024 * 1024], static function (ApiContext $c): array {
    $user = $c->user();
    if ($c->method === 'GET') {
        $q = $c->query(['page', 'page_size', 'amount']);
        $amount = isset($q['amount']) ? (new Validator($q))->money('amount') : null;
        unset($q['amount']);
        [$page, $size] = $c->page($q);
        $out = Wallet::listRequests((int) $user['id'], $page, $size);
        if ($amount !== null) {
            $out['topup_instructions'] = Wallet::topupInstructions($amount);
        }
        return $out;
    }
    $f = $c->form(['amount', 'reference_note'], ['file']);
    $v = new Validator($f);
    $amount = $v->money('amount');
    $note = $v->text('reference_note', 255);
    $v->throwIfErrors();
    $c->status = 201;
    $c->message = 'Top-up request submitted. We will verify it shortly.';
    return $c->idempotent('wallet.topup', Idempotency::requestHashMultipart($f, $_FILES), static function (string $keyHash) use ($user, $amount, $note): array {
        return Wallet::createTopup($user, (int) $amount, Upload::fromRequest('file'), $note, $keyHash);
    });
});
