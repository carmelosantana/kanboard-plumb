<?php

declare(strict_types=1);

namespace Kanboard\Plugin\Plumb\Support;

use PDO;
use PicoDb\Database;
use Throwable;

final class PruneClaim
{
    /**
     * The $prune callback runs inside the claim's transaction.
     * It must never start, commit or roll back a transaction on this connection.
     */
    public static function once(Database $db, string $key, int $intervalSeconds, int $now, callable $prune): bool
    {
        $pdo = $db->getConnection();
        // Housekeeping must never roll back a transaction owned by the caller.
        if ($pdo->inTransaction()) {
            return false;
        }

        $option = $db->escapeIdentifier('option');
        $value = $db->escapeIdentifier('value');
        $query = $pdo->prepare("SELECT $value FROM settings WHERE $option = ?");
        $query->execute([$key]);
        $lastPruned = $query->fetchColumn();
        $query->closeCursor();
        if ($lastPruned !== false && (int) $lastPruned > $now - $intervalSeconds) {
            return false;
        }

        // The claim and the prune commit together so a failed prune can be retried.
        $pdo->beginTransaction();
        try {
            if ($lastPruned === false) {
                $insert = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql'
                    ? "INSERT IGNORE INTO settings ($option, $value) VALUES (?, ?)"
                    : "INSERT INTO settings ($option, $value) VALUES (?, ?) ON CONFLICT ($option) DO NOTHING";
                $claim = $pdo->prepare($insert);
                $claim->execute([$key, (string) $now]);
            } else {
                $claim = $pdo->prepare("UPDATE settings SET $value = ? WHERE $option = ? AND $value = ?");
                $claim->execute([(string) $now, $key, $lastPruned]);
            }

            $claimed = $claim->rowCount() === 1;
            if ($claimed) {
                $prune();
            }
            $pdo->commit();

            return $claimed;
        } catch (Throwable $error) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $error;
        }
    }
}
