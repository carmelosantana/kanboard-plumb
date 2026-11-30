<?php

declare(strict_types=1);

namespace Kanboard\Plugin\Plumb\Test;

use Kanboard\Core\Plugin\Hook;
use Kanboard\Plugin\Plumb\Audit\ActorKind;
use Kanboard\Plugin\Plumb\Audit\AuditCursor;
use Kanboard\Plugin\Plumb\Audit\AuditEvent;
use Kanboard\Plugin\Plumb\Audit\AuditFilter;
use Kanboard\Plugin\Plumb\Audit\StreamRegistry;
use Kanboard\Plugin\Plumb\Audit\Via;
use Kanboard\Plugin\Plumb\Audit\WriteMode;
use Kanboard\Plugin\Plumb\Test\Fixtures\MemoryStream;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

require_once __DIR__ . '/fixtures/MemoryStream.php';

final class StreamRegistryTest extends TestCase
{
    public function testCollectsStreamsById(): void
    {
        self::assertSame('plumb:audit.streams', StreamRegistry::HOOK);
        $hook = new Hook();
        $first = new MemoryStream('first');
        $second = new MemoryStream('second');
        $hook->on(StreamRegistry::HOOK, fn () => $first);
        $hook->on(StreamRegistry::HOOK, fn () => $second);

        $registry = new StreamRegistry($hook, new NullLogger());

        self::assertSame(['first' => $first, 'second' => $second], $registry->all());
    }

    public function testSkipsAndLogsThrowingListener(): void
    {
        $hook = new Hook();
        $first = new MemoryStream('first');
        $second = new MemoryStream('second');
        $exception = new \RuntimeException('Stream unavailable');
        $hook->on(StreamRegistry::HOOK, fn () => $first);
        $hook->on(StreamRegistry::HOOK, fn () => throw $exception);
        $hook->on(StreamRegistry::HOOK, fn () => $second);
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())->method('warning')->with(
            self::isType('string'),
            self::callback(fn (array $context): bool => ($context['exception'] ?? null) === $exception),
        );

        self::assertSame(['first' => $first, 'second' => $second], (new StreamRegistry($hook, $logger))->all());
    }

    public function testSkipsAndLogsNonStreamResult(): void
    {
        $hook = new Hook();
        $stream = new MemoryStream('first');
        $hook->on(StreamRegistry::HOOK, fn () => 'invalid');
        $hook->on(StreamRegistry::HOOK, fn () => $stream);
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())->method('warning');

        self::assertSame(['first' => $stream], (new StreamRegistry($hook, $logger))->all());
    }

    public function testKeepsFirstStreamAndLogsDuplicateId(): void
    {
        $hook = new Hook();
        $first = new MemoryStream('same');
        $duplicate = new MemoryStream('same');
        $hook->on(StreamRegistry::HOOK, fn () => $first);
        $hook->on(StreamRegistry::HOOK, fn () => $duplicate);
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())->method('warning');

        self::assertSame(['same' => $first], (new StreamRegistry($hook, $logger))->all());
    }

    public function testStreamFiltersAndPagesEventsNewestFirst(): void
    {
        $stream = new MemoryStream('memory');
        self::assertSame(WriteMode::BestEffort, $stream->mode());
        $older = $this->event(10);
        $earlierTie = $this->event(20);
        $laterTie = $this->event(20);
        $newest = $this->event(30);
        foreach ([
            $earlierTie, // Row ID 0
            $newest,
            $older,
            $laterTie, // Row ID 3
            $this->event(20, name: 'memory.other'),
            $this->event(20, actorId: 8),
            $this->event(20, subjectType: 'project'),
            $this->event(20, subjectId: '2'),
            $this->event(9),
            $this->event(31),
        ] as $event) {
            $stream->append($event);
        }
        $filter = new AuditFilter(event: 'memory.changed', actorId: 7, subjectType: 'task', subjectId: '1', from: 10, to: 30);

        self::assertSame([$newest, $laterTie, $earlierTie, $older], $stream->events(7, $filter, AuditCursor::start(), 10));
        self::assertSame([$newest, $laterTie], $stream->events(7, $filter, AuditCursor::start(), 2));
        self::assertSame([$earlierTie, $older], $stream->events(7, $filter, new AuditCursor(20, 3), 10));
        self::assertSame([$older], $stream->events(7, $filter, new AuditCursor(20, 0), 10));
        self::assertSame(['memory.changed', 'memory.other'], $stream->eventNames());
    }

    private function event(
        int $createdAt,
        string $name = 'memory.changed',
        int $actorId = 7,
        string $subjectType = 'task',
        string $subjectId = '1',
    ): AuditEvent {
        return new AuditEvent(
            stream: 'memory',
            event: $name,
            createdAt: $createdAt,
            actorId: $actorId,
            actorKind: ActorKind::Human,
            via: Via::Ui,
            subjectType: $subjectType,
            subjectId: $subjectId,
            projectId: null,
            outcome: null,
            correlationId: null,
            ip: null,
            uaFamily: null,
            details: [],
        );
    }
}
