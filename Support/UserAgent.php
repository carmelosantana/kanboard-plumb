<?php

declare(strict_types=1);

namespace Kanboard\Plugin\Plumb\Support;

final class UserAgent
{
    // Order matters: Edge and Opera also say Chrome; Chrome also says Safari.
    private const BROWSERS = [
        'Edge' => '~\bEdg(?:e|A|iOS)?/(\d{1,4})~',
        'Opera' => '~\bOPR/(\d{1,4})~',
        'Firefox' => '~\b(?:Firefox|FxiOS)/(\d{1,4})~',
        'Chrome' => '~\b(?:Chrome|CriOS)/(\d{1,4})~',
        'Safari' => '~\bVersion/(\d{1,4})[^ ]* (?:Mobile/\S+ )?Safari/~',
    ];
    // Order matters: iOS also says "like Mac OS X"; Android and ChromeOS also say Linux.
    private const SYSTEMS = [
        'iOS' => '~\b(?:iPhone|iPad|iPod)\b~',
        'Android' => '~\bAndroid\b~',
        'ChromeOS' => '~\bCrOS\b~',
        'Windows' => '~\bWindows\b~',
        'macOS' => '~\bMac OS X\b~',
        'Linux' => '~\bLinux\b~',
    ];

    public static function family(string $ua): ?string
    {
        if (trim($ua) === '') {
            return null;
        }
        $browser = 'Other';
        foreach (self::BROWSERS as $name => $pattern) {
            if (preg_match($pattern, $ua, $matches) === 1) {
                $browser = $name . ' ' . $matches[1];
                break;
            }
        }
        $os = 'Other';
        foreach (self::SYSTEMS as $name => $pattern) {
            if (preg_match($pattern, $ua) === 1) {
                $os = $name;
                break;
            }
        }
        return $browser . ' / ' . $os;
    }

    public static function isFamily(string $value): bool
    {
        $browsers = implode('|', array_keys(self::BROWSERS));
        $systems = implode('|', array_keys(self::SYSTEMS));
        return preg_match('~^(?:(?:' . $browsers . ') \d{1,4}|Other) / (?:' . $systems . '|Other)$~D', $value) === 1;
    }
}
