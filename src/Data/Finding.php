<?php

declare(strict_types=1);

namespace Zarbinco\AccessCenter\Data;

/**
 * Something on the page worth a look. Name at most one role, person or
 * permission, so the page can open it.
 */
final readonly class Finding
{
    public const string WARNING = 'warning';

    public const string NOTICE = 'notice';

    /**
     * @param  string  $key  Unique among the findings, such as "unverified:12".
     * @param  string  $message  Shown as it is, already translated.
     * @param  'warning'|'notice'  $level
     */
    public function __construct(
        public string $key,
        public string $message,
        public string $level = self::NOTICE,
        public int|string|null $role = null,
        public int|string|null $person = null,
        public ?string $permission = null,
    ) {}

    public static function warning(string $key, string $message): self
    {
        return new self($key, $message, self::WARNING);
    }

    public static function notice(string $key, string $message): self
    {
        return new self($key, $message);
    }

    public function forRole(int|string $role): self
    {
        return new self($this->key, $this->message, $this->level, role: $role);
    }

    public function forPerson(int|string $person): self
    {
        return new self($this->key, $this->message, $this->level, person: $person);
    }

    public function forPermission(string $permission): self
    {
        return new self($this->key, $this->message, $this->level, permission: $permission);
    }

    /**
     * @return array{key: string, message: string, level: string, role: int|string|null, person: int|string|null, permission: string|null}
     */
    public function toArray(): array
    {
        return [
            'key' => $this->key,
            'message' => $this->message,
            'level' => $this->level === self::WARNING ? self::WARNING : self::NOTICE,
            'role' => $this->role,
            'person' => $this->person,
            'permission' => $this->permission,
        ];
    }
}
