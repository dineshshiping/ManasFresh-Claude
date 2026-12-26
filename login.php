<?php
declare(strict_types=1);

require __DIR__ . '/includes/bootstrap.php';

use ManasFresh\Core\Auth;
use ManasFresh\Core\Request;
use ManasFresh\Core\Url;
use ManasFresh\Http\Page;
use ManasFresh\Services\Otp;

Page::start();
$next = Url::safeNext(Request::get('next'), '');
if (Auth::customer() !== null) {
    header('Location: ' . $next);
    exit;
}
Page::render('store/login', ['next' => $next, 'mode' => Otp::mode()], ['title' => 'Sign in', 'noindex' => true, 'page' => 'login']);
