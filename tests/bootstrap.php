<?php
declare(strict_types=1);

define('MF_TESTING', true);

require dirname(__DIR__) . '/includes/bootstrap.php';

restore_exception_handler();

// Unit tests never touch the database: settings they need are overridden here.
ManasFresh\Core\Settings::override([
    'timezone' => 'Asia/Kolkata',
    'invoice_prefix' => 'MF',
    'low_stock_threshold' => '5',
]);
ManasFresh\Core\Config::override(['base_url' => 'https://shop.example.in/', 'environment' => 'testing']);
ManasFresh\Core\Url::setBase('https://shop.example.in/');
ManasFresh\Core\Crypto::setSecret('unit-test-secret-unit-test-secret-0123456789');
