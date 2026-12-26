<?php
declare(strict_types=1);

require dirname(__DIR__) . '/includes/bootstrap.php';

use ManasFresh\Core\Request;
use ManasFresh\Core\Settings;
use ManasFresh\Core\Url;
use ManasFresh\Http\AdminPage;
use ManasFresh\Services\Content;

$admin = AdminPage::start();
$pages = [
    'about_us_content' => 'About us',
    'privacy_policy_content' => 'Privacy Policy',
    'terms_content' => 'Terms & Conditions',
    'refund_policy_content' => 'Cancellation & Refund Policy',
    'shipping_policy_content' => 'Shipping Policy',
    'account_deletion_content' => 'Account Deletion',
];
$key = Request::get('key') ?: 'about_us_content';
if (!isset($pages[$key])) {
    $key = 'about_us_content';
}
if (Request::isPost()) {
    AdminPage::action(static fn() => Content::savePage($admin, $key, Request::post('content')), 'Page saved.', Url::to('admin/pages.php', ['key' => $key]));
}
AdminPage::render('pages', ['pages' => $pages, 'key' => $key, 'content' => Settings::str($key)], ['title' => 'Pages', 'active' => 'pages']);
