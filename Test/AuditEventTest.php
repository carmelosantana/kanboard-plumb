<?php

declare(strict_types=1);

namespace Kanboard\Plugin\Plumb\Test;

use InvalidArgumentException;
use Kanboard\Plugin\Plumb\Audit\ActorKind;
use Kanboard\Plugin\Plumb\Audit\AuditEvent;
use Kanboard\Plugin\Plumb\Audit\Via;
use Kanboard\Plugin\Plumb\Audit\WriteMode;
use Kanboard\Plugin\Plumb\Support\Details;
use Kanboard\Plugin\Plumb\Support\Ip;
use Kanboard\Plugin\Plumb\Support\UserAgent;
use PHPUnit\Framework\TestCase;

final class AuditEventTest extends TestCase
{
    public function testActorKinds(): void
    {
        self::assertSame(['human', 'agent', 'system', 'server', 'public', 'cli'], array_column(ActorKind::cases(), 'value'));
    }

    public function testViaChannels(): void
    {
        self::assertSame(['ui', 'api', 'cli', 'mcp'], array_column(Via::cases(), 'value'));
    }

    public function testWriteModes(): void
    {
        self::assertSame([WriteMode::Transactional, WriteMode::BestEffort], WriteMode::cases());
        self::assertSame(WriteMode::Transactional, WriteMode::from(WriteMode::Transactional->value));
        self::assertSame(WriteMode::BestEffort, WriteMode::from(WriteMode::BestEffort->value));
    }

    public function testPreservesFieldsAtTheirLimits(): void
    {
        $stream = str_repeat('a', 30) . '_-';
        $event = $stream . '.change.' . str_repeat('x', 60);
        $fields = [
            'stream' => $stream,
            'event' => $event,
            'createdAt' => 1735689600,
            'actorId' => 42,
            'actorKind' => ActorKind::Human,
            'via' => Via::Ui,
            'subjectType' => str_repeat('t', 32),
            'subjectId' => str_repeat('é', 128),
            'projectId' => 7,
            'outcome' => str_repeat('o', 24),
            'correlationId' => str_repeat('c', 64),
            'ip' => Ip::truncate('192.0.2.123'),
            'uaFamily' => UserAgent::family('Mozilla/5.0 (X11; Linux) Chrome/125.0'),
            'details' => ['action' => 'login'],
        ];

        self::assertSame($fields, get_object_vars($this->event($fields)));
        self::assertTrue((new \ReflectionClass(AuditEvent::class))->isReadOnly());
    }

    public function testAcceptsTruncatedIpv6(): void
    {
        $ip = Ip::truncate('2001:db8:1:2::3');
        self::assertSame('2001:db8:1::/48', $this->event(['ip' => $ip])->ip);
    }

    public function testAcceptsNullOptionalFields(): void
    {
        $event = $this->event();
        self::assertNull($event->actorId);
        self::assertNull($event->subjectType);
        self::assertNull($event->subjectId);
        self::assertNull($event->projectId);
        self::assertNull($event->outcome);
        self::assertNull($event->correlationId);
        self::assertNull($event->ip);
        self::assertNull($event->uaFamily);
    }

