<?php
declare(strict_types=1);

/** POST + CSRF only. */

require dirname(__DIR__) . '/includes/bootstrap.php';

use ManasFresh\Core\Auth;
use ManasFresh\Core\Request;
use ManasFresh\Core\Url;
use ManasFresh\Http\AdminPage;
use ManasFresh\Services\Audit;

$admin = AdminPage::start(false);
if (!Request::isPost()) {
    http_response_code(405);
    header('Allow: POST');
    exit('Method not allowed');
}
if ($admin) {
    Audit::log($admin, 'admin.logout', 'user', (int) $admin['id']);
}
Auth::logoutAdmin();
AdminPage::redirect(Url::to('admin/login.php'));
