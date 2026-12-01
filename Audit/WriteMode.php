<?php

declare(strict_types=1);

namespace Kanboard\Plugin\Plumb\Audit;

enum WriteMode: string
{
    case Transactional = 'transactional';
    case BestEffort = 'best_effort';
}
