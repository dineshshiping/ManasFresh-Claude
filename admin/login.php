<?php
declare(strict_types=1);

require dirname(__DIR__) . '/includes/bootstrap.php';

use ManasFresh\Core\ApiException;
use ManasFresh\Core\Request;
use ManasFresh\Core\Session;
use ManasFresh\Core\Url;
use ManasFresh\Http\AdminPage;
use ManasFresh\Services\AdminAuth;

$admin = AdminPage::start(false);
$next = Url::safeNext(Request::post('next') ?: Request::get('next'), 'admin/');
if (!str_starts_with($next, Url::basePath() . 'admin/')) {
    $next = Url::to('admin/');
}
if ($admin) {
    AdminPage::redirect($next);
}
if (Request::isPost()) {
    try {
        AdminAuth::attempt(Request::post('email'), Request::post('password'));
        AdminPage::redirect($next);
    } catch (ApiException $e) {
        Session::flash('danger', $e->getMessage());
        Session::set('_old', ['email' => Request::post('email')]);
        AdminPage::redirect(Url::to('admin/login.php', ['next' => $next]));
    }
}
AdminPage::render('login', ['next' => $next], ['title' => 'Sign in', 'bare' => true]);
