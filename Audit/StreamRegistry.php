<?php

declare(strict_types=1);

namespace Kanboard\Plugin\Plumb\Audit;

use Kanboard\Core\Plugin\Hook;
use Kanboard\Plugin\Plumb\Support\Scrub;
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
                $this->logger->warning('Audit stream discovery failed', [
                    'exception_class' => $exception::class,
                    'message' => self::safeMessage($exception->getMessage()),
                ]);
                continue;
            }

            if ($id === null) {
                $this->logger->warning('Audit stream listener returned an invalid result');
                continue;
            }

            if (preg_match('/^[a-z0-9_-]{1,32}$/D', $id) !== 1) {
                $this->logger->warning('Audit stream listener returned an invalid stream ID');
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

    /** Scrubbed, single-line, at most 500 characters, so a formatter cannot be tricked into forging lines. */
    private static function safeMessage(string $message): string
    {
        $clean = (string) preg_replace('/[\x00-\x1F\x7F]|\xC2[\x80-\x9F]|\xE2\x80[\xA8\xA9]/', ' ', Scrub::text($message));
        return mb_strimwidth($clean, 0, 500, '', 'UTF-8');
    }
}
