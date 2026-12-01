<?php
declare(strict_types=1);

namespace Kanboard\Plugin\Plumb\Test;

use Kanboard\Plugin\Plumb\Audit\ActorKind;
use Kanboard\Plugin\Plumb\Audit\Via;
use Kanboard\Plugin\Plumb\Support\Details;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

enum DetailsTestStatus
{
    case Ready;
}

final class DetailsTest extends TestCase
{
    public function testEncodesDetailsWithUnescapedSlashesAndUnicode(): void
    {
        self::assertSame('{"k":"v"}', Details::encode(['k' => 'v']));
        self::assertSame('{"path":"/café"}', Details::encode(['path' => '/café']));
    }

    public function testSubstitutesInvalidUtf8(): void
    {
        self::assertSame('{"k":"�"}', Details::encode(['k' => "\xFF"]));
    }

    public function testScrubsFieldsBeforeEncodingAndMeasuring(): void
    {
        self::assertSame('{}', Details::encode(['password' => 'x']));
        self::assertSame(
            '{"note":"token=[redacted]"}',
            Details::encode(['password' => str_repeat('x', 4096), 'note' => 'token=secret'])
        );
    }

    public function testUsesAValidJsonMarkerOnlyAboveTheByteLimit(): void
    {
        self::assertSame(4096, Details::MAX);
        $value = str_repeat('é', 2044);
        $atLimit = '{"k":"'.$value.'"}';
        self::assertSame(4096, strlen($atLimit));
        self::assertSame($atLimit, Details::encode(['k' => $value]));

        $oversize = Details::encode(['k' => $value.'é']);
        self::assertLessThanOrEqual(Details::MAX, strlen($oversize));
        self::assertSame('{"_truncated":4098}', $oversize);
        self::assertSame(['_truncated' => 4098], json_decode($oversize, true, flags: JSON_THROW_ON_ERROR));
    }

    public function testReturnsValidJsonForAnUnencodableValue(): void
    {
        self::assertSame('{}', Details::encode(['k' => INF]));
    }

    public static function jsonValueTypes(): array
    {
        return [
            'via' => [['via' => Via::Mcp], '{"via":"mcp"}'],
            'repeated enum case' => [['a' => Via::Mcp, 'b' => Via::Mcp], '{"a":"mcp","b":"mcp"}'],
            'actor kind' => [['k' => ActorKind::Human], '{"k":"human"}'],
            'unit enum' => [['status' => DetailsTestStatus::Ready], '{"status":"Ready"}'],
            'date' => [
                ['when' => new \DateTimeImmutable('2026-11-30T00:00:00Z')],
                '{"when":{"date":"2026-11-30 00:00:00.000000","timezone_type":2,"timezone":"Z"}}',
            ],
        ];
    }

    /** @dataProvider jsonValueTypes */
    #[DataProvider('jsonValueTypes')]
    public function testDetailsEncodePreservesJsonValueTypes(array $input, string $expected): void
    {
        self::assertSame($expected, Details::encode($input));
    }

    public function testAppliesConfiguredLiteralsAndTokenShapes(): void
    {
        self::assertSame(
            '{"client_secret_note":"via [redacted]","nested":[{"note":"[redacted]"}]}',
            Details::encode([
                'client_secret' => 'sk_live_51ABCDEF',
                'client_secret_note' => 'via mailops',
                'nested' => [['authToken' => 'x', 'note' => 'eyJhbGciOiJIUzI1NiJ9.payload.signature']],
            ], ['mailops'])
        );
    }
}
