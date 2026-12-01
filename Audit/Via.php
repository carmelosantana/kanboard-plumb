<?php

declare(strict_types=1);

namespace Kanboard\Plugin\Plumb\Audit;

enum Via: string
{
    case Ui = 'ui';
    case Api = 'api';
    case Cli = 'cli';
    case Mcp = 'mcp';
}
