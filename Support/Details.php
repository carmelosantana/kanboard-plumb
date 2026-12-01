<?php

declare(strict_types=1);

namespace Kanboard\Plugin\Plumb\Support;

final class Details
{
    public const MAX = 4096;

    /** @param list<string> $literals Configured secrets to redact, as in Scrub::fields(). */
    public static function encode(array $details, array $literals = []): string
    {
        $scrubbed = Scrub::fields($details, $literals);
        $json = json_encode(
            $scrubbed ?: new \stdClass(),
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE
        );
        if ($json === false) {
            return '{}';
        }

        $bytes = strlen($json);
        if ($bytes > self::MAX) {
            return '{"_truncated":'.$bytes.'}';
        }

        return $json;
    }
}
