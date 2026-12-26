<?php
declare(strict_types=1);

require __DIR__ . '/includes/bootstrap.php';

use ManasFresh\Core\Settings;
use ManasFresh\Core\Url;
use ManasFresh\Http\Page;

Page::start(['maintenance_exempt' => true]);
if (!Settings::bool('maintenance_mode')) {
    header('Location: ' . Url::to(''));
    exit;
}
http_response_code(503);
Page::render('store/maintenance', [], ['title' => 'Under maintenance', 'noindex' => true, 'bare' => true]);
