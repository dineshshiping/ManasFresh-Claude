<?php
declare(strict_types=1);

require dirname(__DIR__) . '/includes/bootstrap.php';
require dirname(__DIR__) . '/includes/views/documents/render.php';

use ManasFresh\Core\ApiException;
use ManasFresh\Core\Auth;
use ManasFresh\Core\Request;
use ManasFresh\Core\Url;
use ManasFresh\Http\Page;
use ManasFresh\Services\Invoice;

Page::start(['auth' => true, 'account' => true]);
try {
    $id = Request::getInt('order_id');
    mf_render_document('credit-note', Invoice::creditNoteData($id, (int) Auth::customer()['id']), Url::to('user/order.php', ['id' => $id]));
} catch (ApiException $e) {
    Page::error($e);
}
