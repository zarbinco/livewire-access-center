<?php

declare(strict_types=1);

namespace Zarbinco\AccessCenter\Tests\Fixtures;

use Zarbinco\AccessCenter\Contracts\PermissionCatalog;
use Zarbinco\AccessCenter\Data\PermissionDefinition;

final class StaticCatalog implements PermissionCatalog
{
    public function describe(array $names): array
    {
        return array_combine($names, array_map(static fn (string $name): PermissionDefinition => new PermissionDefinition($name, strtoupper($name)), $names));
    }

    public function defined(): array
    {
        return ['static.one'];
    }
}
