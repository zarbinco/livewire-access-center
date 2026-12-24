<?php

declare(strict_types=1);

namespace Zarbinco\AccessCenter\Concerns;

use BackedEnum;
use Zarbinco\AccessCenter\Data\PermissionDefinition;

/**
 * Defaults for enums that implement DescribesPermission.
 */
trait HasPermissionDetails
{
    public function label(): string
    {
        return $this instanceof BackedEnum ? (string) $this->value : $this->name;
    }

    public function group(): ?string
    {
        return PermissionDefinition::fromName($this->label())->group;
    }

    public function description(): ?string
    {
        return null;
    }

    public function requires(): array
    {
        return [];
    }

    public function sensitive(): bool
    {
        return false;
    }
}
