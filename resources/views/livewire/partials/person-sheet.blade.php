{{-- The open person: their roles, direct permissions and what they can do. --}}
<aside
    class="ac-sheet"
    id="ac-person-sheet"
    aria-labelledby="ac-person-sheet-title"
    x-show="selectedPerson"
    x-cloak
    x-transition.opacity
>
    <template x-for="person in (selectedPerson ? [selectedPerson] : [])" :key="person.id">
        <div class="ac-sheet-panel ac-sheet-person">
            <header class="ac-sheet-head">
                <span class="ac-avatar ac-avatar-large" aria-hidden="true">
                    <template x-if="safeUrl(person.avatar)"><img :src="safeUrl(person.avatar)" alt=""></template>
                    <template x-if="!safeUrl(person.avatar)"><span x-text="initial(person.name)"></span></template>
                    <span class="ac-online" x-show="person.online"></span>
                </span>
                <div class="ac-sheet-heading">
                    <h2 class="ac-sheet-title" id="ac-person-sheet-title" dir="auto" x-text="person.name"></h2>
                    <p class="ac-sheet-meta">
                        <span class="ac-tag ac-tag-online" x-show="person.online">{{ __('access-center::messages.ui.people_view.online') }}</span>
                        <span class="ac-person-contact" x-show="person.contact" x-text="person.contact"></span>
                        <a class="ac-link" x-show="safeUrl(person.url)" :href="safeUrl(person.url)" target="_blank" rel="noopener noreferrer">{{ __('access-center::messages.ui.person_sheet.profile') }}</a>
                    </p>
                </div>
                <button type="button" class="ac-icon-button" data-ac-sheet-close x-on:click="close()" aria-label="{{ __('access-center::messages.ui.close') }}">
                    <svg viewBox="0 0 20 20" aria-hidden="true"><path d="M5 5l10 10M15 5L5 15" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg>
                </button>
            </header>

            <div class="ac-sheet-body">
                <section class="ac-sheet-section" aria-labelledby="ac-person-roles">
                    <h3 class="ac-section-title" id="ac-person-roles">
                        <span>{{ __('access-center::messages.ui.person_sheet.roles') }}</span>
                        <span class="ac-count" x-text="number(person.roles.length)"></span>
                    </h3>
                    <ul class="ac-people-list">
                        <template x-for="role in draft.roles" :key="role.id">
                            <li class="ac-grant" :data-state="membershipState(person, role)" :style="roleStyle(role)">
                                <label class="ac-grant-row">
                                    <span class="ac-glyph ac-glyph-small" aria-hidden="true">
                                        <template x-if="roleIcon(role)"><span class="ac-glyph-icon" x-html="roleIcon(role)"></span></template>
                                        <template x-if="!roleIcon(role)"><span x-text="initial(role.label)"></span></template>
                                    </span>
                                    <span class="ac-grant-text">
                                        <span class="ac-grant-label" dir="auto" x-text="role.label"></span>
                                        <span class="ac-grant-description" x-text="assignBlock(person, role) && assignBlock(person, role) !== 'not_allowed' ? t('person_sheet.blocked.' + assignBlock(person, role)) : rolePermissions(role)"></span>
                                    </span>
                                    <input
                                        type="checkbox"
                                        role="switch"
                                        class="ac-switch"
                                        :checked="person.roles.some((id) => String(id) === String(role.id))"
                                        :disabled="!canAssign(person, role)"
                                        x-on:change="toggleRole(person.id, role.id)"
                                    >
                                </label>
                            </li>
                        </template>
                    </ul>
                </section>

                <section class="ac-sheet-section" x-show="canGrant(person) || (person.permissions ?? []).length" aria-labelledby="ac-person-direct">
                    <h3 class="ac-section-title" id="ac-person-direct">
                        <span>{{ __('access-center::messages.ui.person_sheet.direct') }}</span>
                        <span class="ac-count" x-text="number((person.permissions ?? []).length)"></span>
                    </h3>
                    <p class="ac-hint">{{ __('access-center::messages.ui.person_sheet.direct_hint') }}</p>
                    <template x-for="group in groups" :key="group.key">
                        <div class="ac-grant-group" x-show="canGrant(person) || group.permissions.some((permission) => (person.permissions ?? []).includes(permission.name))">
                            <p class="ac-group-label" x-text="group.label"></p>
                            <template x-for="permission in group.permissions" :key="permission.name">
                                <div class="ac-grant" :data-state="directState(person, permission.name)" x-show="canGrant(person) || (person.permissions ?? []).includes(permission.name)">
                                    <label class="ac-grant-row">
                                        <span class="ac-grant-text">
                                            <span class="ac-grant-label">
                                                <span x-text="permission.label"></span>
                                                <span class="ac-tag ac-tag-sensitive" x-show="permission.sensitive">{{ __('access-center::messages.ui.sensitive') }}</span>
                                            </span>
                                        </span>
                                        <input
                                            type="checkbox"
                                            role="switch"
                                            class="ac-switch"
                                            :checked="(person.permissions ?? []).includes(permission.name)"
                                            :disabled="!canGrant(person)"
                                            x-on:change="toggleDirect(person.id, permission.name)"
                                        >
                                    </label>
                                </div>
                            </template>
                        </div>
                    </template>
                </section>

                <section class="ac-sheet-section" aria-labelledby="ac-person-can">
                    <h3 class="ac-section-title" id="ac-person-can">
                        <span>{{ __('access-center::messages.ui.person_sheet.can') }}</span>
                        <span class="ac-count" x-text="personSummary(person)"></span>
                    </h3>
                    <p class="ac-note" x-show="effective(person).all">{{ __('access-center::messages.ui.person_sheet.all') }}</p>
                    <ul class="ac-effective" x-show="!effective(person).all && effective(person).permissions.length">
                        <template x-for="item in effective(person).permissions" :key="item.permission.name">
                            <li class="ac-effective-item">
                                <span class="ac-effective-label">
                                    <span x-text="item.permission.label"></span>
                                    <span class="ac-tag ac-tag-sensitive" x-show="item.permission.sensitive">{{ __('access-center::messages.ui.sensitive') }}</span>
                                </span>
                                <span class="ac-effective-source" x-text="names(item.sources)"></span>
                            </li>
                        </template>
                    </ul>
                    <p class="ac-muted" x-show="!effective(person).all && !effective(person).permissions.length">{{ __('access-center::messages.ui.person_sheet.nothing') }}</p>
                </section>

                <section class="ac-sheet-section" x-show="canSignOut(person)" aria-labelledby="ac-person-sessions">
                    <h3 class="ac-section-title" id="ac-person-sessions">
                        <span>{{ __('access-center::messages.ui.sign_out.title') }}</span>
                    </h3>
                    <p class="ac-hint" x-text="isActor(person) ? t('sign_out.self_hint') : t('sign_out.hint')"></p>
                    <button type="button" class="ac-button ac-button-small" x-show="!signOutFor(person).confirming" x-on:click="confirmSignOut(person.id)">{{ __('access-center::messages.ui.sign_out.button') }}</button>
                    <div class="ac-confirm" x-show="signOutFor(person).confirming" role="alert">
                        <p x-text="t('sign_out.confirm', { name: person.name })"></p>
                        <p class="ac-alert ac-alert-error" x-show="signOutFor(person).error" x-text="signOutFor(person).error"></p>
                        <div class="ac-confirm-actions">
                            <button type="button" class="ac-button ac-button-danger" :disabled="signOutFor(person).busy" x-on:click="signOutEverywhere(person.id)" x-text="signOutFor(person).busy ? t('sign_out.working') : t('sign_out.yes')"></button>
                            <button type="button" class="ac-button" :disabled="signOutFor(person).busy" x-on:click="cancelSignOut()">{{ __('access-center::messages.ui.cancel') }}</button>
                        </div>
                    </div>
                </section>

                <section class="ac-danger-zone" x-show="canRemoveAll(person)">
                    <button type="button" class="ac-button ac-button-danger" x-on:click="removeAllAccess(person.id)">{{ __('access-center::messages.ui.person_sheet.remove_all') }}</button>
                </section>
            </div>
        </div>
    </template>
</aside>
