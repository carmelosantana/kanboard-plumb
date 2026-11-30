<?php

declare(strict_types=1);

namespace Kanboard\Plugin\Plumb\Test;

use Kanboard\Plugin\Plumb\Support\Ip;
use PHPUnit\Framework\TestCase;

final class IpTest extends TestCase
{
    public function testTruncatesIpv4To24Bits(): void
    {
        self::assertSame('203.0.113.0/24', Ip::truncate('203.0.113.77'));
    }

    public function testTruncatesIpv6To48Bits(): void
    {
        self::assertSame('2001:db8:abcd::/48', Ip::truncate('2001:db8:abcd:12:1::5'));
    }

    public function testTruncatesMappedAddressAsIpv4(): void
    {
        self::assertSame('198.51.100.0/24', Ip::truncate('::ffff:198.51.100.9'));
    }

    public function testReturnsNullForInvalidAddresses(): void
    {
        self::assertNull(Ip::truncate(''));
        self::assertNull(Ip::truncate('not-an-ip'));
        self::assertNull(Ip::truncate('300.1.1.1'));
    }
}
