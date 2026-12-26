<?php
declare(strict_types=1);

require __DIR__ . '/includes/bootstrap.php';

use ManasFresh\Core\Settings;
use ManasFresh\Core\Url;
use ManasFresh\Http\Page;

Page::start();
Page::render('store/contact', ['info' => [
    'address' => Settings::str('site_address'), 'phone' => Settings::str('site_phone'), 'email' => Settings::str('site_email'),
    'seller_legal_name' => Settings::str('seller_legal_name') ?: Settings::str('site_name'), 'seller_address' => Settings::str('seller_address'),
    'seller_gstin' => Settings::str('seller_gstin'),
]], ['title' => 'Contact us', 'canonical' => Url::absolute('contact.php'), 'page' => 'contact']);
