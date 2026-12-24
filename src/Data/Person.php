<?php

declare(strict_types=1);

namespace Zarbinco\AccessCenter\Data;

/**
 * A person as the page shows them. Contact details are already masked
 * when the directory masks them.
 */
final readonly class Person
{
    public function __construct(
        public int|string $id,
        public string $name,
        public ?string $contact = null,
        public ?string $avatar = null,
        public ?string $url = null,
    ) {}

    /**
     * @return array{id: int|string, name: string, contact: string|null, avatar: string|null, url: string|null}
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'contact' => $this->contact,
            'avatar' => $this->avatar,
            'url' => $this->url,
        ];
    }
}
