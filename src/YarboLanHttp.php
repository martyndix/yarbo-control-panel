<?php

declare(strict_types=1);

namespace Yarbo;

/**
 * Short LAN HTTP helper for Shelly and HTTP switches.
 * Supports Basic and Digest (MD5 or SHA-256), including challenge-first auth.
 */
final class YarboLanHttp
{
    /** @var callable|null */
    private static $transport = null;

    public static function setTransport(?callable $transport): void
    {
        self::$transport = $transport;
    }

    public static function normalizeUrl(string $url): string
    {
        $url = trim($url);
        if ($url === '' || !preg_match('#^https?://#i', $url)) {
            return '';
        }
        $parts = parse_url($url);
        if (!is_array($parts) || empty($parts['host'])) {
            return '';
        }
        $scheme = strtolower((string) ($parts['scheme'] ?? 'http'));
        if ($scheme !== 'http' && $scheme !== 'https') {
            return '';
        }

        return $url;
    }

    /**
     * @param array{
     *   username?: string,
     *   password?: string,
     *   send_immediately?: bool,
     *   timeout?: float,
     *   headers?: list<string>,
     *   body?: ?string,
     *   verify_ssl?: bool
     * } $opts
     * @return array{ok: bool, status: int, body: string, headers: array<string, string>, error: string}
     */
    public static function request(string $method, string $url, array $opts = []): array
    {
        $url = self::normalizeUrl($url);
        if ($url === '') {
            return self::fail(0, 'Enter an http or https URL');
        }
        $method = strtoupper(trim($method)) ?: 'GET';
        $user = (string) ($opts['username'] ?? '');
        $pass = (string) ($opts['password'] ?? '');
        $immediate = !empty($opts['send_immediately']);
        $headers = is_array($opts['headers'] ?? null) ? $opts['headers'] : [];
        if ($immediate && $user !== '') {
            $headers[] = 'Authorization: Basic ' . base64_encode($user . ':' . $pass);
        }
        $first = self::once($method, $url, $headers, $opts);
        if ($first['status'] !== 401 || $user === '') {
            return $first;
        }
        $challenge = (string) ($first['headers']['www-authenticate'] ?? '');
        $auth = self::authorization($challenge, $method, $url, $user, $pass);
        if ($auth === '') {
            $auth = 'Basic ' . base64_encode($user . ':' . $pass);
        }
        $retryHeaders = array_values(array_filter(
            $headers,
            static fn (string $h): bool => !str_starts_with(strtolower($h), 'authorization:')
        ));
        $retryHeaders[] = 'Authorization: ' . $auth;

        return self::once($method, $url, $retryHeaders, $opts);
    }

