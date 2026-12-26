<?php
declare(strict_types=1);

namespace ManasFresh\Http;

use ManasFresh\Core\ApiException;
use ManasFresh\Core\Auth;
use ManasFresh\Core\Config;
use ManasFresh\Core\Csrf;
use ManasFresh\Core\ErrorHandler;
use ManasFresh\Core\Request;
use ManasFresh\Core\SecurityHeaders;
use ManasFresh\Core\Session;
use ManasFresh\Core\Url;

/**
 * Admin panel bootstrap: MFADMIN session, sign-in check (2 h idle timeout), CSRF on every POST,
 * flash messages, layout. Forms call service classes directly (not the API).
 */
final class AdminPage
{
    private static ?array $admin = null;

    public static function start(bool $requireLogin = true): ?array
    {
        ErrorHandler::useJson(false);
        if (!Config::isInstalled()) {
            header('Location: ' . Url::to('install/'));
            exit;
        }
        Session::start(Session::ADMIN);
        SecurityHeaders::send(false);
        header('Cache-Control: no-store');
        header('X-Robots-Tag: noindex, nofollow');
        if (Request::isPost() && !Csrf::check(Request::post('_csrf'))) {
            Session::flash('danger', 'Your session expired. Please try again.');
            self::redirect(Url::current());
        }
        self::$admin = Auth::admin();
        if ($requireLogin && self::$admin === null) {
            self::redirect(Url::to('admin/login.php', ['next' => Url::current()]));
        }
        return self::$admin;
    }

    public static function admin(): array
    {
        if (self::$admin === null) {
            throw ApiException::unauthenticated();
        }
        return self::$admin;
    }

    public static function redirect(string $to): never
    {
        header('Location: ' . $to);
        exit;
    }

    public static function back(string $fallback = 'admin/'): never
    {
        $ref = Request::post('_back') ?: Url::current();
        self::redirect(Url::safeNext($ref, $fallback));
    }

    /**
     * Run a POST action: success -> flash + redirect; ApiException -> flash error (+ field errors).
     */
    public static function action(callable $fn, string $successMessage, ?string $redirect = null): never
    {
        try {
            $res = $fn();
            if (is_string($res) && $res !== '') {
                $successMessage = $res;
            }
            Session::flash('success', $successMessage);
        } catch (ApiException $e) {
            $msg = $e->getMessage();
            if ($e->errors) {
                $msg .= ' ' . implode(' ', array_map(static fn($k, $v) => ucfirst(str_replace('_', ' ', (string) $k)) . ': ' . $v, array_keys($e->errors), $e->errors));
            }
            Session::flash('danger', $msg);
            Session::set('_old', $_POST);
        }
        if ($redirect !== null) {
            self::redirect($redirect);
        }
        self::back();
    }

    public static function old(string $key, mixed $default = ''): mixed
    {
        $old = Session::get('_old_view');
        return is_array($old) && array_key_exists($key, $old) ? $old[$key] : $default;
    }

    /**
     * @param array{title?:string,active?:string,bare?:bool} $meta
     */
    public static function render(string $view, array $vars = [], array $meta = []): never
    {
        $old = Session::get('_old');
        Session::remove('_old');
        Session::set('_old_view', is_array($old) ? $old : []);
        $file = MF_ROOT . '/includes/views/admin/' . $view . '.php';
        $admin = self::$admin;
        $content = (static function (string $__file, array $__vars) use ($admin): string {
            extract($__vars, EXTR_SKIP);
            ob_start();
            require $__file;
            return (string) ob_get_clean();
        })($file, $vars);
        $flash = Session::takeFlash();
        Session::remove('_old_view');
        require MF_ROOT . '/includes/views/admin/layout.php';
        exit;
    }

    public static function notFound(string $msg = 'Not found.'): never
    {
        http_response_code(404);
        self::render('message', ['heading' => 'Not found', 'text' => $msg], ['title' => 'Not found']);
    }
}
