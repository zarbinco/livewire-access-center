{{-- The open permission: what it allows, which roles and people have it, and (when switched on) its name. --}}
<aside
    class="{{ $ui('sheet') }}"
    id="ac-permission-sheet"
    aria-labelledby="ac-permission-sheet-title"
    x-show="selectedPermission"
    x-cloak
    x-transition.opacity
>
    <template x-for="permission in (selectedPermission ? [selectedPermission] : [])" :key="permission.id">
        <div class="{{ $ui('sheet-panel sheet-permission') }}">
            <header class="{{ $ui('sheet-head') }}">
                <span class="{{ $ui('glyph glyph-large glyph-permission') }}" aria-hidden="true">
                    <svg viewBox="0 0 24 24"><path d="M15.75 5.25a3 3 0 0 1 3 3m3 0a6 6 0 0 1-7.03 5.91c-.57-.1-1.17.03-1.58.44L10.5 17.25H8.25v2.25H6v2.25H2.25v-2.82c0-.6.24-1.17.66-1.6l6.16-6.15c.41-.41.54-1.01.44-1.58A6 6 0 1 1 21.75 8.25Z" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/></svg>
                </span>
                <div class="{{ $ui('sheet-heading') }}">
                    <h2 class="{{ $ui('sheet-title') }}" id="ac-permission-sheet-title" dir="auto" x-text="permission.label"></h2>
                    <p class="{{ $ui('sheet-meta') }}">
                        <span class="{{ $ui('tag tag-kind') }}" x-show="permission.group" x-text="groupLabel(permission.group)"></span>
                        <span class="{{ $ui('tag tag-sensitive') }}" x-show="permission.sensitive">{{ __('access-center::messages.ui.sensitive') }}</span>
                        <span class="{{ $ui('tag tag-new') }}" x-show="permission.key">{{ __('access-center::messages.ui.not_saved') }}</span>
                        <code class="{{ $ui('code') }}" x-text="permission.name"></code>
                    </p>
                </div>
                <button type="button" class="{{ $ui('icon-button') }}" data-ac-sheet-close x-on:click="close()" aria-label="{{ __('access-center::messages.ui.close') }}">
                    <svg viewBox="0 0 20 20" aria-hidden="true"><path d="M5 5l10 10M15 5L5 15" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg>
                </button>
            </header>

            <div class="{{ $ui('sheet-body') }}">
                <p class="{{ $ui('sheet-description') }}" dir="auto" x-show="permission.description" x-text="permission.description"></p>

                <p class="{{ $ui('note') }}" x-show="permission.requires?.length" x-text="unmetText({ kind: 'custom', permissions: [permission.name] }, permission)"></p>

                <label class="{{ $ui('field') }}" x-data="{ value: permission.name }" x-effect="value = permission.name" x-show="canRenamePermission(permission)">
                    <span class="{{ $ui('label') }}">{{ __('access-center::messages.ui.fields.name') }}</span>
                    <input
                        type="text"
                        class="{{ $ui('input input-code') }}"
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
                        class="{{ $ui('hint') }}"
                        :data-error="value.trim() !== permission.name && permissionNameError(value, permission.id) ? 'true' : null"
                        x-text="(value.trim() !== permission.name && permissionNameError(value, permission.id)) || t('fields.permission_name_hint')"
                    ></span>
                </label>

                <section class="{{ $ui('sheet-section') }}" aria-labelledby="ac-permission-roles">
                    <h3 class="{{ $ui('section-title') }}" id="ac-permission-roles">
                        <span>{{ __('access-center::messages.ui.permission_sheet.roles') }}</span>
                        <span class="{{ $ui('count') }}" x-text="number(rolesWith(permission).length)"></span>
                    </h3>
                    <ul class="{{ $ui('people-list') }}">
                        <template x-for="role in draft.roles" :key="role.id">
                            <li class="{{ $ui('grant') }}" :data-state="cellState(role, permission.name)" :style="roleStyle(role)">
                                <label class="{{ $ui('grant-row') }}">
                                    <span class="{{ $ui('glyph glyph-small') }}" aria-hidden="true">
                                        <template x-if="roleIcon(role)"><span class="{{ $ui('glyph-icon') }}" x-html="roleIcon(role)"></span></template>
                                        <template x-if="!roleIcon(role)"><span x-text="initial(role.label)"></span></template>
                                    </span>
                                    <span class="{{ $ui('grant-text') }}">
                                        <span class="{{ $ui('grant-label') }}" dir="auto" x-text="role.label"></span>
                                        <span class="{{ $ui('grant-description') }}" x-text="role.kind === 'super' ? t('every_permission') : rolePeople(role)"></span>
                                    </span>
                                    <input
                                        type="checkbox"
                                        role="switch"
                                        class="{{ $ui('switch') }}"
                                        :checked="role.kind === 'super' || role.permissions.includes(permission.name)"
                                        :disabled="!canToggle(role)"
                                        x-on:change="toggle(role.id, permission.name)"
                                    >
                                </label>
                            </li>
                        </template>
                    </ul>
                </section>

                <section class="{{ $ui('sheet-section') }}" x-show="peopleWith(permission).length" aria-labelledby="ac-permission-people">
                    <h3 class="{{ $ui('section-title') }}" id="ac-permission-people">
                        <span>{{ __('access-center::messages.ui.permission_sheet.people') }}</span>
                        <span class="{{ $ui('count') }}" x-text="number(peopleWith(permission).length)"></span>
                    </h3>
                    <ul class="{{ $ui('people-list') }}">
                        <template x-for="person in peopleWith(permission)" :key="person.id">
                            <li class="{{ $ui('person-row') }}">
                                <span class="{{ $ui('avatar') }}" aria-hidden="true" x-text="initial(person.name)"></span>
                                <span class="{{ $ui('person-text') }}">
                                    <span class="{{ $ui('person-name') }}" x-text="person.name"></span>
                                    <span class="{{ $ui('person-contact') }}" x-show="person.contact" x-text="person.contact"></span>
                                </span>
                            </li>
                        </template>
                    </ul>
                </section>

                <section class="{{ $ui('danger-zone') }}" x-show="canDeletePermission(permission)">
                    <button type="button" class="{{ $ui('button button-danger') }}" x-show="!confirmingDelete" x-on:click="confirmingDelete = true">{{ __('access-center::messages.ui.permission_sheet.delete') }}</button>
                    <div class="{{ $ui('confirm') }}" x-show="confirmingDelete" role="alert">
                        <p x-text="t('permission_sheet.delete_confirm', { name: permission.name })"></p>
                        <div class="{{ $ui('confirm-actions') }}">
                            <button type="button" class="{{ $ui('button button-danger') }}" x-on:click="deletePermission(permission.id)">{{ __('access-center::messages.ui.sheet.delete_yes') }}</button>
                            <button type="button" class="{{ $ui('button') }}" x-on:click="confirmingDelete = false">{{ __('access-center::messages.ui.cancel') }}</button>
                        </div>
                    </div>
                </section>
            </div>
        </div>
    </template>
</aside>
