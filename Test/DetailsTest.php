<?php
declare(strict_types=1);

namespace Kanboard\Plugin\Plumb\Test;

use Kanboard\Plugin\Plumb\Support\Details;
use PHPUnit\Framework\TestCase;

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
}
