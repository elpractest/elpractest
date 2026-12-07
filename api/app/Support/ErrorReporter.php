<?php

namespace App\Support;

use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Tiny SDK-free GlitchTip/Sentry reporter. Off when GLITCHTIP_DSN is empty.
 *
 * PII rule: students' answers and emails must never leave. We therefore send
 * no request body, query string, headers, cookies, user object or local
 * variables — only the exception class, a masked message, the stack
 * (file:line:function) and the route path with ids masked.
 */
class ErrorReporter
{
    /** Exceptions that are normal control flow, not bugs. */
    private const IGNORED = [
        \Illuminate\Validation\ValidationException::class,
        \Illuminate\Auth\AuthenticationException::class,
        \Illuminate\Auth\Access\AuthorizationException::class,
        \Illuminate\Database\Eloquent\ModelNotFoundException::class,
        \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface::class,
        \Illuminate\Session\TokenMismatchException::class,
    ];

    public static function mask(string $text): string
    {
        $text = preg_replace('/[A-Za-z0-9._%+\-]+@[A-Za-z0-9.\-]+\.[A-Za-z]{2,}/', '[email]', $text);
        $text = preg_replace('/\b(?:Bearer\s+)?[A-Za-z0-9_\-]{32,}\b/', '[token]', $text);
        $text = preg_replace('/\d{5,}/', '[num]', $text);
        // SQL bindings / quoted literals can carry answers or names.
        $text = preg_replace("/'[^']+'/", "'[str]'", $text);
        return mb_substr($text, 0, 500);
    }

    public static function maskPath(string $path): string
    {
        return preg_replace('#/\d+(?=/|$)#', '/{id}', '/' . ltrim($path, '/'));
    }

    /** @return array{key:string,project:string,host:string}|null */
    public static function parseDsn(string $dsn): ?array
    {
        $p = parse_url($dsn);
        if (! $p || empty($p['user']) || empty($p['host']) || empty($p['path'])) {
            return null;
        }
        $scheme = $p['scheme'] ?? 'https';
        $host = $scheme . '://' . $p['host'] . (isset($p['port']) ? ':' . $p['port'] : '');
        return ['key' => $p['user'], 'project' => trim($p['path'], '/'), 'host' => $host];
    }

    public static function ignored(Throwable $e): bool
    {
        foreach (self::IGNORED as $class) {
            if ($e instanceof $class) {
                return true;
            }
        }
        return false;
    }

    /** Build the event payload (no network). */
    public static function buildEvent(Throwable $e, ?string $path = null): array
    {
        $frames = [];
        foreach (array_reverse($e->getTrace()) as $t) {
            $frames[] = [
                'filename' => self::relative($t['file'] ?? '[internal]'),
                'lineno' => $t['line'] ?? 0,
                'function' => ($t['class'] ?? '') . ($t['type'] ?? '') . ($t['function'] ?? ''),
            ];
        }
        $frames[] = ['filename' => self::relative($e->getFile()), 'lineno' => $e->getLine(), 'function' => '(thrown)'];

        $event = [
            'event_id' => bin2hex(random_bytes(16)),
            'timestamp' => gmdate('Y-m-d\TH:i:s'),
            'platform' => 'php',
            'level' => 'error',
            'logger' => 'laravel',
            'server_name' => 'practest-api',
            'environment' => config('glitchtip.environment'),
            'exception' => ['values' => [[
                'type' => get_class($e),
                'value' => self::mask($e->getMessage()),
                'stacktrace' => ['frames' => array_slice($frames, -40)],
            ]]],
        ];
        if (config('glitchtip.release')) {
            $event['release'] = config('glitchtip.release');
        }
        if ($path !== null) {
            $event['request'] = ['url' => self::maskPath($path)];
            $event['tags'] = ['route' => self::maskPath($path)];
        }
        return $event;
    }

    private static function relative(string $file): string
    {
        $base = base_path() . DIRECTORY_SEPARATOR;
        return str_starts_with($file, $base) ? str_replace(chr(92), '/', substr($file, strlen($base))) : basename($file);
    }

    public static function capture(Throwable $e): void
    {
        $dsn = (string) config('glitchtip.dsn');
        if ($dsn === '' || self::ignored($e)) {
            return;
        }
        $parsed = self::parseDsn($dsn);
        if (! $parsed) {
            return;
        }
        try {
            $path = app()->runningInConsole() ? null : request()->path();
            $event = self::buildEvent($e, $path);
            self::send($parsed, $event);
        } catch (Throwable) {
            // Reporting must never break the request.
        }
    }

    private static function send(array $parsed, array $event): void
    {
        $auth = 'Sentry sentry_version=7, sentry_client=practest-php/1.0, sentry_key=' . $parsed['key'];
        Http::timeout(3)->withHeaders(['X-Sentry-Auth' => $auth])
            ->asJson()
            ->post($parsed['host'] . '/api/' . $parsed['project'] . '/store/', $event);
    }
}
