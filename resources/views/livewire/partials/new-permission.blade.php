{{-- Add a permission to the staged changes. Only shown when permission editing is switched on. --}}
<dialog class="ac-dialog" x-ref="newPermissionDialog" aria-labelledby="ac-new-permission-title">
    <form class="ac-dialog-body" method="dialog" x-on:submit.prevent="createPermission()" novalidate>
        <h2 class="ac-dialog-title" id="ac-new-permission-title">{{ __('access-center::messages.ui.new_permission') }}</h2>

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
                placeholder="posts.publish"
                x-ref="newPermissionName"
                x-model="newPermission.name"
                :aria-invalid="(!!newPermission.errors.name).toString()"
                aria-describedby="ac-new-permission-hint"
            >
            <span class="ac-hint" id="ac-new-permission-hint" :data-error="newPermission.errors.name ? 'true' : null" x-text="newPermission.errors.name || t('fields.permission_name_hint')"></span>
        </label>

        <div class="ac-dialog-actions">
            <button type="submit" class="ac-button ac-button-primary">{{ __('access-center::messages.ui.add_permission') }}</button>
            <button type="button" class="ac-button" x-on:click="$refs.newPermissionDialog.close()">{{ __('access-center::messages.ui.cancel') }}</button>
        </div>
    </form>
</dialog>
