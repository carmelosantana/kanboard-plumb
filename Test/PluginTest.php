<?php

declare(strict_types=1);

namespace Kanboard\Plugin\Plumb\Test;

use Kanboard\Plugin\Plumb\Plugin;
use PHPUnit\Framework\TestCase;
use Pimple\Container;

final class PluginTest extends TestCase
{
    public function testManifestMatchesPluginVersion(): void
    {
        $plugin = new Plugin(new Container());
        $manifest = json_decode(file_get_contents(dirname(__DIR__) . '/plugin.json'), true, 512, JSON_THROW_ON_ERROR);

        self::assertSame('1.0.0', $manifest['version']);
        self::assertSame($manifest['version'], $plugin->getPluginVersion());
        self::assertSame('>=1.2.47', $manifest['kanboard_version']);
        self::assertSame('>=8.4', $manifest['php_version']);
        self::assertSame('https://github.com/carmelosantana/kanboard-plumb', $manifest['homepage']);
        self::assertSame([], array_key_exists('requires', $manifest) ? $manifest['requires'] : []);
        self::assertSame([], array_key_exists('recommends', $manifest) ? $manifest['recommends'] : []);
    }

    public function testPluginShipsWithoutSchemaOrTemplates(): void
    {
        self::assertDirectoryDoesNotExist(dirname(__DIR__) . '/Schema');
        self::assertDirectoryDoesNotExist(dirname(__DIR__) . '/Template');
    }
}
