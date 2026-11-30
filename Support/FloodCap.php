<?php

declare(strict_types=1);

namespace Kanboard\Plugin\Plumb\Support;

use InvalidArgumentException;
use PicoDb\Database;

final class FloodCap
{
    private const IDENTIFIER = '/\A[a-z_][a-z0-9_]{0,62}\z/';

    public static function keepNewest(Database $db, string $table, string $eventColumn, string $event, int $n): void
    {
        if (!preg_match(self::IDENTIFIER, $table) || !preg_match(self::IDENTIFIER, $eventColumn)) {
            throw new InvalidArgumentException('Invalid table or event column name');
        }
        if ($n < 1) {
            throw new InvalidArgumentException('The row cap must be at least 1');
        }

        $cutoff = $db->table($table)
            ->eq($eventColumn, $event)
            ->desc('id')
            ->offset($n)
            ->findOneColumn('id');

        if ($cutoff !== null && $cutoff !== false) {
            $db->table($table)->eq($eventColumn, $event)->lte('id', (int) $cutoff)->remove();
        }
    }
}
