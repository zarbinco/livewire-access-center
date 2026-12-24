{{-- Add a role to the staged changes. It is created when the changes are applied. --}}
<dialog class="ac-dialog" x-ref="newRoleDialog" aria-labelledby="ac-new-role-title">
    <form class="ac-dialog-body" method="dialog" x-on:submit.prevent="createRole()" novalidate>
        <h2 class="ac-dialog-title" id="ac-new-role-title">{{ __('access-center::messages.ui.new_role') }}</h2>

        <label class="ac-field">
            <span class="ac-label">{{ __('access-center::messages.ui.fields.name') }}</span>
            <input
                type="text"
                class="ac-input ac-input-code"
                maxlength="255"
                dir="ltr"
                autocomplete="off"
                spellcheck="false"
                required
                x-ref="newRoleName"
                x-model="newRole.name"
                :aria-invalid="(!!newRole.errors.name).toString()"
                aria-describedby="ac-new-role-name-hint"
            >
            <span class="ac-hint" id="ac-new-role-name-hint" :data-error="newRole.errors.name ? 'true' : null" x-text="newRole.errors.name || t('fields.name_hint')"></span>
        </label>

        <label class="ac-field">
            <span class="ac-label">{{ __('access-center::messages.ui.fields.label') }}</span>
            <input type="text" class="ac-input" maxlength="255" autocomplete="off" x-model="newRole.label" :placeholder="newRole.name">
            <span class="ac-hint">{{ __('access-center::messages.ui.fields.label_hint') }}</span>
        </label>

        <label class="ac-field" x-show="allowed('roles.permissions') && startingRoles.length">
            <span class="ac-label">{{ __('access-center::messages.ui.fields.start_from') }}</span>
            <select class="ac-input" x-model="newRole.from">
                <option value="">{{ __('access-center::messages.ui.fields.start_empty') }}</option>
                <template x-for="role in startingRoles" :key="role.id">
                    <option :value="String(role.id)" x-text="role.label + ' · ' + rolePermissions(role)"></option>
                </template>
            </select>
        </label>

        <div class="ac-dialog-actions">
            <button type="submit" class="ac-button ac-button-primary">{{ __('access-center::messages.ui.add_role') }}</button>
            <button type="button" class="ac-button" x-on:click="$refs.newRoleDialog.close()">{{ __('access-center::messages.ui.cancel') }}</button>
        </div>
    </form>
</dialog>
