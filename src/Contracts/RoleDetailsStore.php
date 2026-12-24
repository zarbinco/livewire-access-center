<?php

declare(strict_types=1);

namespace Zarbinco\AccessCenter\Contracts;

use Zarbinco\AccessCenter\Data\RoleDetails;

/**
 * Keeps the label, description, colour and icon of each role.
 */
interface RoleDetailsStore
{
    /**
     * Details of these roles, keyed by role id. Roles without details are left out.
     *
     * @param  list<int|string>  $roleIds
     * @return array<int|string, RoleDetails>
     */
    public function get(array $roleIds): array;

    /**
     * Save the details of these roles. Empty details remove what was stored.
     *
     * @param  array<int|string, RoleDetails>  $details
     */
    public function put(array $details): void;

    /**
     * @param  list<int|string>  $roleIds
     */
    public function forget(array $roleIds): void;
}
