<?php

declare(strict_types=1);

namespace Kanboard\Plugin\Plumb\Support;

final class Details
{
    public const MAX = 4096;

    public static function encode(array $details): string
    {
        $scrubbed = Scrub::fields($details);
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
