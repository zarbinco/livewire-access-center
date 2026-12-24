<?php

declare(strict_types=1);

namespace Zarbinco\AccessCenter\Data;

/**
 * What applying a change set did.
 */
final readonly class ChangeResult
{
    /**
     * @param  list<AppliedChange>  $changes
     * @param  array<string, int|string>  $createdRoles  Ids of the new roles, by the key given in the change set.
     */
    public function __construct(
        public array $changes,
        public array $createdRoles,
        public string $fingerprint,
        public bool $actorLostAccess = false,
    ) {}

    public function isEmpty(): bool
    {
        return $this->changes === [];
    }

    /**
     * @return array{changes: list<array{action: string, subject: string, id: int|string, name: string, details: array<string, mixed>}>, created_roles: array<string, int|string>, fingerprint: string, actor_lost_access: bool}
     */
    public function toArray(): array
    {
        return [
            'changes' => array_map(static fn (AppliedChange $change): array => $change->toArray(), $this->changes),
            'created_roles' => $this->createdRoles,
            'fingerprint' => $this->fingerprint,
            'actor_lost_access' => $this->actorLostAccess,
        ];
    }
}
