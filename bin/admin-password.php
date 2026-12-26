<?php
declare(strict_types=1);

/**
 * Reset an admin password (audited). Values come from environment variables only:
 *   MF_RESET_ADMIN_EMAIL=admin@example.com MF_RESET_ADMIN_PASSWORD='new long password 123' php bin/admin-password.php
 */

use ManasFresh\Core\Config;
use ManasFresh\Core\Database;
use ManasFresh\Services\AdminAuth;
use ManasFresh\Services\Audit;

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require dirname(__DIR__) . '/includes/bootstrap.php';

if (!Config::exists()) {
    fwrite(STDERR, "Not configured.\n");
    exit(1);
}
$email = strtolower(trim((string) getenv('MF_RESET_ADMIN_EMAIL')));
$password = (string) getenv('MF_RESET_ADMIN_PASSWORD');
if ($email === '' || $password === '') {
    fwrite(STDERR, "Set MF_RESET_ADMIN_EMAIL and MF_RESET_ADMIN_PASSWORD in the environment.\n");
    exit(1);
}
if (($err = AdminAuth::validatePassword($password)) !== null) {
    fwrite(STDERR, $err . "\n");
    exit(1);
}
$admin = Database::fetch('SELECT * FROM users WHERE email = ? AND is_admin = 1', [$email]);
if (!$admin) {
    fwrite(STDERR, "No admin with that email.\n");
    exit(1);
}
AdminAuth::setPassword((int) $admin['id'], $password, null);
Audit::log(null, 'admin.password_reset_cli', 'user', (int) $admin['id'], null, ['email' => $email]);
echo "Password updated. All sessions of this admin were signed out.\n";
