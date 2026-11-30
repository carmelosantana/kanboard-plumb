<?php

declare(strict_types=1);

namespace Kanboard\Plugin\Plumb\Test\Fixtures;

use Kanboard\Plugin\Plumb\Audit\AuditCursor;
use Kanboard\Plugin\Plumb\Audit\AuditEvent;
use Kanboard\Plugin\Plumb\Audit\AuditFilter;
use Kanboard\Plugin\Plumb\Audit\AuditRecord;
use Kanboard\Plugin\Plumb\Audit\AuditSink;
use Kanboard\Plugin\Plumb\Audit\AuditStream;
use Kanboard\Plugin\Plumb\Audit\WriteMode;

final class MemoryStream implements AuditStream, AuditSink
{
    /** @var array<int, AuditRecord> */
    private array $records = [];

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
        $id = count($this->records) + 1;
        $this->records[$id] = new AuditRecord($id, $e);
    }

    /** @return list<AuditRecord> */
    public function events(int $viewerId, AuditFilter $f, AuditCursor $c, int $limit): array
    {
        $matching = [];
        foreach ($this->records as $record) {
            $event = $record->event;
            if (($f->event !== null && $event->event !== $f->event)
                || ($f->actorId !== null && $event->actorId !== $f->actorId)
                || ($f->subjectType !== null && $event->subjectType !== $f->subjectType)
                || ($f->subjectId !== null && $event->subjectId !== $f->subjectId)
                || ($f->from !== null && $event->createdAt < $f->from)
                || ($f->to !== null && $event->createdAt > $f->to)
            ) {
                continue;
            }

            $position = [$event->createdAt, $record->id];
            if ($c->createdAt === null || $position < [$c->createdAt, $c->id ?? PHP_INT_MIN]) {
                $matching[$record->id] = $position;
            }
        }

        arsort($matching, SORT_REGULAR);
        $ids = array_slice(array_keys($matching), 0, max(1, min($limit, AuditStream::PAGE_MAX)));

        return array_map(fn (int $id): AuditRecord => $this->records[$id], $ids);
    }

    /** @return list<string> */
    public function eventNames(): array
    {
        $names = array_map(fn (AuditRecord $record): string => $record->event->event, $this->records);

        return array_values(array_unique($names));
    }
}
