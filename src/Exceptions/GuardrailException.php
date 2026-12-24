<?php

declare(strict_types=1);

namespace Zarbinco\AccessCenter\Exceptions;

use RuntimeException;

/**
 * A change set broke one of the rules that always apply, whatever the
 * features and abilities allow:
 *
 * - last_super: at least one person keeps a super role;
 * - super_permissions: the permissions of a super role do not change;
 * - super_assignment: only people with a super role give or take one;
 * - protected_role: protected roles are not renamed or deleted;
 * - reserved_name: no role is created or renamed to a protected role's name.
 */
final class GuardrailException extends RuntimeException implements AccessCenterException
{
    /**
     * @param  'last_super'|'super_permissions'|'super_assignment'|'protected_role'|'reserved_name'  $rule
     */
    public function __construct(public readonly string $rule, public readonly ?string $subject = null)
    {
        $message = __('access-center::messages.guardrails.'.$rule, ['name' => $subject ?? '']);

        parent::__construct(is_string($message) ? $message : $rule);
    }
}
