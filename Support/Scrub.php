<?php

declare(strict_types=1);

namespace Kanboard\Plugin\Plumb\Support;

final class Scrub
{
    public const MASK = '[redacted]';

    /** Returned by text() when a pattern fails (PCRE limits), so nothing unscrubbed or empty is stored. */
    public const FAILED = '[redacted: scrub failed]';

    /**
     * Credential words for fields. A key is a credential when its canonical form ends in one of these (`clientsecret`,
     * `authToken`, `aws_secret_access_key`) or its last component is one of SHORT_CREDENTIAL_WORDS. Lookalike
     * non-ASCII letters match conservatively; see isCredentialKey().
     */
    private const CREDENTIAL_WORDS = [
        'password', 'passwd', 'passphrase', 'secret', 'token', 'credential', 'credentials', 'authorization', 'cookie',
        'session', 'sessionid', 'apikey', 'privatekey', 'accesskey', 'secretkey', 'signingkey', 'encryptionkey',
    ];

    /** Too short to match as a suffix (`bypass`, `compass`), so they match only a whole last component. */
    private const SHORT_CREDENTIAL_WORDS = ['pass', 'pwd'];

    /**
     * Latin lookalikes from Cyrillic and Greek (a UTS #39 confusables subset), mapped to ASCII before matching. NFKC
     * already folds fullwidth and other compatibility forms.
     */
    private const CONFUSABLES = [
        // Cyrillic lower case.
        'а' => 'a', 'в' => 'b', 'е' => 'e', 'ё' => 'e', 'з' => '3', 'і' => 'i', 'ї' => 'i', 'ј' => 'j', 'к' => 'k',
        'м' => 'm', 'н' => 'h', 'о' => 'o', 'р' => 'p', 'с' => 'c', 'т' => 't', 'у' => 'y', 'х' => 'x', 'ѕ' => 's',
        'ԁ' => 'd', 'ԛ' => 'q', 'ԝ' => 'w', 'ѡ' => 'w', 'һ' => 'h', 'ӏ' => 'l', 'ɡ' => 'g',
        // Cyrillic upper case.
        'А' => 'a', 'В' => 'b', 'Е' => 'e', 'Ё' => 'e', 'І' => 'i', 'Ї' => 'i', 'Ј' => 'j', 'К' => 'k', 'М' => 'm',
        'Н' => 'h', 'О' => 'o', 'Р' => 'p', 'С' => 'c', 'Т' => 't', 'У' => 'y', 'Х' => 'x', 'Ѕ' => 's', 'Ԛ' => 'q',
        'Ԝ' => 'w', 'Ӏ' => 'l',
        // Greek.
        'α' => 'a', 'β' => 'b', 'ε' => 'e', 'ι' => 'i', 'κ' => 'k', 'ν' => 'v', 'ο' => 'o', 'ρ' => 'p', 'τ' => 't',
        'υ' => 'u', 'χ' => 'x', 'γ' => 'y', 'ϲ' => 'c', 'ϳ' => 'j', 'Α' => 'a', 'Β' => 'b', 'Ε' => 'e', 'Ζ' => 'z',
        'Η' => 'h', 'Ι' => 'i', 'Κ' => 'k', 'Μ' => 'm', 'Ν' => 'n', 'Ο' => 'o', 'Ρ' => 'p', 'Τ' => 't', 'Υ' => 'y',
        'Χ' => 'x', 'Ϲ' => 'c',
        // Latin lookalikes.
        'ı' => 'i', 'ℓ' => 'l', 'ꜱ' => 's',
    ];

    private const MAX_DEPTH = 32;

