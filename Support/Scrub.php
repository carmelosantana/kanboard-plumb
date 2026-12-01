<?php

declare(strict_types=1);

namespace Kanboard\Plugin\Plumb\Support;

final class Scrub
{
    public const MASK = '[redacted]';

    /**
     * Credential words, matched against a key's last component (`client_secret`, `authToken`, `refresh.token`) or its
     * last two (`private_key`, `sessionId`). Shared by text() and fields().
     */
    private const CREDENTIAL_WORDS = [
        'password', 'passwd', 'pass', 'pwd', 'secret', 'token', 'credential', 'credentials', 'authorization',
        'cookie', 'session', 'apikey', 'api_key', 'privatekey', 'private_key', 'sessionid', 'session_id',
    ];

    /** Text-only key words: user names are masked in messages but kept as structured fields. */
    private const TEXT_ONLY_WORDS = ['user', 'username'];

    private const MAX_DEPTH = 32;

    /** Well-known token shapes, redacted wherever they appear, before the key rules. */
    private const TOKEN_RULES = [
        // PEM private key blocks, to the END line or end of text.
        '/-----BEGIN [A-Z0-9 ]*PRIVATE KEY-----.*?(?:-----END [A-Z0-9 ]*PRIVATE KEY-----|\z)/s',
        // JWT / JWS: base64url header starting {" then payload and signature.
        '/\beyJ[A-Za-z0-9_-]++\.[A-Za-z0-9_-]++\.[A-Za-z0-9_-]*+/',
        // GitHub tokens.
        '/\b(?:gh[pousr]_[A-Za-z0-9]{30,}+|github_pat_[A-Za-z0-9_]{20,}+)/',
        // Stripe secret and restricted keys.
        '/\b[sr]k_(?:live|test)_[A-Za-z0-9]{8,}+/',
        // Slack tokens.
        '/\bxox[abposr]-[A-Za-z0-9-]{10,}+/',
        // AWS access key ids.
        '/\b(?:AKIA|ASIA)[0-9A-Z]{16}\b/',
        // Google API keys.
        '/\bAIza[0-9A-Za-z_-]{35}/',
        // OpenAI / Anthropic style keys.
        '/\bsk-(?:[A-Za-z0-9]{2,8}-){0,3}[A-Za-z0-9_-]{20,}+/',
    ];

    /** Shorter configured values are too likely to be ordinary text. */
    public const MIN_LITERAL = 3;

    /** pattern => replacement, applied in order. */
    private const RULES = [
        // (Proxy-)Authorization: scheme and credentials, to end of line. The key may be quoted (JSON).
        '/(?<![A-Za-z-])((?:proxy-)?authorization|(?:set-)?cookie)["\']?\s*[:=][^\r\n]*/i' => '$1='.self::MASK,
        // Bearer credentials outside an Authorization header.
        '/\b(Bearer)[ \t]+[A-Za-z0-9._~+\/=-]{8,}+/i' => '$1 '.self::MASK,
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
            .'(?i:password|passwd|pass|pwd|secret|token|api[_-]?key|private[_-]?key|credentials?|session(?:[_-]?id)?'
            .'|username|user))'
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
        foreach (self::TOKEN_RULES as $pattern) {
            $s = (string) preg_replace($pattern, self::MASK, $s);
        }
        foreach (self::RULES as $pattern => $replacement) {
            $s = (string) preg_replace($pattern, $replacement, $s);
        }
        return $s;
    }

    /**
     * True when a field name is a credential: its last component, or its last two joined, is a credential word.
     * Components split on `_`, `-`, `.`, spaces and camelCase humps, ignoring case (`APIKey` is `api` + `key`).
     */
    public static function isCredentialKey(string $key): bool
    {
        return self::endsInWord($key, self::CREDENTIAL_WORDS);
    }

    /** @param list<string> $words */
    private static function endsInWord(string $key, array $words): bool
    {
        $spaced = (string) preg_replace('/(?<=[a-z0-9])(?=[A-Z])|(?<=[A-Z])(?=[A-Z][a-z])/', ' ', $key);
        $parts = preg_split('/[\s_.-]+/', strtolower($spaced), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $count = count($parts);
        if ($count === 0) {
            return false;
        }
        if (in_array($parts[$count - 1], $words, true)) {
            return true;
        }
        return $count > 1 && in_array($parts[$count - 2].'_'.$parts[$count - 1], $words, true);
    }

    /** @param list<string> $literals Configured secrets to replace in string values and keys. */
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
            if (is_string($key)) {
                if (self::isCredentialKey($key)) {
                    continue;
                }
                $key = self::text($key, $literals);
                if (array_key_exists($key, $scrubbed)) {
                    continue;
                }
            }

            $scrubbed[$key] = self::scrubValue($child, $literals, $ancestors, $depth + 1);
        }

        return $scrubbed;
    }
}
