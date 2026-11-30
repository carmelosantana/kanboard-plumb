<?php

declare(strict_types=1);

namespace Kanboard\Plugin\Plumb\Support;

final class Retention
{
    public static function clamp(int $days, int $min, int $max, int $default): int
    {
        return $days < $min ? $default : min($days, $max);
    }
}