    /** Well-known token shapes, redacted wherever they appear, before the key rules. */
    private const TOKEN_RULES = [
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
        // GitLab personal access tokens.
        '/\bglpat-[A-Za-z0-9_-]{20,}+/',
        // npm tokens.
        '/\bnpm_[A-Za-z0-9]{36}\b/',
        // SendGrid API keys.
        '/\bSG\.[A-Za-z0-9_-]{16,}+\.[A-Za-z0-9_-]{16,}+/',
        // Google OAuth access tokens.
        '/\bya29\.[A-Za-z0-9_-]{20,}+/',
        // PyPI API tokens.
        '/\bpypi-[A-Za-z0-9_-]{16,}+/',
        // Twilio API keys and account SIDs.
        '/\b(?:SK|AC)[0-9a-fA-F]{32}\b/',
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
            .'(?i:(?:secret[_-]?)?access[_-]?key|secret[_-]?key|signing[_-]?key|encryption[_-]?key|passphrase'
            .'|password|passwd|pass|pwd|secret|token|api[_-]?key|private[_-]?key|credentials?|session(?:[_-]?id)?'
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
        $s = self::redactPem($s);
        foreach (self::TOKEN_RULES as $pattern) {
            $s = preg_replace($pattern, self::MASK, $s);
            if ($s === null) {
                return self::FAILED;
            }
        }
        foreach (self::RULES as $pattern => $replacement) {
            $s = preg_replace($pattern, $replacement, $s);
            if ($s === null) {
                return self::FAILED;
            }
        }
        return $s;
    }

    /** PEM private key blocks, to their END line or the end of text, found with strpos so nothing backtracks. */
    private static function redactPem(string $s): string
    {
        $out = '';
        $offset = 0;
        while (($start = strpos($s, '-----BEGIN ', $offset)) !== false) {
            $labelStart = $start + 11;
            $labelEnd = strpos($s, '-----', $labelStart);
            if ($labelEnd === false) {
                break;
            }
            $label = substr($s, $labelStart, $labelEnd - $labelStart);
            if (strlen($label) > 64 || ! str_ends_with($label, 'PRIVATE KEY')) {
                // Resume one character past this BEGIN, so a malformed header cannot swallow a real one after it.
                $out .= substr($s, $offset, $start + 1 - $offset);
                $offset = $start + 1;
                continue;
            }

            $out .= substr($s, $offset, $start - $offset).self::MASK;
            $endMarker = '-----END '.$label.'-----';
            $end = strpos($s, $endMarker, $labelEnd + 5);
            if ($end === false) {
                return $out;
            }
            $offset = $end + strlen($endMarker);
        }

        return $out.substr($s, $offset);
    }

    /**
     * True when a field name is a credential. The name is canonicalized first: NFKC (when intl is loaded), format
     * characters such as zero-width spaces removed, camelCase humps and every non-alphanumeric treated as separators,
     * Cyrillic and Greek lookalikes mapped to ASCII (CONFUSABLES), lowercased. It is a credential when the joined
     * components end in a credential word, or the last component is a short one (`pass`, `pwd`). Invalid UTF-8 always
     * counts as a credential.
     */
    public static function isCredentialKey(string $key): bool
    {
        if (preg_match('//u', $key) !== 1) {
            return true;
        }
        if (class_exists(\Normalizer::class)) {
            $key = \Normalizer::normalize($key, \Normalizer::FORM_KC) ?: $key;
        }
        $key = (string) preg_replace('/\p{Cf}/u', '', $key);
        $spaced = (string) preg_replace('/(?<=[\p{Ll}\p{N}])(?=\p{Lu})|(?<=\p{Lu})(?=\p{Lu}\p{Ll})/u', ' ', $key);
        $skeleton = mb_strtolower(strtr($spaced, self::CONFUSABLES), 'UTF-8');
        $parts = preg_split('/[^\p{L}\p{N}]+/u', $skeleton, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        if ($parts === []) {
            return false;
        }

        $joined = implode('', $parts);
        foreach (self::CREDENTIAL_WORDS as $word) {
            if (str_ends_with($joined, $word)) {
                return true;
            }
        }

        return in_array($parts[count($parts) - 1], self::SHORT_CREDENTIAL_WORDS, true);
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
            // Subclasses may carry extra public properties; keep only the date.
            return $value::class === \DateTimeImmutable::class ? $value : \DateTimeImmutable::createFromInterface($value);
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
