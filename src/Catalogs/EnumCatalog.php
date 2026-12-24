<?php

declare(strict_types=1);

namespace Zarbinco\AccessCenter\Catalogs;

use BackedEnum;
use InvalidArgumentException;
use Zarbinco\AccessCenter\Contracts\DescribesPermission;
use Zarbinco\AccessCenter\Contracts\PermissionCatalog;
use Zarbinco\AccessCenter\Data\PermissionDefinition;

/**
 * Permissions defined as the cases of a string-backed enum. Cases that
 * implement DescribesPermission give their own label, group, description,
 * requirements and sensitivity.
 */
final class EnumCatalog implements PermissionCatalog
{
    /**
     * @param  class-string<BackedEnum>  $enum
     */
    public function __construct(private readonly string $enum)
    {
        if (! is_subclass_of($enum, BackedEnum::class)) {
            throw new InvalidArgumentException("[{$enum}] is not a backed enum.");
        }
    }

    public function describe(array $names): array
    {
        $definitions = [];

        foreach ($names as $name) {
            $case = $this->enum::tryFrom($name);

            $definitions[$name] = $case instanceof DescribesPermission
                ? new PermissionDefinition(
                    name: $name,
                    label: $case->label(),
                    group: $case->group(),
                    description: $case->description(),
                    requires: $this->names($case->requires()),
                    sensitive: $case->sensitive(),
                )
                : PermissionDefinition::fromName($name);
        }

        return $definitions;
    }

    public function defined(): array
    {
        return array_values(array_filter(
            array_map(static fn (BackedEnum $case): int|string => $case->value, $this->enum::cases()),
            is_string(...),
        ));
    }

    /**
     * @param  array<array-key, mixed>  $requires
     * @return array<int, string|list<string>>
     */
    private function names(array $requires): array
    {
        $name = static fn (mixed $value): ?string => match (true) {
            $value instanceof BackedEnum => (string) $value->value,
            is_string($value) => $value,
            default => null,
        };

        $groups = [];

        foreach ($requires as $requirement) {
            $groups[] = is_array($requirement)
                ? array_values(array_filter(array_map($name, $requirement), is_string(...)))
                : (string) $name($requirement);
        }

        return $groups;
    }
}
