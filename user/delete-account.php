<?php
declare(strict_types=1);

require dirname(__DIR__) . '/includes/bootstrap.php';

use ManasFresh\Core\Auth;
use ManasFresh\Http\Page;
use ManasFresh\Services\User;

Page::start(['auth' => true, 'account' => true]);
$u = Auth::customer();
Page::render('user/delete-account', ['active' => 'profile', 'blocker' => User::deletionBlocker((int) $u['id'])], ['title' => 'Delete account', 'noindex' => true, 'page' => 'user-delete']);
