{{-- Everyone who holds a role or a direct permission. Drawn by the page's script from the snapshot. --}}
<div class="ac-people-wrap" wire:ignore>
    <div class="ac-toolbar ac-toolbar-spread">
        <div class="ac-filters">
            <label class="ac-search">
                <span class="ac-sr-only">{{ __('access-center::messages.ui.people_view.search') }}</span>
                <svg viewBox="0 0 20 20" aria-hidden="true"><circle cx="8.5" cy="8.5" r="5.5" fill="none" stroke="currentColor" stroke-width="1.6"/><path d="M13 13l4 4" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"/></svg>
                <input type="search" class="ac-input" x-model="peopleQuery" placeholder="{{ __('access-center::messages.ui.people_view.search') }}" autocomplete="off">
            </label>
            <label class="ac-select">
                <span class="ac-sr-only">{{ __('access-center::messages.ui.people_view.role_filter') }}</span>
                <select class="ac-input" x-model="peopleRole">
                    <option value="">{{ __('access-center::messages.ui.people_view.all_roles') }}</option>
                    <template x-for="role in draft.roles" :key="role.id">
                        <option :value="String(role.id)" x-text="role.label"></option>
                    </template>
                </select>
            </label>
        </div>
        <button type="button" class="ac-button ac-button-primary" x-show="allowed('people.add')" x-cloak x-on:click="openFinder()">{{ __('access-center::messages.ui.finder.button') }}</button>
    </div>

    <p class="ac-empty" x-show="!draft.people.length" x-cloak>{{ __('access-center::messages.ui.people_view.empty') }}</p>
    <p class="ac-empty" x-show="draft.people.length && !visiblePeople.length" x-cloak>{{ __('access-center::messages.ui.people_view.no_match') }}</p>

    <ul class="ac-person-list" aria-label="{{ __('access-center::messages.ui.people_view.label') }}" x-show="visiblePeople.length">
        <template x-for="person in visiblePeople" :key="person.id">
            <li>
                <button
                    type="button"
                    class="ac-person-card"
                    aria-controls="ac-person-sheet"
                    :aria-expanded="(selectedPersonId !== null && String(selectedPersonId) === String(person.id)).toString()"
                    x-on:click="selectPerson(person.id)"
                >
                    <span class="ac-avatar" aria-hidden="true">
                        <template x-if="safeUrl(person.avatar)"><img :src="safeUrl(person.avatar)" alt=""></template>
                        <template x-if="!safeUrl(person.avatar)"><span x-text="initial(person.name)"></span></template>
                        <span class="ac-online" x-show="person.online"></span>
                    </span>
                    <span class="ac-person-text">
                        <span class="ac-person-name" dir="auto" x-text="person.name"></span>
                        <span class="ac-person-contact" x-show="person.contact" x-text="person.contact"></span>
                    </span>
                    <span class="ac-chips">
                        <template x-for="role in personRoles(person)" :key="role.id">
                            <span class="ac-chip" :style="roleStyle(role)" :data-state="membershipState(person, role)" x-text="role.label"></span>
                        </template>
                        <span class="ac-chip ac-chip-plain" x-show="(person.permissions ?? []).length" x-text="tc('people_view.direct_count', (person.permissions ?? []).length)"></span>
                        <span class="ac-chip ac-chip-plain" x-show="!person.roles.length && !(person.permissions ?? []).length">{{ __('access-center::messages.ui.person_sheet.no_access') }}</span>
                    </span>
                    <span class="ac-sr-only" x-show="person.online">{{ __('access-center::messages.ui.people_view.online') }}</span>
                </button>
            </li>
        </template>
    </ul>
</div>
