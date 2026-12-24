{{-- The open role: its name, label, description, permissions, people, colour and icon. --}}
<aside
    class="{{ $ui('sheet') }}"
    id="ac-role-sheet"
    aria-labelledby="ac-role-sheet-title"
    x-show="selectedRole"
    x-cloak
    x-transition.opacity
>
    <template x-for="role in (selectedRole ? [selectedRole] : [])" :key="role.id">
        <div class="{{ $ui('sheet-panel') }}" :style="roleStyle(role)">
            <header class="{{ $ui('sheet-head') }}">
                <span class="{{ $ui('glyph glyph-large') }}" aria-hidden="true">
                    <template x-if="roleIcon(role)"><span class="{{ $ui('glyph-icon') }}" x-html="roleIcon(role)"></span></template>
                    <template x-if="!roleIcon(role)"><span x-text="initial(role.label)"></span></template>
                </span>
                <div class="{{ $ui('sheet-heading') }}">
                    <h2 class="{{ $ui('sheet-title') }}" id="ac-role-sheet-title" dir="auto" x-text="role.label"></h2>
                    <p class="{{ $ui('sheet-meta') }}">
                        <span class="{{ $ui('tag tag-kind') }}" :data-kind="role.kind" x-text="t('kinds.' + role.kind)"></span>
                        <span class="{{ $ui('tag tag-new') }}" x-show="role.key">{{ __('access-center::messages.ui.not_saved') }}</span>
                        <code class="{{ $ui('code') }}" x-text="role.name"></code>
                    </p>
                </div>
                <button type="button" class="{{ $ui('icon-button') }}" data-ac-sheet-close x-on:click="close()" aria-label="{{ __('access-center::messages.ui.close') }}">
                    <svg viewBox="0 0 20 20" aria-hidden="true"><path d="M5 5l10 10M15 5L5 15" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg>
                </button>
            </header>

            <div class="{{ $ui('sheet-body') }}">
                <p class="{{ $ui('note') }}" x-show="role.kind === 'super'">{{ __('access-center::messages.ui.sheet.super_note') }}</p>

                <section class="{{ $ui('fields') }}" x-show="canEditDetails(role) || canRename(role)">
                    <label class="{{ $ui('field') }}" x-data="{ value: role.name }" x-effect="value = role.name" x-show="canRename(role)">
                        <span class="{{ $ui('label') }}">{{ __('access-center::messages.ui.fields.name') }}</span>
                        <input
                            type="text"
                            class="{{ $ui('input input-code') }}"
                            maxlength="255"
                            dir="ltr"
                            autocomplete="off"
                            spellcheck="false"
                            x-model="value"
                            :aria-invalid="(value.trim() !== role.name && !!nameError(value, role.id)).toString()"
                            x-on:change="rename(role.id, value)"
                            x-on:keydown.enter.prevent="$event.target.blur()"
                        >
                        <span
                            class="{{ $ui('hint') }}"
                            :data-error="value.trim() !== role.name && nameError(value, role.id) ? 'true' : null"
                            x-text="(value.trim() !== role.name && nameError(value, role.id)) || t('fields.name_hint')"
                        ></span>
                    </label>

                    <label class="{{ $ui('field') }}" x-show="canEditDetails(role)">
                        <span class="{{ $ui('label') }}">{{ __('access-center::messages.ui.fields.label') }}</span>
                        <input
                            type="text"
                            class="{{ $ui('input') }}"
                            maxlength="255"
                            autocomplete="off"
                            dir="auto"
                            :value="role.label === role.name ? '' : role.label"
                            :placeholder="role.name"
                            x-on:change="setLabel(role.id, $event.target.value)"
                            x-on:keydown.enter.prevent="$event.target.blur()"
                        >
                        <span class="{{ $ui('hint') }}">{{ __('access-center::messages.ui.fields.label_hint') }}</span>
                    </label>

                    <label class="{{ $ui('field') }}" x-show="canEditDetails(role)">
                        <span class="{{ $ui('label') }}">{{ __('access-center::messages.ui.fields.description') }}</span>
                        <textarea
                            class="{{ $ui('input input-textarea') }}"
                            dir="auto"
                            rows="2"
                            maxlength="2000"
                            :value="role.description ?? ''"
                            x-on:change="setDescription(role.id, $event.target.value)"
                        ></textarea>
                    </label>
                </section>

                <p class="{{ $ui('sheet-description') }}" dir="auto" x-show="!canEditDetails(role) && role.description" x-text="role.description"></p>

                <section class="{{ $ui('sheet-section') }}" aria-labelledby="ac-sheet-permissions">
                    <h3 class="{{ $ui('section-title') }}" id="ac-sheet-permissions">
                        <span>{{ __('access-center::messages.ui.sheet.permissions') }}</span>
                        <span class="{{ $ui('count') }}" x-text="rolePermissions(role)"></span>
                    </h3>
                    <template x-for="group in groups" :key="group.key">
                        <div class="{{ $ui('grant-group') }}">
                            <p class="{{ $ui('group-label') }}" x-text="group.label"></p>
                            <template x-for="permission in group.permissions" :key="permission.name">
                                <div class="{{ $ui('grant') }}" :data-state="cellState(role, permission.name)">
                                    <label class="{{ $ui('grant-row') }}">
                                        <span class="{{ $ui('grant-text') }}">
                                            <span class="{{ $ui('grant-label') }}">
                                                <span x-text="permission.label"></span>
                                                <span class="{{ $ui('tag tag-sensitive') }}" x-show="permission.sensitive">{{ __('access-center::messages.ui.sensitive') }}</span>
                                            </span>
                                            <span class="{{ $ui('grant-description') }}" x-show="permission.description" x-text="permission.description"></span>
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
                                    <p class="{{ $ui('grant-warning') }}" x-show="unmet(role, permission).length">
                                        <span x-text="unmetText(role, permission)"></span>
                                        <button type="button" class="{{ $ui('link-button') }}" x-show="canToggle(role)" x-on:click="fixUnmet(role.id, permission.name)">{{ __('access-center::messages.ui.sheet.fix') }}</button>
                                    </p>
                                </div>
                            </template>
                        </div>
                    </template>
                </section>

                <section class="{{ $ui('sheet-section') }}" aria-labelledby="ac-sheet-people">
                    <h3 class="{{ $ui('section-title') }}" id="ac-sheet-people">
                        <span>{{ __('access-center::messages.ui.sheet.people') }}</span>
                        <span class="{{ $ui('count') }}" x-text="number(members(role).length)"></span>
                    </h3>
                    <p class="{{ $ui('muted') }}" x-show="!members(role).length">{{ __('access-center::messages.ui.sheet.no_people') }}</p>
                    <ul class="{{ $ui('people-list') }}" x-show="members(role).length">
                        <template x-for="person in members(role)" :key="person.id">
                            <li class="{{ $ui('member') }}">
                                <button type="button" class="{{ $ui('person-row person-open') }}" x-on:click="selectPerson(person.id)">
                                    <span class="{{ $ui('avatar') }}" aria-hidden="true" x-text="initial(person.name)"></span>
                                    <span class="{{ $ui('person-text') }}">
                                        <span class="{{ $ui('person-name') }}" dir="auto" x-text="person.name"></span>
                                        <span class="{{ $ui('person-contact') }}" x-show="person.contact" x-text="person.contact"></span>
                                    </span>
                                    <span class="{{ $ui('tag tag-new') }}" x-show="membershipState(person, role) === 'add'">{{ __('access-center::messages.ui.sheet.joining') }}</span>
                                </button>
                                <button
                                    type="button"
                                    class="{{ $ui('icon-button') }}"
                                    x-show="canAssign(person, role)"
                                    x-on:click="removeMember(role.id, person.id)"
                                    :aria-label="t('sheet.remove_member', { name: person.name })"
                                    :title="t('sheet.remove_member', { name: person.name })"
                                >
                                    <svg viewBox="0 0 20 20" aria-hidden="true"><path d="M5 10h10" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg>
                                </button>
                            </li>
                        </template>
                    </ul>
                    <button type="button" class="{{ $ui('button button-small') }}" x-show="canFindPeople" x-on:click="openFinder(role.id)">{{ __('access-center::messages.ui.sheet.add_members') }}</button>
                </section>

                <details class="{{ $ui('disclosure') }}" x-show="canEditAppearance(role)" :open="role.kind === 'super'">
                    <summary class="{{ $ui('disclosure-summary') }}">
                        <span class="{{ $ui('section-title') }}">{{ __('access-center::messages.ui.sheet.appearance') }}</span>
                        <span class="{{ $ui('swatch swatch-preview') }}" aria-hidden="true"></span>
                    </summary>

                    <div class="{{ $ui('appearance') }}">
                        <fieldset class="{{ $ui('fieldset') }}">
                            <legend class="{{ $ui('label') }}">{{ __('access-center::messages.ui.fields.color') }}</legend>
                            <div class="{{ $ui('swatches') }}">
                                <button
                                    type="button"
                                    class="{{ $ui('swatch-button swatch-auto') }}"
                                    :aria-pressed="(role.color === null).toString()"
                                    :style="{ '--ac-swatch': roleColor({ ...role, color: null }) }"
                                    x-on:click="setColor(role.id, null)"
                                    :title="t('fields.automatic_color')"
                                ><span class="{{ $ui('sr-only') }}" x-text="t('fields.automatic_color')"></span></button>
                                <template x-for="color in config.colors" :key="color">
                                    <button
                                        type="button"
                                        class="{{ $ui('swatch-button') }}"
                                        :style="{ '--ac-swatch': color }"
                                        :aria-pressed="(role.color === color).toString()"
                                        :title="color"
                                        x-on:click="setColor(role.id, color)"
                                    ><span class="{{ $ui('sr-only') }}" x-text="color"></span></button>
                                </template>
                                <label class="{{ $ui('color-input') }}" :title="t('fields.custom_color')">
                                    <span class="{{ $ui('sr-only') }}" x-text="t('fields.custom_color')"></span>
                                    <input type="color" :value="roleColor(role)" x-on:input="setColor(role.id, $event.target.value)">
                                </label>
                            </div>
                        </fieldset>

                        <fieldset class="{{ $ui('fieldset') }}">
                            <legend class="{{ $ui('label') }}">{{ __('access-center::messages.ui.fields.icon') }}</legend>
                            <div class="{{ $ui('icon-grid') }}">
                                <button
                                    type="button"
                                    class="{{ $ui('icon-choice') }}"
                                    :aria-pressed="(role.icon === null).toString()"
                                    x-on:click="setIcon(role.id, null)"
                                    :title="t('fields.letter_icon')"
                                ><span aria-hidden="true" x-text="initial(role.label)"></span><span class="{{ $ui('sr-only') }}" x-text="t('fields.letter_icon')"></span></button>
                                <template x-for="icon in config.iconChoices" :key="icon">
                                    <button
                                        type="button"
                                        class="{{ $ui('icon-choice') }}"
                                        :aria-pressed="(role.icon === icon).toString()"
                                        :aria-label="iconLabel(icon)"
                                        :title="iconLabel(icon)"
                                        x-on:click="setIcon(role.id, icon)"
                                        x-html="config.icons[icon] ?? ''"
                                    ></button>
                                </template>
                            </div>
                        </fieldset>
                    </div>
                </details>

                <section class="{{ $ui('danger-zone') }}" x-show="canDelete(role)">
                    <button type="button" class="{{ $ui('button button-danger') }}" x-show="!confirmingDelete" x-on:click="confirmingDelete = true">{{ __('access-center::messages.ui.sheet.delete') }}</button>
                    <div class="{{ $ui('confirm') }}" x-show="confirmingDelete" role="alert">
                        <p x-text="members(role).length ? t('sheet.delete_confirm', { role: role.label, people: tc('people', members(role).length) }) : t('sheet.delete_confirm_empty', { role: role.label })"></p>
                        <div class="{{ $ui('confirm-actions') }}">
                            <button type="button" class="{{ $ui('button button-danger') }}" x-on:click="deleteRole(role.id)">{{ __('access-center::messages.ui.sheet.delete_yes') }}</button>
                            <button type="button" class="{{ $ui('button') }}" x-on:click="confirmingDelete = false">{{ __('access-center::messages.ui.cancel') }}</button>
                        </div>
                    </div>
                </section>
            </div>
        </div>
    </template>
</aside>
