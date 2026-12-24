{{-- The open permission: what it allows, which roles and people have it, and (when switched on) its name. --}}
<aside
    class="ac-sheet"
    id="ac-permission-sheet"
    aria-labelledby="ac-permission-sheet-title"
    x-show="selectedPermission"
    x-cloak
    x-transition.opacity
>
    <template x-for="permission in (selectedPermission ? [selectedPermission] : [])" :key="permission.id">
        <div class="ac-sheet-panel ac-sheet-permission">
            <header class="ac-sheet-head">
                <span class="ac-glyph ac-glyph-large ac-glyph-permission" aria-hidden="true">
                    <svg viewBox="0 0 24 24"><path d="M15.75 5.25a3 3 0 0 1 3 3m3 0a6 6 0 0 1-7.03 5.91c-.57-.1-1.17.03-1.58.44L10.5 17.25H8.25v2.25H6v2.25H2.25v-2.82c0-.6.24-1.17.66-1.6l6.16-6.15c.41-.41.54-1.01.44-1.58A6 6 0 1 1 21.75 8.25Z" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/></svg>
                </span>
                <div class="ac-sheet-heading">
                    <h2 class="ac-sheet-title" id="ac-permission-sheet-title" dir="auto" x-text="permission.label"></h2>
                    <p class="ac-sheet-meta">
                        <span class="ac-tag ac-tag-kind" x-show="permission.group" x-text="groupLabel(permission.group)"></span>
                        <span class="ac-tag ac-tag-sensitive" x-show="permission.sensitive">{{ __('access-center::messages.ui.sensitive') }}</span>
                        <span class="ac-tag ac-tag-new" x-show="permission.key">{{ __('access-center::messages.ui.not_saved') }}</span>
                        <code class="ac-code" x-text="permission.name"></code>
                    </p>
                </div>
                <button type="button" class="ac-icon-button" data-ac-sheet-close x-on:click="close()" aria-label="{{ __('access-center::messages.ui.close') }}">
                    <svg viewBox="0 0 20 20" aria-hidden="true"><path d="M5 5l10 10M15 5L5 15" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg>
                </button>
            </header>

            <div class="ac-sheet-body">
                <p class="ac-sheet-description" dir="auto" x-show="permission.description" x-text="permission.description"></p>

                <p class="ac-note" x-show="permission.requires?.length" x-text="unmetText({ kind: 'custom', permissions: [permission.name] }, permission)"></p>

                <label class="ac-field" x-data="{ value: permission.name }" x-effect="value = permission.name" x-show="canRenamePermission(permission)">
                    <span class="ac-label">{{ __('access-center::messages.ui.fields.name') }}</span>
                    <input
                        type="text"
                        class="ac-input ac-input-code"
                        maxlength="255"
                        dir="ltr"
                        autocomplete="off"
                        spellcheck="false"
                        x-model="value"
                        :aria-invalid="(value.trim() !== permission.name && !!permissionNameError(value, permission.id)).toString()"
                        x-on:change="renamePermission(permission.id, value)"
                        x-on:keydown.enter.prevent="$event.target.blur()"
                    >
                    <span
                        class="ac-hint"
                        :data-error="value.trim() !== permission.name && permissionNameError(value, permission.id) ? 'true' : null"
                        x-text="(value.trim() !== permission.name && permissionNameError(value, permission.id)) || t('fields.permission_name_hint')"
                    ></span>
                </label>

                <section class="ac-sheet-section" aria-labelledby="ac-permission-roles">
                    <h3 class="ac-section-title" id="ac-permission-roles">
                        <span>{{ __('access-center::messages.ui.permission_sheet.roles') }}</span>
                        <span class="ac-count" x-text="number(rolesWith(permission).length)"></span>
                    </h3>
                    <ul class="ac-people-list">
                        <template x-for="role in draft.roles" :key="role.id">
                            <li class="ac-grant" :data-state="cellState(role, permission.name)" :style="roleStyle(role)">
                                <label class="ac-grant-row">
                                    <span class="ac-glyph ac-glyph-small" aria-hidden="true">
                                        <template x-if="roleIcon(role)"><span class="ac-glyph-icon" x-html="roleIcon(role)"></span></template>
                                        <template x-if="!roleIcon(role)"><span x-text="initial(role.label)"></span></template>
                                    </span>
                                    <span class="ac-grant-text">
                                        <span class="ac-grant-label" dir="auto" x-text="role.label"></span>
                                        <span class="ac-grant-description" x-text="role.kind === 'super' ? t('every_permission') : rolePeople(role)"></span>
                                    </span>
                                    <input
                                        type="checkbox"
                                        role="switch"
                                        class="ac-switch"
                                        :checked="role.kind === 'super' || role.permissions.includes(permission.name)"
                                        :disabled="!canToggle(role)"
                                        x-on:change="toggle(role.id, permission.name)"
                                    >
                                </label>
                            </li>
                        </template>
                    </ul>
                </section>

                <section class="ac-sheet-section" x-show="peopleWith(permission).length" aria-labelledby="ac-permission-people">
                    <h3 class="ac-section-title" id="ac-permission-people">
                        <span>{{ __('access-center::messages.ui.permission_sheet.people') }}</span>
                        <span class="ac-count" x-text="number(peopleWith(permission).length)"></span>
                    </h3>
                    <ul class="ac-people-list">
                        <template x-for="person in peopleWith(permission)" :key="person.id">
                            <li class="ac-person-row">
                                <span class="ac-avatar" aria-hidden="true" x-text="initial(person.name)"></span>
                                <span class="ac-person-text">
                                    <span class="ac-person-name" x-text="person.name"></span>
                                    <span class="ac-person-contact" x-show="person.contact" x-text="person.contact"></span>
                                </span>
                            </li>
                        </template>
                    </ul>
                </section>

                <section class="ac-danger-zone" x-show="canDeletePermission(permission)">
                    <button type="button" class="ac-button ac-button-danger" x-show="!confirmingDelete" x-on:click="confirmingDelete = true">{{ __('access-center::messages.ui.permission_sheet.delete') }}</button>
                    <div class="ac-confirm" x-show="confirmingDelete" role="alert">
                        <p x-text="t('permission_sheet.delete_confirm', { name: permission.name })"></p>
                        <div class="ac-confirm-actions">
                            <button type="button" class="ac-button ac-button-danger" x-on:click="deletePermission(permission.id)">{{ __('access-center::messages.ui.sheet.delete_yes') }}</button>
                            <button type="button" class="ac-button" x-on:click="confirmingDelete = false">{{ __('access-center::messages.ui.cancel') }}</button>
                        </div>
                    </div>
                </section>
            </div>
        </div>
    </template>
</aside>