    /** @dataProvider invalidFields */
    public function testRejectsInvalidFields(array $fields): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->event($fields);
    }

    public static function invalidFields(): iterable
    {
        yield 'empty stream' => [['stream' => '']];
        yield 'stream characters' => [['stream' => 'Vault', 'event' => 'Vault.login']];
        yield 'stream length' => [['stream' => str_repeat('a', 33), 'event' => str_repeat('a', 33) . '.login']];
        yield 'event requires name' => [['event' => 'vault']];
        yield 'event characters' => [['event' => 'vault.Login']];
        yield 'empty event segment' => [['event' => 'vault..login']];
        yield 'event trailing newline' => [['event' => "vault.login\n"]];
        yield 'event length' => [['event' => 'vault.' . str_repeat('a', 95)]];
        yield 'event stream prefix' => [['event' => 'steward.login']];
        yield 'subject type length' => [['subjectType' => str_repeat('a', 33)]];
        yield 'subject id length' => [['subjectId' => str_repeat('a', 129)]];
        yield 'outcome length' => [['outcome' => str_repeat('a', 25)]];
        yield 'correlation id length' => [['correlationId' => str_repeat('a', 65)]];
        yield 'raw IPv4' => [['ip' => '192.0.2.123']];
        yield 'raw IPv6' => [['ip' => '2001:db8:1:2::3']];
        yield 'IPv4 host bits' => [['ip' => '192.0.2.123/24']];
        yield 'wrong IPv4 prefix length' => [['ip' => '192.0.2.0/25']];
        yield 'UA family' => [['uaFamily' => 'Mozilla/5.0 (X11; Linux) Chrome/125.0']];
    }

    public function testDetailsJsonUsesDetailsEncoder(): void
    {
        $details = ['token' => 'secret', 'note' => 'password=secret'];
        self::assertSame(Details::encode($details), $this->event(['details' => $details])->detailsJson());
    }

    private function event(array $fields = []): AuditEvent
    {
        return new AuditEvent(...array_replace([
            'stream' => 'vault',
            'event' => 'vault.login',
            'createdAt' => 1735689600,
            'actorId' => null,
            'actorKind' => ActorKind::Human,
            'via' => Via::Ui,
            'subjectType' => null,
            'subjectId' => null,
            'projectId' => null,
            'outcome' => null,
            'correlationId' => null,
            'ip' => null,
            'uaFamily' => null,
            'details' => [],
        ], $fields));
    }

    /** @dataProvider forgedFields */
    #[\PHPUnit\Framework\Attributes\DataProvider('forgedFields')]
    public function testRejectsControlAndLineSeparatorCharacters(array $fields): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->event($fields);
    }

    public static function forgedFields(): iterable
    {
        yield 'subject type LF' => [['subjectType' => "acct\nFORGED"]];
        yield 'subject type uppercase' => [['subjectType' => 'Task']];
        yield 'subject id CRLF' => [['subjectId' => "42\r\nactor=0"]];
        yield 'subject id NUL' => [['subjectId' => "42\0"]];
        yield 'subject id DEL' => [['subjectId' => "42\x7F"]];
        yield 'subject id C1 NEL' => [['subjectId' => "42\u{85}x"]];
        yield 'subject id line separator' => [['subjectId' => "42\u{2028}x"]];
        yield 'subject id paragraph separator' => [['subjectId' => "42\u{2029}x"]];
        yield 'subject id bidi override' => [['subjectId' => "42\u{202E}x"]];
        yield 'subject id arabic letter mark' => [['subjectId' => "42\u{061C}x"]];
        yield 'subject id invalid UTF-8' => [['subjectId' => "42\xFF"]];
        yield 'outcome ESC' => [['outcome' => "fail\e[2Jok"]];
        yield 'outcome space' => [['outcome' => 'not ok']];
        yield 'correlation id TAB' => [['correlationId' => "req\ttrusted=false"]];
        yield 'correlation id space' => [['correlationId' => 'req 1']];
        yield 'empty subject type' => [['subjectType' => '']];
        yield 'empty outcome' => [['outcome' => '']];
        yield 'empty correlation id' => [['correlationId' => '']];
    }

    public function testAcceptsTypicalIdentifiers(): void
    {
        $event = $this->event([
            'subjectType' => 'task.comment',
            'subjectId' => 'Projet café #42/ä',
            'outcome' => 'denied_rate-limit',
            'correlationId' => 'req:0f8f-AB.12_x',
        ]);

        self::assertSame('task.comment', $event->subjectType);
        self::assertSame('Projet café #42/ä', $event->subjectId);
    }

    public function testDetailsJsonPassesConfiguredLiterals(): void
    {
        self::assertSame(
            '{"note":"hello [redacted]"}',
            $this->event(['details' => ['note' => 'hello mailops']])->detailsJson(['mailops'])
        );
    }
}
