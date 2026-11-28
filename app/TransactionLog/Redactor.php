<?php

namespace App\TransactionLog;

/**
 * Nothing sensitive reaches the log: passwords, tokens, keys, signatures, cookies and the
 * Authorization header are masked before anything is stored. Customer data (names, phone
 * numbers, lead fields) is kept, because reading it is the point of the log; the page is
 * for super admins only.
 */
final class Redactor
{
    /** JSON / form field names whose value is hidden. */
    private const SENSITIVE_KEY = '/^(password|passwd|pwd|secret|token|authorization|auth|authkey|otp|pin|cvv|pan|aadhaar|aadhar|credentials?|signature|cookie|_token)$'
        .'|(^|[_\-.])(password|passwd|secret|token|otp|api_?key|private_?key|access_?key|client_?secret|auth_?key|authorization|signature)$'
        .'|^(api_?key|apikey|access_?key|private_?key|client_?secret|pan_?(no|number|card)|aadhaar_?(no|number)|aadhar_?(no|number)|card_?number|credit_?card)$/i';

    /** Extra names hidden in query strings (a Google API key is just ?key=). */
    private const SENSITIVE_QUERY = '/^(key|sig|code)$/i';

    private const SENSITIVE_HEADER = '/authorization|cookie|csrf|xsrf|signature|secret|token|api-?key|authkey/i';

    /** @return string e.g. "****a1b2" (or "[redacted]" for short values) */
    public static function mask(?string $value): string
    {
        $value = (string) $value;

        return mb_strlen($value) >= 12 ? '****'.mb_substr($value, -4) : '[redacted]';
    }

    /**
     * @param  array<string, string|array<int, string>>  $headers
     * @return array<string, string>
     */
    public static function headers(array $headers): array
    {
        $out = [];
        foreach ($headers as $name => $value) {
            $value = is_array($value) ? implode(', ', array_map('strval', $value)) : (string) $value;
            if (preg_match(self::SENSITIVE_HEADER, (string) $name)) {
                // keep the scheme of Authorization ("Bearer ****abcd") so it is clear what kind of credential it was
                $out[$name] = preg_match('/^(Bearer|Basic|Token)\s+(.+)$/i', $value, $m) ? $m[1].' '.self::mask($m[2]) : self::mask($value);

                continue;
            }
            $out[$name] = mb_substr($value, 0, 1000);
        }

        return $out;
    }

    /** Query string parameters, with the sensitive ones hidden, as "a=1&token=[redacted]". */
    public static function query(array|string|null $query): ?string
    {
        if (is_string($query)) {
            parse_str($query, $query);
        }
        if (! $query) {
            return null;
        }
        $clean = [];
        foreach ($query as $k => $v) {
            $clean[$k] = (preg_match(self::SENSITIVE_KEY, (string) $k) || preg_match(self::SENSITIVE_QUERY, (string) $k))
                ? '[redacted]'
                : (is_array($v) ? self::maskValue($v) : (string) $v);
        }

        return rawurldecode(http_build_query($clean, '', '&', PHP_QUERY_RFC3986));
    }

    /**
     * A URL path with secrets hidden: route parameters called secret/token, and any
     * segment that looks like a long token.
     *
     * @param  array<string, mixed>  $routeParams
     */
    public static function path(string $path, array $routeParams = []): string
    {
        foreach ($routeParams as $name => $value) {
            if (is_scalar($value) && (string) $value !== '' && preg_match('/secret|token|key|signature|hash/i', (string) $name)) {
                $path = str_replace((string) $value, self::mask((string) $value), $path);
            }
        }
        $path = preg_replace_callback('~/([A-Za-z0-9_\-]{32,})(?=/|$)~', fn ($m) => '/'.self::mask($m[1]), $path);

        return mb_substr((string) $path, 0, 500);
    }

    /**
     * Mask and cut a body.
     *
     * @return array{text: ?string, truncated: bool, bytes: int}
     */
    public static function body(?string $raw, ?string $contentType, int $cap): array
    {
        $raw = (string) $raw;
        $bytes = strlen($raw);
        if ($bytes === 0) {
            return ['text' => null, 'truncated' => false, 'bytes' => 0];
        }
        if (! mb_check_encoding(mb_strcut($raw, 0, 4096, 'UTF-8'), 'UTF-8')) {
            return ['text' => "[binary, {$bytes} bytes]", 'truncated' => false, 'bytes' => $bytes];
        }

        $ct = strtolower((string) $contentType);
        $first = ltrim(mb_strcut($raw, 0, 64, 'UTF-8'))[0] ?? '';
        $text = null;

        if ($bytes <= 1048576 && (str_contains($ct, 'json') || $first === '{' || $first === '[')) {
            $data = json_decode($raw, true);
            if (is_array($data)) {
                $text = json_encode(self::maskValue($data), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
            }
        } elseif ($bytes <= 1048576 && str_contains($ct, 'x-www-form-urlencoded')) {
            parse_str($raw, $form);
            $text = json_encode(self::maskValue($form), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
        }
        $text ??= self::scrub($raw);

        $truncated = strlen($text) > $cap;
        if ($truncated) {
            $text = mb_strcut($text, 0, $cap, 'UTF-8');
        }

        return ['text' => $text, 'truncated' => $truncated, 'bytes' => $bytes];
    }

    /** Hide sensitive fields anywhere inside decoded JSON / form data. */
    public static function maskValue(mixed $data, int $depth = 0): mixed
    {
        if (! is_array($data)) {
            return is_string($data) ? self::scrubShort($data) : $data;
        }
        if ($depth > 12) {
            return '[…]';
        }
        foreach ($data as $k => $v) {
            if (is_string($k) && preg_match(self::SENSITIVE_KEY, $k)) {
                $data[$k] = '[redacted]';

                continue;
            }
            $data[$k] = self::maskValue($v, $depth + 1);
        }

        return $data;
    }

    /** Free text: bearer tokens, "password": "x" pairs and PAN numbers. */
    public static function scrub(string $text): string
    {
        $text = preg_replace('/Bearer\s+[A-Za-z0-9._~+\/=\-]{12,}/', 'Bearer [redacted]', $text) ?? $text;
        $text = preg_replace(
            '/("?(?:password|passwd|secret|client_secret|token|access_token|refresh_token|api_?key|authorization)"?\s*[:=]\s*)("[^"]*"|[^\s&,;]+)/i',
            '$1"[redacted]"',
            $text
        ) ?? $text;

        return preg_replace('/\b[A-Z]{3}[ABCFGHLJPT][A-Z]\d{4}[A-Z]\b/', '[PAN]', $text) ?? $text;
    }

    /** A value inside JSON: only look at short strings, so big payloads stay cheap. */
    private static function scrubShort(string $v): string
    {
        $len = strlen($v);
        if ($len < 10 || $len > 2000) {
            return $v;
        }

        return (str_contains($v, 'Bearer ') || preg_match('/[A-Z]{5}\d{4}[A-Z]/', $v)) ? self::scrub($v) : $v;
    }
}
