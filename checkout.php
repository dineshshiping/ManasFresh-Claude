<?php
declare(strict_types=1);

require __DIR__ . '/includes/bootstrap.php';

use ManasFresh\Http\Page;

Page::start(['auth' => true]);
Page::render('store/checkout', [], ['title' => 'Checkout', 'noindex' => true, 'page' => 'checkout']);
