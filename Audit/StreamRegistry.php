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

    /** Scrubbed, valid UTF-8, free of controls and bidi controls, at most 500 characters, so a formatter cannot be tricked into forging lines. */
    private static function safeMessage(string $message): string
    {
        $text = mb_scrub(Scrub::text($message), 'UTF-8');
        $clean = (string) preg_replace('/[\p{Cc}\p{Bidi_Control}\p{Zl}\p{Zp}]/u', ' ', $text);
        return mb_strimwidth($clean, 0, 500, '', 'UTF-8');
    }
}
