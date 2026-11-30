<?php

declare(strict_types=1);

namespace Kanboard\Plugin\Plumb\Audit;

use Kanboard\Core\Plugin\Hook;
use Psr\Log\LoggerInterface;
use Throwable;

final class StreamRegistry
{
    public const HOOK = 'plumb:audit.streams';

    public function __construct(
        private readonly Hook $hook,
        private readonly LoggerInterface $logger,
    ) {
    }

    /** @return array<array-key, AuditStream> */
    public function all(): array
    {
        $streams = [];
        foreach ($this->hook->getListeners(self::HOOK) as $listener) {
            try {
                $stream = $listener();
                $id = $stream instanceof AuditStream ? $stream->id() : null;
            } catch (Throwable $exception) {
                $this->logger->warning('Audit stream discovery failed', ['exception' => $exception]);
                continue;
            }

            if ($id === null) {
                $this->logger->warning('Audit stream listener returned an invalid result');
                continue;
            }

            if (isset($streams[$id])) {
                $this->logger->warning('Duplicate audit stream ID', ['id' => $id]);
                continue;
            }

            $streams[$id] = $stream;
        }

        return $streams;
    }
}
