<?php

declare(strict_types=1);

namespace Kanboard\Plugin\Plumb\Test;

use Kanboard\Core\Plugin\Hook;
use Kanboard\Plugin\Plumb\Audit\ActorKind;
use Kanboard\Plugin\Plumb\Audit\AuditCursor;
use Kanboard\Plugin\Plumb\Audit\AuditEvent;
use Kanboard\Plugin\Plumb\Audit\AuditFilter;
use Kanboard\Plugin\Plumb\Audit\AuditRecord;
use Kanboard\Plugin\Plumb\Audit\AuditStream;
use Kanboard\Plugin\Plumb\Audit\StreamRegistry;
use Kanboard\Plugin\Plumb\Audit\Via;
use Kanboard\Plugin\Plumb\Audit\WriteMode;
use Kanboard\Plugin\Plumb\Test\Fixtures\MemoryStream;
use PHPUnit\Framework\Attributes\DataProvider;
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
            self::callback(fn (array $context): bool => $context === [
                'exception_class' => \RuntimeException::class,
                'message' => 'Stream unavailable',
            ]),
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
        $middle = $this->event(15);
        $earlierTie = $this->event(20);
        $laterTie = $this->event(20);
        $newest = $this->event(30);
        foreach ([
            $earlierTie,
            $newest,
            $older,
            $laterTie,
            $middle,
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

        $firstPage = $stream->events(7, $filter, AuditCursor::start(), 2);
        self::assertSame([$newest, $laterTie], array_column($firstPage, 'event'));

        $secondPage = $stream->events(7, $filter, AuditCursor::after(end($firstPage)), 2);
        self::assertSame([$earlierTie, $middle], array_column($secondPage, 'event'));
        self::assertGreaterThan($secondPage[0]->id, $firstPage[1]->id);

        $thirdPage = $stream->events(7, $filter, AuditCursor::after(end($secondPage)), 2);
        self::assertSame([$older], array_column($thirdPage, 'event'));
        self::assertSame([], $stream->events(7, $filter, AuditCursor::after(end($thirdPage)), 2));
        self::assertSame(['memory.changed', 'memory.other'], $stream->eventNames());
    }

    /** @dataProvider invalidRecordIds */
    #[DataProvider('invalidRecordIds')]
    public function testRecordRejectsNonPositiveId(int $id): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new AuditRecord($id, $this->event(10));
    }

    public static function invalidRecordIds(): array
    {
        return [
            'zero' => [0],
            'negative' => [-1],
        ];
    }

    public function testStreamDefinesMaximumPageSize(): void
    {
        self::assertSame(200, AuditStream::PAGE_MAX);
    }

    /** @dataProvider pageLimits */
    #[DataProvider('pageLimits')]
    public function testStreamClampsPageLimit(int $limit, int $matchCount, int $expectedCount): void
    {
        $stream = new MemoryStream('memory');
        for ($index = 0; $index < $matchCount; ++$index) {
            $stream->append($this->event(10));
        }

        self::assertCount($expectedCount, $stream->events(7, new AuditFilter(), AuditCursor::start(), $limit));
    }

    public static function pageLimits(): array
    {
        return [
            'zero' => [0, 5, 1],
            'negative' => [-1, 5, 1],
            'one' => [1, 5, 1],
            'all matches' => [5, 5, 5],
            'more than all matches' => [6, 5, 5],
            'above maximum' => [201, 205, 200],
        ];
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

    public function testLogsAScrubbedControlFreeExceptionMessage(): void
    {
        $hook = new Hook();
        $hook->on(StreamRegistry::HOOK, fn () => throw new \RuntimeException("db down password=hunter2\nFORGED line\e[2J \u{202E}rev\u{061C} \u{2028}x \xFF"));
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())->method('warning')->with(
            self::isType('string'),
            self::callback(function (array $context): bool {
                self::assertSame(\RuntimeException::class, $context['exception_class']);
                self::assertStringNotContainsString('hunter2', $context['message']);
                self::assertDoesNotMatchRegularExpression('/[\x00-\x1F\x7F]/', $context['message']);
                self::assertSame(1, preg_match('//u', $context['message']), 'valid UTF-8');
                self::assertDoesNotMatchRegularExpression('/[\p{Cc}\p{Bidi_Control}\x{2028}\x{2029}]/u', $context['message']);
                self::assertArrayNotHasKey('exception', $context);
                return true;
            }),
        );

        self::assertSame([], (new StreamRegistry($hook, $logger))->all());
    }

    public static function invalidStreamIds(): iterable
    {
        yield 'newline' => ["vault\nFORGED"];
        yield 'uppercase' => ['Vault'];
        yield 'empty' => [''];
        yield 'too long' => [str_repeat('a', 33)];
    }

    /** @dataProvider invalidStreamIds */
    #[DataProvider('invalidStreamIds')]
    public function testSkipsInvalidStreamIdsWithoutLoggingThem(string $id): void
    {
        $hook = new Hook();
        $valid = new MemoryStream('valid');
        $hook->on(StreamRegistry::HOOK, fn () => new MemoryStream($id));
        $hook->on(StreamRegistry::HOOK, fn () => $valid);
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())->method('warning')->with(
            self::isType('string'),
            self::callback(fn (array $context): bool => $context === []),
        );

        self::assertSame(['valid' => $valid], (new StreamRegistry($hook, $logger))->all());
    }
}
