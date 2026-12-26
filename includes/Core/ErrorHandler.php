<?php
declare(strict_types=1);

namespace ManasFresh\Core;

/**
 * Converts PHP warnings to exceptions and renders a safe 500 (JSON for the API, HTML elsewhere).
 * Error details are shown only in development.
 */
final class ErrorHandler
{
    private static bool $registered = false;
    private static bool $json = false;

    public static function register(): void
    {
        if (self::$registered) {
            return;
        }
        self::$registered = true;
        ini_set('display_errors', '0');
        error_reporting(E_ALL);
        set_error_handler(static function (int $severity, string $message, string $file = '', int $line = 0): bool {
            if (!(error_reporting() & $severity)) {
                return false; // silenced with @
            }
            if (in_array($severity, [E_DEPRECATED, E_USER_DEPRECATED, E_NOTICE, E_USER_NOTICE], true)) {
                Logger::warning('php notice', ['message' => $message, 'file' => $file, 'line' => $line]);
                return true;
            }
            throw new \ErrorException($message, 0, $severity, $file, $line);
        });
        set_exception_handler([self::class, 'handle']);
    }

    public static function useJson(bool $json = true): void
    {
        self::$json = $json;
    }

    public static function handle(\Throwable $e): void
    {
        Logger::error('uncaught exception', [
            'type' => $e::class,
            'error' => $e->getMessage(),
            'file' => $e->getFile(),
            'line' => $e->getLine(),
        ]);
        if (PHP_SAPI === 'cli') {
            fwrite(STDERR, 'Error: ' . $e->getMessage() . PHP_EOL);
            exit(1);
        }
        $debug = false;
        try {
            $debug = Config::environment() === 'development';
        } catch (\Throwable) {
        }
        if (!headers_sent()) {
            http_response_code(500);
        }
        if (self::$json) {
            if (!headers_sent()) {
                header('Content-Type: application/json; charset=utf-8');
            }
            echo json_encode([
                'success' => false,
                'message' => $debug ? $e->getMessage() : 'Something went wrong. Please try again.',
                'data' => null,
                'error_code' => 'SERVER_ERROR',
                'request_id' => Logger::requestId(),
            ]);
            return;
        }
        if (!headers_sent()) {
            header('Content-Type: text/html; charset=utf-8');
        }
        $msg = $debug ? htmlspecialchars($e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine(), ENT_QUOTES) : 'Something went wrong. Please try again.';
        echo '<!doctype html><html lang="en"><head><meta charset="utf-8"><title>Error</title></head><body>'
            . '<h1>Server error</h1><p>' . $msg . '</p><p>Reference: ' . htmlspecialchars(Logger::requestId()) . '</p></body></html>';
    }
}
