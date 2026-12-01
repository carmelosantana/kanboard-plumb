<?php

declare(strict_types=1);

namespace Kanboard\Plugin\Plumb\Audit;

/** Null fields impose no restriction. Time bounds are inclusive. */
final readonly class AuditFilter
{
    public function __construct(
        public ?string $event = null,
        public ?int $actorId = null,
        public ?string $subjectType = null,
        public ?string $subjectId = null,
        public ?int $from = null,
        public ?int $to = null,
    ) {
    }
}
