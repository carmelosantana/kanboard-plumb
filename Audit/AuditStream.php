<?php

declare(strict_types=1);

namespace Kanboard\Plugin\Plumb\Audit;

interface AuditStream
{
    public const PAGE_MAX = 200;

    public function id(): string;

    public function label(): string;

    public function retentionDays(): int;

    public function adminOnly(): bool;

    /**
     * Apply the stream's visibility rule for the viewer before limiting the results.
     * Return matching records strictly below the cursor in descending order
     * by event creation time, then row ID.
     * Clamp $limit to 1..self::PAGE_MAX, using 1 for non-positive values.
     *
     * @return list<AuditRecord>
     */
    public function events(int $viewerId, AuditFilter $f, AuditCursor $c, int $limit): array;

    /** @return list<string> */
    public function eventNames(): array;
}
