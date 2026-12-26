<?php
declare(strict_types=1);

/** Pay / upload proof for an order (same screen as the order page, focused on payment). */

require dirname(__DIR__) . '/includes/bootstrap.php';

use ManasFresh\Core\Request;
use ManasFresh\Http\Page;

Page::start(['auth' => true, 'account' => true]);
$id = Request::getInt('order_id');
if ($id < 1) {
    Page::notFound();
}
Page::render('user/shell', ['active' => 'orders', 'heading' => 'Complete your payment', 'rootId' => 'order-root', 'data' => ['order-id' => (string) $id, 'focus' => 'pay']], ['title' => 'Payment', 'noindex' => true, 'page' => 'user-order']);
