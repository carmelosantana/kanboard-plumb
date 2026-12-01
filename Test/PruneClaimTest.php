<?php

declare(strict_types=1);

namespace Kanboard\Plugin\Plumb\Test;

use Kanboard\Plugin\Plumb\Support\PruneClaim;
use KanboardTests\units\Base;
use RuntimeException;

require_once 'tests/units/Base.php';

final class PruneClaimTest extends Base
{
    private const KEY = 'plumb_test_last_prune';
    private const INTERVAL = 3600;
    private const NOW = 1795996800;

    public function testClaimsAgainAtTheExactInterval(): void
    {
        $db = $this->container['db'];
        $runs = 0;
        $prune = static function () use (&$runs): void {
            ++$runs;
        };

        self::assertTrue(PruneClaim::once($db, self::KEY, self::INTERVAL, self::NOW, $prune));
        self::assertSame((string) self::NOW, $db->table('settings')->eq('option', self::KEY)->findOneColumn('value'));
        self::assertSame(1, $runs);

        self::assertFalse(PruneClaim::once($db, self::KEY, self::INTERVAL, self::NOW + 3599, $prune));
        self::assertSame(1, $runs);

        self::assertTrue(PruneClaim::once($db, self::KEY, self::INTERVAL, self::NOW + 3600, $prune));
        self::assertSame((string) (self::NOW + 3600), $db->table('settings')->eq('option', self::KEY)->findOneColumn('value'));
        self::assertSame(2, $runs);
    }

    public function testLeavesTheCallersTransactionOpen(): void
    {
        $db = $this->container['db'];
        $pdo = $db->getConnection();
        $pdo->beginTransaction();

        try {
            $prune = static fn () => self::fail('Prune ran inside the caller’s transaction');
            self::assertFalse(PruneClaim::once($db, self::KEY, self::INTERVAL, self::NOW, $prune));
            self::assertTrue($pdo->inTransaction());
            self::assertSame(0, $db->table('settings')->eq('option', self::KEY)->count());
        } finally {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
        }
    }

    public function testRollsBackTheClaimAndRethrowsThePruneError(): void
    {
        $db = $this->container['db'];
        $error = new RuntimeException('Prune failed');

        try {
            PruneClaim::once($db, self::KEY, self::INTERVAL, self::NOW, static fn () => throw $error);
            self::fail('Expected the prune error to be rethrown');
        } catch (RuntimeException $caught) {
            self::assertSame($error, $caught);
        }

        self::assertFalse($db->getConnection()->inTransaction());
        self::assertSame(0, $db->table('settings')->eq('option', self::KEY)->count());
        $runs = 0;
        $prune = static function () use (&$runs): void {
            ++$runs;
        };
        self::assertTrue(PruneClaim::once($db, self::KEY, self::INTERVAL, self::NOW, $prune));
        self::assertSame(1, $runs);
    }

    public function testRollsBackAnUpdatedClaimSoItCanBeRetried(): void
    {
        $db = $this->container['db'];
        $runs = 0;
        $prune = static function () use (&$runs): void {
            ++$runs;
        };
        self::assertTrue(PruneClaim::once($db, self::KEY, self::INTERVAL, self::NOW, $prune));

        $retryTime = self::NOW + self::INTERVAL;
        $error = new RuntimeException('Prune failed after updating the claim');
        try {
            PruneClaim::once($db, self::KEY, self::INTERVAL, $retryTime, static fn () => throw $error);
            self::fail('Expected the prune error to be rethrown');
        } catch (RuntimeException $caught) {
            self::assertSame($error, $caught);
        }

        self::assertFalse($db->getConnection()->inTransaction());
        self::assertSame((string) self::NOW, $db->table('settings')->eq('option', self::KEY)->findOneColumn('value'));
        self::assertTrue(PruneClaim::once($db, self::KEY, self::INTERVAL, $retryTime, $prune));
        self::assertSame((string) $retryTime, $db->table('settings')->eq('option', self::KEY)->findOneColumn('value'));
        self::assertSame(2, $runs);
    }
}
