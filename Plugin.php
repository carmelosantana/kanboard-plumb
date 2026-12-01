<?php

declare(strict_types=1);

namespace Kanboard\Plugin\Plumb;

use Kanboard\Core\Plugin\Base;

class Plugin extends Base
{
    public function initialize(): void
    {
    }

    public function getPluginName(): string
    {
        return 'Plumb';
    }

    public function getPluginDescription(): string
    {
        return 'Shared audit contract for Kanboard plugins.';
    }

    public function getPluginAuthor(): string
    {
        return 'Carmelo Santana';
    }

    public function getPluginVersion(): string
    {
        return '1.0.0';
    }

    public function getCompatibleVersion(): string
    {
        return '>=1.2.47';
    }

    public function getPluginHomepage(): string
    {
        return 'https://github.com/carmelosantana/kanboard-plumb';
    }

    public function getPluginLicense(): string
    {
        return 'MIT';
    }
}
