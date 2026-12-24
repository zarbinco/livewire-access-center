<?php

declare(strict_types=1);

namespace Zarbinco\AccessCenter\Data;

/**
 * How a permission is shown in the page: its label, group and description,
 * the permissions it needs to be useful, and whether it is sensitive.
 */
final readonly class PermissionDefinition
{
    /** @var list<list<string>> */
    public array $requires;

    /**
     * @param  array<array-key, string|array<array-key, string>>  $requires  Each entry is a permission name, or a
     *                                                                       list of names of which one is enough.
     */
    public function __construct(
        public string $name,
        public string $label,
        public ?string $group = null,
        public ?string $description = null,
        array $requires = [],
        public bool $sensitive = false,
    ) {
        $this->requires = self::normaliseRequires($requires);
    }

    /**
     * Details for a permission that nobody described: the name is the label,
     * and the part before the first ".", ":" or " " is the group.
     */
    public static function fromName(string $name): self
    {
        $group = preg_match('/\A([^.:\s]+)[.:\s]./u', $name, $match) === 1 ? $match[1] : null;

        return new self($name, $name, $group);
    }

    /**
     * @param  array<array-key, mixed>  $requires
     * @return list<list<string>>
     */
    public static function normaliseRequires(array $requires): array
    {
        $groups = [];

        foreach ($requires as $requirement) {
            $names = array_values(array_unique(array_filter(
                is_array($requirement) ? $requirement : [$requirement],
                static fn (mixed $name): bool => is_string($name) && $name !== '',
            )));

            if ($names !== []) {
                $groups[] = $names;
            }
        }

        return $groups;
    }

    /**
     * @return array{name: string, label: string, group: string|null, description: string|null, requires: list<list<string>>, sensitive: bool}
     */
    public function toArray(): array
    {
        return [
            'name' => $this->name,
            'label' => $this->label,
            'group' => $this->group,
            'description' => $this->description,
            'requires' => $this->requires,
            'sensitive' => $this->sensitive,
        ];
    }
}