    /**
     * @param list<string> $headers
     * @param array<string, mixed> $opts
     * @return array{ok: bool, status: int, body: string, headers: array<string, string>, error: string}
     */
    private static function once(string $method, string $url, array $headers, array $opts): array
    {
        if (self::$transport !== null) {
            $got = (self::$transport)($method, $url, $headers, $opts['body'] ?? null);
            if (!is_array($got)) {
                return self::fail(0, 'Bad test transport');
            }

            return [
                'ok' => !empty($got['ok']),
                'status' => (int) ($got['status'] ?? 0),
                'body' => (string) ($got['body'] ?? ''),
                'headers' => self::lowerHeaders(is_array($got['headers'] ?? null) ? $got['headers'] : []),
                'error' => (string) ($got['error'] ?? ''),
            ];
        }
        if (!function_exists('curl_init')) {
            return self::fail(0, 'PHP curl is required');
        }
        $ch = curl_init($url);
        if ($ch === false) {
            return self::fail(0, 'Could not start request');
        }
        $timeout = (float) ($opts['timeout'] ?? 4.0);
        $verify = !empty($opts['verify_ssl']);
        $rawHeaders = [];
        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_TIMEOUT => max(1, (int) ceil($timeout)),
            CURLOPT_CONNECTTIMEOUT => 2,
            CURLOPT_SSL_VERIFYPEER => $verify,
            CURLOPT_SSL_VERIFYHOST => $verify ? 2 : 0,
            CURLOPT_HEADERFUNCTION => static function ($ch, string $line) use (&$rawHeaders): int {
                $rawHeaders[] = $line;

                return strlen($line);
            },
        ]);
        if (isset($opts['body']) && is_string($opts['body']) && $opts['body'] !== '') {
            curl_setopt($ch, CURLOPT_POSTFIELDS, $opts['body']);
        }
        $raw = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);
        if (!is_string($raw)) {
            return self::fail($status, $err !== '' ? $err : 'No response');
        }
        $ok = $status >= 200 && $status < 300;

        return [
            'ok' => $ok,
            'status' => $status,
            'body' => $raw,
            'headers' => self::parseHeaderLines($rawHeaders),
            'error' => $ok ? '' : ($status > 0 ? 'HTTP ' . $status : ($err !== '' ? $err : 'Request failed')),
        ];
    }

    private static function authorization(string $challenge, string $method, string $url, string $user, string $pass): string
    {
        $challenge = trim($challenge);
        if ($challenge === '') {
            return '';
        }
        if (stripos($challenge, 'Digest') === 0) {
            return self::digestHeader($challenge, $method, $url, $user, $pass);
        }
        if (stripos($challenge, 'Basic') === 0) {
            return 'Basic ' . base64_encode($user . ':' . $pass);
        }

        return '';
    }

    private static function digestHeader(string $challenge, string $method, string $url, string $user, string $pass): string
    {
        $params = [];
        if (preg_match_all('/(\w+)=(?:"([^"]*)"|([^,\s]+))/', $challenge, $matches, PREG_SET_ORDER)) {
            foreach ($matches as $match) {
                $params[strtolower($match[1])] = $match[2] !== '' ? $match[2] : ($match[3] ?? '');
            }
        }
        $realm = (string) ($params['realm'] ?? '');
        $nonce = (string) ($params['nonce'] ?? '');
        if ($realm === '' || $nonce === '') {
            return '';
        }
        $algo = strtoupper((string) ($params['algorithm'] ?? 'MD5'));
        $hash = str_contains($algo, 'SHA-256') || str_contains($algo, 'SHA256') ? 'sha256' : 'md5';
        $qop = (string) ($params['qop'] ?? '');
        if (str_contains($qop, ',')) {
            $qop = 'auth';
        }
        $parts = parse_url($url);
        $uri = (string) ($parts['path'] ?? '/');
        if (!empty($parts['query'])) {
            $uri .= '?' . $parts['query'];
        }
        $ha1 = hash($hash, $user . ':' . $realm . ':' . $pass);
        $ha2 = hash($hash, $method . ':' . $uri);
        $nc = '00000001';
        $cnonce = bin2hex(random_bytes(8));
        if ($qop !== '') {
            $response = hash($hash, $ha1 . ':' . $nonce . ':' . $nc . ':' . $cnonce . ':' . $qop . ':' . $ha2);
        } else {
            $response = hash($hash, $ha1 . ':' . $nonce . ':' . $ha2);
        }
        $header = 'Digest username="' . $user . '", realm="' . $realm . '", nonce="' . $nonce . '", uri="' . $uri . '", response="' . $response . '"';
        if ($qop !== '') {
            $header .= ', qop=' . $qop . ', nc=' . $nc . ', cnonce="' . $cnonce . '"';
        }
        if (!empty($params['opaque'])) {
            $header .= ', opaque="' . $params['opaque'] . '"';
        }
        if (!empty($params['algorithm'])) {
            $header .= ', algorithm=' . $params['algorithm'];
        }

        return $header;
    }

    /**
     * @param list<string> $lines
     * @return array<string, string>
     */
    private static function parseHeaderLines(array $lines): array
    {
        $out = [];
        foreach ($lines as $line) {
            $line = trim($line);
            if ($line === '' || !str_contains($line, ':')) {
                continue;
            }
            [$name, $value] = explode(':', $line, 2);
            $out[strtolower(trim($name))] = trim($value);
        }

        return $out;
    }

    /**
     * @param array<string, mixed> $headers
     * @return array<string, string>
     */
    private static function lowerHeaders(array $headers): array
    {
        $out = [];
        foreach ($headers as $name => $value) {
            $out[strtolower((string) $name)] = (string) $value;
        }

        return $out;
    }

    /**
     * @return array{ok: bool, status: int, body: string, headers: array<string, string>, error: string}
     */
    private static function fail(int $status, string $error): array
    {
        return ['ok' => false, 'status' => $status, 'body' => '', 'headers' => [], 'error' => $error];
    }
}
