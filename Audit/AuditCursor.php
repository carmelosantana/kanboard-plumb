<?php

declare(strict_types=1);

namespace Kanboard\Plugin\Plumb\Audit;

/** An exclusive bound ordered by creation time, then the stream's row ID. */
final readonly class AuditCursor
{
    public function __construct(
        public ?int $createdAt = null,
        public ?int $id = null,
    ) {
    }

    public static function start(): self
    {
        return new self();
    }

    public static function after(AuditRecord $r): self
    {
        return new self($r->event->createdAt, $r->id);
    }
}
