<?php
declare(strict_types=1);

namespace ManasFresh\Http;

use ManasFresh\Core\ApiException;
use ManasFresh\Core\Auth;
use ManasFresh\Core\Config;
use ManasFresh\Core\Csrf;
use ManasFresh\Core\ErrorHandler;
use ManasFresh\Core\IndianStates;
use ManasFresh\Core\SecurityHeaders;
use ManasFresh\Core\Session;
use ManasFresh\Core\Settings;
use ManasFresh\Core\Url;
use ManasFresh\Services\Cart;
use ManasFresh\Services\Otp;

/** Storefront and customer-account page bootstrap + layout rendering. */
final class Page
{
    private static array $opts = [];

    /**
     * @param array{auth?:bool,maintenance_exempt?:bool,account?:bool} $opts
     */
    public static function start(array $opts = []): void
    {
        self::$opts = $opts;
        ErrorHandler::useJson(false);
        if (!Config::isInstalled()) {
            header('Location: ' . Url::to('install/'));
            exit;
        }
        Session::start(Session::CUSTOMER);
        $firebase = Otp::mode() === 'firebase';
        SecurityHeaders::send($firebase);
        header('Cache-Control: private, no-cache');
        if (Settings::bool('maintenance_mode') && empty($opts['maintenance_exempt'])) {
            $admin = Auth::adminSignedInElsewhere();
            Session::start(Session::CUSTOMER);
            if (!$admin) {
                http_response_code(503);
                header('Retry-After: 600');
                self::render('store/maintenance', [], ['title' => 'Under maintenance', 'noindex' => true, 'bare' => true]);
                exit;
            }
        }
        if (!empty($opts['account']) && !Settings::bool('customer_panel_enabled', true)) {
            http_response_code(503);
            self::render('store/message', ['heading' => 'Account area unavailable', 'text' => 'The customer account area is temporarily unavailable. Please try again later.'], ['title' => 'Unavailable', 'noindex' => true]);
            exit;
        }
        if (!empty($opts['auth']) && Auth::customer() === null) {
            header('Location: ' . Url::to('login.php', ['next' => Url::current()]));
            exit;
        }
    }

    public static function notFound(string $message = 'The page you are looking for does not exist.'): never
    {
        http_response_code(404);
        self::render('store/message', ['heading' => 'Page not found', 'text' => $message], ['title' => 'Not found', 'noindex' => true]);
        exit;
    }

    /** Client config for assets/js (read from a non-executable JSON script tag; CSP-safe). */
    public static function clientConfig(): array
    {
        $user = Auth::customer();
        $mode = Otp::mode();
        return [
            'base' => Url::basePath(),
            'api' => Url::to('api/'),
            'csrf' => Csrf::token(),
            'user' => $user ? ['id' => (int) $user['id'], 'name' => $user['name'], 'phone' => $user['phone']] : null,
            'site_name' => Settings::str('site_name', 'ManasFresh'),
            'currency_symbol' => Settings::str('currency_symbol', '₹'),
            'otp_mode' => $mode,
            'otp_resend_cooldown_seconds' => Settings::int('otp_resend_cooldown_seconds', 60),
            'firebase' => $mode === 'firebase' ? [
                'apiKey' => Settings::str('firebase_web_api_key'),
                'authDomain' => Settings::str('firebase_auth_domain'),
                'projectId' => Settings::str('firebase_project_id'),
                'appId' => Settings::str('firebase_app_id'),
            ] : null,
            'states' => IndianStates::asList(),
        ];
    }

    /**
     * Render a view inside the storefront layout.
     *
     * @param array{title?:string,description?:string,canonical?:string,noindex?:bool,jsonld?:array,page?:string,bare?:bool} $meta
     */
    public static function render(string $view, array $vars = [], array $meta = []): void
    {
        $file = MF_ROOT . '/includes/views/' . $view . '.php';
        if (!is_file($file)) {
            throw new \RuntimeException('View not found: ' . $view);
        }
        $content = (static function (string $__file, array $__vars): string {
            extract($__vars, EXTR_SKIP);
            ob_start();
            require $__file;
            return (string) ob_get_clean();
        })($file, $vars);
        $user = null;
        $cartCount = 0;
        try {
            $user = Auth::customer();
            $cartCount = $user ? Cart::count((int) $user['id']) : 0;
        } catch (\Throwable) {
        }
        $site = [
            'name' => Settings::str('site_name', 'ManasFresh'),
            'tagline' => Settings::str('site_tagline'),
            'address' => Settings::str('site_address'),
            'email' => Settings::str('site_email'),
            'phone' => Settings::str('site_phone'),
            'seller_legal_name' => Settings::str('seller_legal_name'),
            'seller_address' => Settings::str('seller_address'),
            'seller_gstin' => Settings::str('seller_gstin'),
            'grievance_name' => Settings::str('grievance_officer_name'),
            'grievance_email' => Settings::str('grievance_officer_email'),
            'grievance_phone' => Settings::str('grievance_officer_phone'),
            'maintenance' => Settings::bool('maintenance_mode'),
        ];
        $config = self::clientConfig();
        require MF_ROOT . '/includes/views/store/layout.php';
    }

    /** Render an ApiException as a page (storefront). */
    public static function error(ApiException $e): never
    {
        http_response_code($e->status);
        self::render('store/message', ['heading' => $e->status === 404 ? 'Not found' : 'Something is not right', 'text' => $e->getMessage()], ['title' => 'Error', 'noindex' => true]);
        exit;
    }
}
