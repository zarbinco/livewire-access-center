<?php

declare(strict_types=1);

namespace Zarbinco\AccessCenter\Tests\Fixtures;

enum PlainPermission: string
{
    case Export = 'reports.export';
    case Settings = 'settings';
}
