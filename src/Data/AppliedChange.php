<?php

declare(strict_types=1);

namespace Zarbinco\AccessCenter\Data;

/**
 * One thing a change set did, for audit logs.
 *
 * Actions and their details:
 *
 * - role.created: permissions, and label, description, colour and icon when set
 * - role.renamed: from, to
 * - role.updated: each changed detail as [from, to]
 * - role.permissions_changed: added, removed
 * - role.deleted: permissions, members
 * - permission.created
 * - permission.renamed: from, to
 * - permission.deleted
 * - person.roles_changed: added, removed (role names)
 * - person.permissions_changed: granted, revoked
 */
final readonly class AppliedChange
{
    /**
     * @param  'role'|'permission'|'person'  $subject
     * @param  array<string, mixed>  $details
     */
    public function __construct(
        public string $action,
        public string $subject,
        public int|string $id,
        public string $name,
        public array $details = [],
    ) {}

    /**
     * @return array{action: string, subject: string, id: int|string, name: string, details: array<string, mixed>}
     */
    public function toArray(): array
    {
        return [
            'action' => $this->action,
            'subject' => $this->subject,
            'id' => $this->id,
            'name' => $this->name,
            'details' => $this->details,
        ];
    }
}
