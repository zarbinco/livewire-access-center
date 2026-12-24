<?php

declare(strict_types=1);

arch('no debugging calls are left in the code')
    ->expect('Zarbinco\AccessCenter')
    ->not->toUse(['dd', 'dump', 'ray', 'var_dump', 'print_r', 'die', 'exit']);

arch('every file declares strict types')
    ->expect('Zarbinco\AccessCenter')
    ->toUseStrictTypes();

arch('exceptions share the package marker')
    ->expect('Zarbinco\AccessCenter\Exceptions')
    ->classes()
    ->toImplement('Zarbinco\AccessCenter\Exceptions\AccessCenterException');

arch()->preset()->php();
