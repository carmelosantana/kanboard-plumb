<?php

declare(strict_types=1);

namespace Kanboard\Plugin\Plumb\Support;

final class Scrub
{
    public const MASK = '[redacted]';

    private const CREDENTIAL_FIELDS = ['api_access_token', 'password', 'twofactor_secret', 'token'];
    private const MAX_DEPTH = 32;

    /** Shorter configured values are too likely to be ordinary text. */
    public const MIN_LITERAL = 3;

    /** pattern => replacement, applied in order. */
    private const RULES = [
        // (Proxy-)Authorization: scheme and credentials, to end of line. The key may be quoted (JSON).
        '/(?<![A-Za-z-])((?:proxy-)?authorization)["\']?\s*[:=][^\r\n]*/i' => '$1='.self::MASK,
        // URL userinfo: scheme://user:pass@host.
        '~\b([a-z][a-z0-9+.-]*://)[^/\s@]+@~i' => '$1'.self::MASK.'@',
        // SMTP AUTH with an initial response.
        '/\b(AUTH\s+(?:PLAIN|LOGIN|CRAM-MD5|XOAUTH2))[ \t]+[^\r\n]+/i' => '$1 '.self::MASK,
        // A bare base64 line answering a 334 challenge (AUTH LOGIN username/password, CRAM-MD5 response).
        '~(\b334\b[^\r\n]*\r?\n)([<>]?[ \t]*)[A-Za-z0-9+/]+={0,2}[ \t]*(?=\r?\n|$)~' => '$1$2'.self::MASK,
        // key: value / key=value. The key may be quoted (JSON) and compound when it ends in a listed word after a
        // `_`/`-` or a camelCase hump (access_token, x-api-key, authToken), never mid-word (bypass, superuser).
        // Prefix segments are bounded and each ends in a fixed separator or before an upper-case letter, so
        // backtracking stays small. The value is bare or quoted (a backslash escapes the next character, so `\"` does
        // not end it); an unterminated quote runs to end of line. Possessive quantifiers keep a long quoted value
        // from exhausting PCRE's JIT stack (which would blank the whole message).
        '/(?<![A-Za-z0-9_-])((?:[A-Za-z0-9]{1,32}[_-]|[A-Z]?[a-z0-9]{1,32}(?=[A-Z])){0,4}'
            .'(?i:password|passwd|pass|pwd|secret|token|api[_-]?key|credentials?|username|user))'
            .'["\']?\s*[:=]\s*("(?:[^"\\\\\r\n]++|\\\\.)*+"?|\'(?:[^\'\\\\\r\n]++|\\\\.)*+\'?|\S+)/' => '$1='.self::MASK,
    ];

    /** @param list<string> $literals Configured secrets to replace wherever they appear. */
    public static function text(string $s, array $literals = []): string
    {
        $literals = array_values(array_unique(array_filter(
            array_map('strval', $literals),
            fn (string $v) => strlen($v) >= self::MIN_LITERAL
        )));
        usort($literals, fn ($a, $b) => strlen($b) <=> strlen($a));

        if ($literals !== []) {
            $s = str_replace($literals, self::MASK, $s);
        }
        foreach (self::RULES as $pattern => $replacement) {
            $s = (string) preg_replace($pattern, $replacement, $s);
        }
        return $s;
    }

    /** @param list<string> $literals Configured secrets to replace in string values. */
    public static function fields(mixed $value, array $literals = []): mixed
    {
        $ancestors = [];
        return self::scrubValue($value, $literals, $ancestors, 0);
    }

    /**
     * @param list<string> $literals
     * @param array<int, true> $ancestors
     */
    private static function scrubValue(mixed $value, array $literals, array &$ancestors, int $depth): mixed
    {
        if ($depth > self::MAX_DEPTH) {
            return self::MASK;
        }

        if ($value instanceof \DateTimeInterface) {
            return $value;
        }
        if ($value instanceof \BackedEnum) {
            $value = $value->value;
        } elseif ($value instanceof \UnitEnum) {
            $value = $value->name;
        }

        if (is_object($value)) {
            $id = spl_object_id($value);
            if (isset($ancestors[$id])) {
                return self::MASK;
            }

            $ancestors[$id] = true;
            try {
                if ($value instanceof \JsonSerializable) {
                    return self::scrubValue($value->jsonSerialize(), $literals, $ancestors, $depth + 1);
                }

                return self::scrubValue(get_object_vars($value), $literals, $ancestors, $depth);
            } finally {
                unset($ancestors[$id]);
            }
        }

        if (is_string($value)) {
            return self::text($value, $literals);
        }

        if (! is_array($value)) {
            return $value;
        }

        $scrubbed = [];
        foreach ($value as $key => $child) {
            if (is_string($key) && in_array(strtolower($key), self::CREDENTIAL_FIELDS, true)) {
                continue;
            }

            $scrubbed[$key] = self::scrubValue($child, $literals, $ancestors, $depth + 1);
        }

        return $scrubbed;
    }
}
