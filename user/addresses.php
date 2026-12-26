<?php
declare(strict_types=1);

require dirname(__DIR__) . '/includes/bootstrap.php';

use ManasFresh\Http\Page;

Page::start(['auth' => true, 'account' => true]);
Page::render('user/shell', ['active' => 'addresses', 'heading' => 'Addresses', 'rootId' => 'addresses-root'], ['title' => 'Addresses', 'noindex' => true, 'page' => 'user-addresses']);
