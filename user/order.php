<?php
declare(strict_types=1);

require dirname(__DIR__) . '/includes/bootstrap.php';

use ManasFresh\Core\Request;
use ManasFresh\Http\Page;

Page::start(['auth' => true, 'account' => true]);
$id = Request::getInt('id');
if ($id < 1) {
    Page::notFound();
}
Page::render('user/shell', ['active' => 'orders', 'heading' => 'Order details', 'rootId' => 'order-root', 'data' => ['order-id' => (string) $id]], ['title' => 'Order', 'noindex' => true, 'page' => 'user-order']);
