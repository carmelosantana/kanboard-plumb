<?php

declare(strict_types=1);

namespace Kanboard\Plugin\Plumb\Audit;

interface AuditSink
{
    public function mode(): WriteMode;

    /**
     * Transactional sinks use the caller's transaction and throw on failure.
     * Best-effort sinks log failures and return.
     */
    public function append(AuditEvent $e): void;
}
