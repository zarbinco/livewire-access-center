<?php

declare(strict_types=1);

namespace Zarbinco\AccessCenter\Contracts;

use BackedEnum;

/**
 * For enum cases that name permissions. Use the HasPermissionDetails trait
 * for defaults and override only what you need.
 */
interface DescribesPermission
{
    public function label(): string;

    public function group(): ?string;

    public function description(): ?string;

    /**
     * Permissions this one needs to be useful. Each entry is a name, or a
     * list of names of which one is enough.
     *
     * @return array<array-key, string|BackedEnum|array<array-key, string|BackedEnum>>
     */
    public function requires(): array;

    public function sensitive(): bool;
}
