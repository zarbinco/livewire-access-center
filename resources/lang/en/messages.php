<?php

declare(strict_types=1);

return [
    'title' => 'Access Center',
    'description' => 'Roles, permissions and the people who hold them.',
    'skip_to_content' => 'Skip to content',

    'views' => [
        'label' => 'Views',
        'map' => 'Map',
        'matrix' => 'Matrix',
        'people' => 'People',
    ],

    'stats' => [
        'label' => 'Summary',
        'roles' => 'Roles',
        'permissions' => 'Permissions',
        'people' => 'People with access',
    ],

    'read_only_badge' => 'Read only',
    'read_only' => 'You can look around, but you cannot change anything here.',
    'no_views' => 'Every view of this page is turned off in the configuration.',
    'coming_soon' => 'This view is being built.',

    'errors' => [
        'stale' => 'Someone else changed roles, permissions or people while you were working. Reload to see their changes, then try again.',
        'not_signed_in' => 'Sign in to change access.',
        'unknown_section' => 'A change set has only fingerprint, permissions, roles and people.',
        'invalid_id' => 'This is not a valid id.',
        'unknown_role' => 'This role does not exist.',
        'unknown_permission' => 'There is no permission named “:name”.',
        'unknown_permission_id' => 'This permission does not exist.',
        'unknown_person' => 'This person cannot be found.',
        'unknown_icon' => 'Choose one of the offered icons.',
        'duplicate_role' => 'There is already a role named “:name”.',
        'duplicate_permission' => 'There is already a permission named “:name”.',
        'duplicate_key' => 'Each new role needs its own key.',
        'add_and_remove' => 'A role cannot be given and removed in the same change.',
        'grant_and_revoke' => 'A permission cannot be granted and revoked in the same change.',
    ],

    'guardrails' => [
        'last_super' => 'At least one person must keep a super role, or nobody could manage access any more.',
        'super_permissions' => '“:name” always keeps every permission, so its permissions cannot be changed.',
        'super_assignment' => 'Only people who hold a super role can give or remove “:name”.',
        'protected_role' => '“:name” is protected: it cannot be renamed or deleted.',
        'reserved_name' => 'The name “:name” belongs to a protected role.',
    ],

    'fields' => [
        'role_name' => 'role name',
        'permission_name' => 'permission name',
        'label' => 'label',
        'description' => 'description',
        'color' => 'colour',
        'icon' => 'icon',
    ],

    // Texts the page's script shows. :count is replaced with a number; keys
    // with 'one' and 'other' follow the plural rules of the language.
    'ui' => [
        'or' => ' or ',
        'list_separator' => ', ',
        'new_role' => 'New role',
        'add_role' => 'Add role',
        'cancel' => 'Cancel',
        'close' => 'Close',
        'not_saved' => 'Not saved yet',
        'errors' => [
            'name_required' => 'Give the role a name.',
            'name_long' => 'Use at most :max characters.',
            'name_reserved' => 'This name is kept for a protected role.',
            'name_taken' => 'Another role already has this name.',
        ],
        'fields' => [
            'name' => 'Name',
            'name_hint' => 'Your code checks this name, for example with hasRole().',
            'label' => 'Label',
            'label_hint' => 'Shown on this page. Leave it empty to show the name.',
            'description' => 'Description',
            'color' => 'Colour',
            'custom_color' => 'Pick another colour',
            'automatic_color' => 'Automatic colour',
            'icon' => 'Icon',
            'letter_icon' => 'First letter',
            'start_from' => 'Start with the permissions of',
            'start_empty' => 'No permissions',
        ],
        'sheet' => [
            'super_note' => 'A super role holds every permission, so its permissions cannot be changed here.',
            'permissions' => 'Permissions',
            'fix' => 'Add what it needs',
            'people' => 'People',
            'no_people' => 'Nobody holds this role yet.',
            'appearance' => 'Colour and icon',
            'delete' => 'Delete role',
            'delete_confirm' => 'Delete ":role"? :people will lose it when you apply the changes.',
            'delete_confirm_empty' => 'Delete ":role"? Nobody holds it.',
            'delete_yes' => 'Delete',
        ],
        'changes' => [
            'label' => 'Changes not saved yet',
            'count' => ['one' => ':count change', 'other' => ':count changes'],
            'not_saved' => 'not saved yet',
            'undo' => 'Undo',
            'discard' => 'Discard all',
        ],
        'people' => ['one' => ':count person', 'other' => ':count people'],
        'permissions' => ['one' => ':count permission', 'other' => ':count permissions'],
        'nobody' => 'Nobody yet',
        'every_permission' => 'Every permission',
        'kinds' => [
            'super' => 'Super role',
            'protected' => 'Protected',
            'custom' => 'Custom',
        ],
        'sensitive' => 'Sensitive',
        'ungrouped' => 'Other',
        'matrix' => [
            'label' => 'Which role has which permission',
            'permission' => 'Permission',
            'empty' => 'There are no roles or permissions in this guard yet.',
            'cell' => [
                'on' => 'has it',
                'off' => 'does not have it',
                'add' => 'will get it',
                'rem' => 'will lose it',
                'auto' => 'has every permission',
            ],
            'needs' => 'Also needs :requirement.',
        ],
    ],
];
