<?php

declare(strict_types=1);

namespace Kanboard\Plugin\Plumb\Test;

use Kanboard\Plugin\Plumb\Support\UserAgent;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class UserAgentTest extends TestCase
{
    public static function agents(): array
    {
        return [
            'firefox linux' => ['Mozilla/5.0 (X11; Linux x86_64; rv:140.0) Gecko/20100101 Firefox/140.0', 'Firefox 140 / Linux'],
            'chrome windows' => ['Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.6778.86 Safari/537.36', 'Chrome 131 / Windows'],
            'chrome before safari' => ['Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) Chrome/131.0 Version/18.1 Safari/605.1.15', 'Chrome 131 / macOS'],
            'edge before chrome' => ['Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36 Edg/131.0.2903.70', 'Edge 131 / Windows'],
            'opera before chrome' => ['Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/130.0.0.0 Safari/537.36 OPR/114.0.0.0', 'Opera 114 / Linux'],
            'safari macos' => ['Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.1 Safari/605.1.15', 'Safari 18 / macOS'],
            'safari ios before macos' => ['Mozilla/5.0 (iPhone; CPU iPhone OS 18_1 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.1 Mobile/15E148 Safari/604.1', 'Safari 18 / iOS'],
            'chrome android before linux' => ['Mozilla/5.0 (Linux; Android 14; Pixel 8) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Mobile Safari/537.36', 'Chrome 131 / Android'],
            'chromeos' => ['Mozilla/5.0 (X11; CrOS x86_64 14541.0.0) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36', 'Chrome 131 / ChromeOS'],
            'unknown' => ['curl/8.5.0', 'Other / Other'],
            'long major capped' => ['Firefox/123456789 (Windows NT 10.0)', 'Firefox 1234 / Windows'],
            'stuffed token' => ['Mozilla/5.0 (X11; Linux x86_64) Firefox/140.0 secret-token-XYZ <script>', 'Firefox 140 / Linux'],
        ];
    }

    /** @dataProvider agents */
    #[DataProvider('agents')]
    public function testFamilies(string $ua, string $expected): void
    {
        self::assertSame($expected, UserAgent::family($ua));
        self::assertTrue(UserAgent::isFamily($expected));
    }

    public function testEmptyIsNull(): void
    {
        self::assertNull(UserAgent::family(''));
        self::assertNull(UserAgent::family('   '));
    }

    public function testRejectsValuesOutsideFamilyFormat(): void
    {
        foreach ([
            '',
            'Mozilla/5.0 Firefox/140.0 (Linux)',
            'Firefox / Linux',
            'Firefox 140.0 / Linux',
            'Firefox 12345 / Linux',
            'Other 1 / Linux',
            'Chrome 131 / Windows 11',
            'Chrome 131 / Plan9',
            "Chrome 131 / Windows\n",
        ] as $value) {
            self::assertFalse(UserAgent::isFamily($value), var_export($value, true));
        }
    }
}
