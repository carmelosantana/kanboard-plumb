<?php

declare(strict_types=1);

namespace Kanboard\Plugin\Plumb\Test\Fixtures;

use Kanboard\Plugin\Plumb\Audit\AuditCursor;
use Kanboard\Plugin\Plumb\Audit\AuditEvent;
use Kanboard\Plugin\Plumb\Audit\AuditFilter;
use Kanboard\Plugin\Plumb\Audit\AuditSink;
use Kanboard\Plugin\Plumb\Audit\AuditStream;
use Kanboard\Plugin\Plumb\Audit\WriteMode;

final class MemoryStream implements AuditStream, AuditSink
{
    /** @var array<int, AuditEvent> */
    private array $events = [];

    public function __construct(private readonly string $streamId)
    {
    }

    public function id(): string
    {
        return $this->streamId;
    }

    public function label(): string
    {
        return ucfirst($this->streamId);
    }

    public function retentionDays(): int
    {
        return 30;
    }

    public function adminOnly(): bool
    {
        return false;
    }

    public function mode(): WriteMode
    {
        return WriteMode::BestEffort;
    }

    public function append(AuditEvent $e): void
    {
        $this->events[] = $e;
    }

    /** @return list<AuditEvent> */
    public function events(int $viewerId, AuditFilter $f, AuditCursor $c, int $limit): array
    {
        $matching = [];
        foreach ($this->events as $id => $event) {
            if (($f->event !== null && $event->event !== $f->event)
                || ($f->actorId !== null && $event->actorId !== $f->actorId)
                || ($f->subjectType !== null && $event->subjectType !== $f->subjectType)
                || ($f->subjectId !== null && $event->subjectId !== $f->subjectId)
                || ($f->from !== null && $event->createdAt < $f->from)
                || ($f->to !== null && $event->createdAt > $f->to)
            ) {
                continue;
            }

            $position = [$event->createdAt, $id];
            if ($c->createdAt === null || $position < [$c->createdAt, $c->id ?? PHP_INT_MIN]) {
                $matching[$id] = $position;
            }
        }

        arsort($matching, SORT_REGULAR);
        $ids = array_slice(array_keys($matching), 0, $limit);

        return array_map(fn (int $id): AuditEvent => $this->events[$id], $ids);
    }

    /** @return list<string> */
    public function eventNames(): array
    {
        return array_values(array_unique(array_column($this->events, 'event')));
    }
}
