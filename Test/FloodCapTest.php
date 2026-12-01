<?php

declare(strict_types=1);

namespace Kanboard\Plugin\Plumb\Test;

use InvalidArgumentException;
use Kanboard\Plugin\Plumb\Support\FloodCap;
use KanboardTests\units\Base;
use PDO;
use PicoDb\Database;

require_once 'tests/units/Base.php';

final class FloodCapTest extends Base
{
    private const ROWS = [1 => 'login.failure', 'other', 'login.failure', 'login.failure', 'login.failure', 'login.failure', 'other'];

    public function testKeepsOnlyTheNewestRowsOfTheSpecifiedEvent(): void
    {
        $db = $this->container['db'];
        $this->seedAuditTable($db);

        FloodCap::keepNewest($db, 'plumb_test_audit', 'event', 'login.failure', 3);
        FloodCap::keepNewest($db, 'plumb_test_audit', 'event', 'login.failure', 3);

        self::assertSame([2 => 'other', 4 => 'login.failure', 5 => 'login.failure', 6 => 'login.failure', 7 => 'other'], $this->auditRows($db));
    }

    /** @dataProvider invalidCaps */
    public function testRejectsNonPositiveCapsWithoutDeletingRows(int $cap): void
    {
        $db = $this->container['db'];
        $this->seedAuditTable($db);

        $this->expectException(InvalidArgumentException::class);
        try {
            FloodCap::keepNewest($db, 'plumb_test_audit', 'event', 'login.failure', $cap);
        } finally {
            self::assertSame(self::ROWS, $this->auditRows($db));
        }
    }

    public static function invalidCaps(): array
    {
        return ['zero' => [0], 'negative' => [-1]];
    }

    /** @dataProvider invalidIdentifiers */
    public function testRejectsInvalidIdentifiersBeforeQuerying(string $table, string $column): void
    {
        $db = $this->createMock(Database::class);
        $db->expects(self::never())->method('table');
        $db->expects(self::never())->method('getConnection');

        $this->expectException(InvalidArgumentException::class);
        FloodCap::keepNewest($db, $table, $column, 'login.failure', 3);
    }

    public static function invalidIdentifiers(): array
    {
        return [
            'invalid table' => ['audit; DROP TABLE users', 'event'],
            'invalid column' => ['plumb_test_audit', "event\n"],
            'overlong column' => ['plumb_test_audit', str_repeat('a', 64)],
        ];
    }

    private function seedAuditTable(Database $db): void
    {
        $pdo = $db->getConnection();
        $eventColumn = $db->escapeIdentifier('event');
        $pdo->exec("CREATE TEMPORARY TABLE plumb_test_audit (id INTEGER PRIMARY KEY, $eventColumn VARCHAR(40) NOT NULL)");
        $insert = $pdo->prepare("INSERT INTO plumb_test_audit (id, $eventColumn) VALUES (?, ?)");
        foreach (self::ROWS as $id => $event) {
            $insert->execute([$id, $event]);
        }
    }

    private function auditRows(Database $db): array
    {
        $eventColumn = $db->escapeIdentifier('event');
        return $db->getConnection()->query("SELECT id, $eventColumn FROM plumb_test_audit ORDER BY id")->fetchAll(PDO::FETCH_KEY_PAIR);
    }
}
