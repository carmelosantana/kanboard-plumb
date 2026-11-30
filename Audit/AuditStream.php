<?php

declare(strict_types=1);

namespace Kanboard\Plugin\Plumb\Audit;

interface AuditStream
{
    public function id(): string;

    public function label(): string;

    public function retentionDays(): int;

    public function adminOnly(): bool;

    /**
     * Apply the stream's visibility rule for the viewer before limiting the results.
     * Return matching records strictly below the cursor in descending order
     * by event creation time, then row ID.
     *
     * @return list<AuditRecord>
     */
    public function events(int $viewerId, AuditFilter $f, AuditCursor $c, int $limit): array;

    /** @return list<string> */
    public function eventNames(): array;
}
