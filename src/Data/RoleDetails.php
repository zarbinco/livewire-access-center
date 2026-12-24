<?php

declare(strict_types=1);

namespace Zarbinco\AccessCenter\Data;

/**
 * What the roles table cannot hold: a display label, a description, a
 * colour and an icon. Every part is optional.
 */
final readonly class RoleDetails
{
    public function __construct(
        public ?string $label = null,
        public ?string $description = null,
        public ?string $color = null,
        public ?string $icon = null,
    ) {}

    /**
     * @param  array<string, mixed>  $values
     */
    public static function fromArray(array $values): self
    {
        $text = static fn (string $key): ?string => isset($values[$key]) && is_string($values[$key]) && $values[$key] !== '' ? $values[$key] : null;

        return new self($text('label'), $text('description'), $text('color'), $text('icon'));
    }

    /**
     * A copy with the given parts replaced; a null value clears that part.
     *
     * @param  array<string, string|null>  $changes
     */
    public function with(array $changes): self
    {
        return self::fromArray([...$this->toArray(), ...$changes]);
    }

    public function isEmpty(): bool
    {
        return $this->label === null && $this->description === null && $this->color === null && $this->icon === null;
    }

    /**
     * @return array{label: string|null, description: string|null, color: string|null, icon: string|null}
     */
    public function toArray(): array
    {
        return [
            'label' => $this->label,
            'description' => $this->description,
            'color' => $this->color,
            'icon' => $this->icon,
        ];
    }
}
