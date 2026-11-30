<?php

declare(strict_types=1);

namespace Kanboard\Plugin\Plumb\Audit;

enum ActorKind: string
{
    case Human = 'human';
    case Agent = 'agent';
    case System = 'system';
    case Server = 'server';
    case Public = 'public';
    case Cli = 'cli';
}
