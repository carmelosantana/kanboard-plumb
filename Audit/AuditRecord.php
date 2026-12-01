<?php

declare(strict_types=1);

namespace Kanboard\Plugin\Plumb\Audit;

use InvalidArgumentException;

final readonly class AuditRecord
{
    public function __construct(public int $id, public AuditEvent $event)
    {
        if ($id < 1) {
            throw new InvalidArgumentException('Audit record id must be positive');
        }
    }
}
