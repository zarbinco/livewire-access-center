{{-- Roles across, permissions down. Drawn by the page's script from the snapshot, so staged changes show at once. --}}
<div class="{{ $ui('matrix-wrap') }}" wire:ignore>
    <div class="{{ $ui('toolbar') }}" x-show="canCreateRole || canCreatePermission" x-cloak>
        <button type="button" class="{{ $ui('button') }}" x-show="canCreatePermission" x-on:click="openNewPermission()">
            <span class="{{ $ui('button-icon') }}" aria-hidden="true">+</span>
            <span>{{ __('access-center::messages.ui.new_permission') }}</span>
        </button>
        <button type="button" class="{{ $ui('button button-primary') }}" x-show="canCreateRole" x-on:click="openNewRole()">
            <span class="{{ $ui('button-icon') }}" aria-hidden="true">+</span>
            <span>{{ __('access-center::messages.ui.new_role') }}</span>
        </button>
    </div>

    <p class="{{ $ui('empty') }}" x-show="!draft.roles.length && !draft.permissions.length" x-cloak>{{ __('access-center::messages.ui.matrix.empty') }}</p>

    <div class="{{ $ui('matrix-scroll') }}" x-show="draft.roles.length || draft.permissions.length">
        <table class="{{ $ui('matrix') }}" aria-label="{{ __('access-center::messages.ui.matrix.label') }}" x-on:keydown="onMatrixKey($event)">
            <thead>
                <tr>
                    <th scope="col" class="{{ $ui('matrix-corner') }}">{{ __('access-center::messages.ui.matrix.permission') }}</th>
                    <template x-for="role in draft.roles" :key="role.id">
                        <th scope="col" class="{{ $ui('matrix-role') }}" :style="roleStyle(role)" :data-kind="role.kind" :data-new="role.key ? 'true' : null">
                            <button
                                type="button"
                                class="{{ $ui('role-head') }}"
                                aria-controls="ac-role-sheet"
                                :aria-expanded="(selected !== null && String(selected) === String(role.id)).toString()"
                                x-on:click="select(role.id)"
                            >
                                <span class="{{ $ui('glyph') }}" aria-hidden="true">
                                    <template x-if="roleIcon(role)"><span class="{{ $ui('glyph-icon') }}" x-html="roleIcon(role)"></span></template>
                                    <template x-if="!roleIcon(role)"><span x-text="initial(role.label)"></span></template>
                                </span>
                                <span class="{{ $ui('role-head-label') }}" x-text="role.label"></span>
                                <span class="{{ $ui('role-head-meta') }}">
                                    <span x-text="rolePeople(role)"></span>
                                    <span x-text="rolePermissions(role)"></span>
                                </span>
                            </button>
                        </th>
                    </template>
                </tr>
            </thead>
            <template x-for="group in groups" :key="group.key">
                <tbody>
                    <tr class="{{ $ui('matrix-group') }}">
                        <th scope="colgroup" :colspan="draft.roles.length + 1"><span class="{{ $ui('matrix-group-label') }}" x-text="group.label"></span></th>
                    </tr>
                    <template x-for="permission in group.permissions" :key="permission.name">
                        <tr>
                            <th scope="row" class="{{ $ui('matrix-permission') }}" :data-new="permission.key ? 'true' : null">
                                <button
                                    type="button"
                                    class="{{ $ui('permission-head') }}"
                                    aria-controls="ac-permission-sheet"
                                    :aria-expanded="(selectedPermissionId !== null && String(selectedPermissionId) === String(permission.id)).toString()"
                                    :title="permission.description ?? null"
                                    x-on:click="selectPermission(permission.id)"
                                >
                                    <span class="{{ $ui('permission-label') }}" x-text="permission.label"></span>
                                    <span class="{{ $ui('permission-name') }}" x-show="permission.label !== permission.name" x-text="permission.name"></span>
                                    <span class="{{ $ui('tag tag-sensitive') }}" x-show="permission.sensitive">{{ __('access-center::messages.ui.sensitive') }}</span>
                                </button>
                            </th>
                            <template x-for="(role, column) in draft.roles" :key="role.id">
                                <td class="{{ $ui('matrix-cell') }}" :style="roleStyle(role)">
                                    <button
                                        type="button"
                                        class="{{ $ui('cell') }}"
                                        data-ac-cell
                                        :data-row="permission.row"
                                        :data-column="column"
                                        :data-state="cellState(role, permission.name)"
                                        :data-unmet="unmet(role, permission).length ? 'true' : null"
                                        :aria-disabled="(!canToggle(role)).toString()"
                                        :tabindex="isActiveCell(permission.row, column) ? 0 : -1"
                                        :title="unmetText(role, permission) || null"
                                        x-on:click="toggle(role.id, permission.name)"
                                        x-on:focus="activeCell = [permission.row, column]"
                                    >
                                        <span class="{{ $ui('cell-mark') }}" aria-hidden="true"></span>
                                        <span class="{{ $ui('sr-only') }}" x-text="cellText(role, permission)"></span>
                                    </button>
                                </td>
                            </template>
                        </tr>
                    </template>
                </tbody>
            </template>
        </table>
    </div>
</div>
