<?php
declare(strict_types=1);

namespace ManasFresh\Http;

use ManasFresh\Core\ApiException;
use ManasFresh\Core\Auth;
use ManasFresh\Core\Config;
use ManasFresh\Core\Csrf;
use ManasFresh\Core\ErrorHandler;
use ManasFresh\Core\Logger;
use ManasFresh\Core\Request;
use ManasFresh\Core\SecurityHeaders;
use ManasFresh\Core\Session;
use ManasFresh\Core\Settings;

/**
 * Every api/*.php file calls Api::run(). Responsibilities:
 * JSON envelope (never 204), method check (405), maintenance (503), session + CSRF on mutations,
 * auth (401), body size (413), errors -> stable error_code.
 */
final class Api
{
    public const MAX_JSON_BYTES = 65536;

    public static function envelope(bool $success, string $message, mixed $data, ?string $errorCode, ?array $errors = null): array
    {
        $out = ['success' => $success, 'message' => $message, 'data' => $success ? ($data ?? (object) []) : null, 'error_code' => $errorCode];
        if ($errors !== null) {
            $out['errors'] = (object) $errors;
        }
        return $out;
    }

    /**
     * @param array{methods:list<string>,auth?:bool|list<string>,maintenance_exempt?:bool,max_bytes?:int} $opts
     *        auth: true = signed-in customer for every method, or a list of methods that need auth
     * @param callable(ApiContext):mixed $handler returns the `data` payload
     */
    public static function run(array $opts, callable $handler): never
    {
        ErrorHandler::useJson(true);
        $method = Request::method();
        $status = 200;
        $headers = [];
        try {
            if (!Config::isInstalled()) {
                throw new ApiException(503, 'NOT_INSTALLED', 'The store is not installed yet.');
            }
            Session::start(Session::CUSTOMER);
            $methods = array_map('strtoupper', $opts['methods']);
            if ($method === 'OPTIONS' || !in_array($method, $methods, true)) {
                $headers['Allow'] = implode(', ', $methods);
                throw new ApiException(405, 'METHOD_NOT_ALLOWED', 'Method not allowed.');
            }
            if (Settings::bool('maintenance_mode') && empty($opts['maintenance_exempt'])) {
                $peek = Auth::adminSignedInElsewhere();
                Session::start(Session::CUSTOMER);
                if (!$peek) {
                    $headers['Retry-After'] = '600';
                    throw new ApiException(503, 'MAINTENANCE_MODE', Settings::str('maintenance_message', 'We are updating the store. Please check back soon.'));
                }
            }
            $len = (int) ($_SERVER['CONTENT_LENGTH'] ?? 0);
            $max = $opts['max_bytes'] ?? self::MAX_JSON_BYTES;
            if ($len > $max) {
                throw new ApiException(413, 'PAYLOAD_TOO_LARGE', 'The request is too large.');
            }
            if ($method !== 'GET' && $method !== 'HEAD') {
                Csrf::verifyRequest();
            }
            $auth = $opts['auth'] ?? false;
            if ($auth === true || (is_array($auth) && in_array($method, $auth, true))) {
                Auth::requireCustomer();
            }
            $ctx = new ApiContext($method);
            $data = $handler($ctx);
            $status = $ctx->status;
            $body = self::envelope(true, $ctx->message, $data, null);
        } catch (ReplayResponse $r) {
            $status = $r->status;
            $body = $r->body;
            $headers['Idempotent-Replayed'] = 'true';
        } catch (ApiException $e) {
            $status = $e->status;
            $headers += $e->headers;
            $body = self::envelope(false, $e->getMessage(), null, $e->errorCode, $e->errors !== [] || $e->status === 422 ? $e->errors : null);
        } catch (\Throwable $e) {
            Logger::error('api error', ['type' => $e::class, 'error' => $e->getMessage(), 'file' => $e->getFile(), 'line' => $e->getLine()]);
            $status = 500;
            $debug = Config::environment() === 'development';
            $body = self::envelope(false, $debug ? $e->getMessage() : 'Something went wrong. Please try again.', null, 'SERVER_ERROR');
            $body['request_id'] = Logger::requestId();
        }
        self::send($status, $body, $headers);
    }

    public static function send(int $status, array $body, array $headers = []): never
    {
        if (!headers_sent()) {
            http_response_code($status);
            header('Content-Type: application/json; charset=utf-8');
            header('Cache-Control: no-store');
            SecurityHeaders::send(false);
            foreach ($headers as $k => $v) {
                header($k . ': ' . $v);
            }
        }
        echo json_encode($body, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION);
        if (defined('MF_TESTING_NO_EXIT')) {
            throw new \RuntimeException('__API_EXIT__');
        }
        exit;
    }
}
