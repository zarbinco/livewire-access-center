{{-- Everyone who holds a role or a direct permission. Drawn by the page's script from the snapshot. --}}
<div class="{{ $ui('people-wrap') }}" wire:ignore>
    <div class="{{ $ui('toolbar toolbar-spread') }}">
        <div class="{{ $ui('filters') }}">
            <label class="{{ $ui('search') }}">
                <span class="{{ $ui('sr-only') }}">{{ __('access-center::messages.ui.people_view.search') }}</span>
                <svg viewBox="0 0 20 20" aria-hidden="true"><circle cx="8.5" cy="8.5" r="5.5" fill="none" stroke="currentColor" stroke-width="1.6"/><path d="M13 13l4 4" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"/></svg>
                <input type="search" class="{{ $ui('input') }}" x-model="peopleQuery" placeholder="{{ __('access-center::messages.ui.people_view.search') }}" autocomplete="off">
            </label>
            <label class="{{ $ui('select') }}">
                <span class="{{ $ui('sr-only') }}">{{ __('access-center::messages.ui.people_view.role_filter') }}</span>
                <select class="{{ $ui('input input-select') }}" x-model="peopleRole">
                    <option value="">{{ __('access-center::messages.ui.people_view.all_roles') }}</option>
                    <template x-for="role in draft.roles" :key="role.id">
                        <option :value="String(role.id)" x-text="role.label"></option>
                    </template>
                </select>
            </label>
        </div>
        <button type="button" class="{{ $ui('button button-primary') }}" x-show="allowed('people.add')" x-cloak x-on:click="openFinder()">{{ __('access-center::messages.ui.finder.button') }}</button>
    </div>

    <p class="{{ $ui('empty') }}" x-show="!draft.people.length" x-cloak>{{ __('access-center::messages.ui.people_view.empty') }}</p>
    <p class="{{ $ui('empty') }}" x-show="draft.people.length && !visiblePeople.length" x-cloak>{{ __('access-center::messages.ui.people_view.no_match') }}</p>

    <ul class="{{ $ui('person-list') }}" aria-label="{{ __('access-center::messages.ui.people_view.label') }}" x-show="visiblePeople.length">
        <template x-for="person in visiblePeople" :key="person.id">
            <li>
                <button
                    type="button"
                    class="{{ $ui('person-card') }}"
                    aria-controls="ac-person-sheet"
                    :aria-expanded="(selectedPersonId !== null && String(selectedPersonId) === String(person.id)).toString()"
                    x-on:click="selectPerson(person.id)"
                >
                    <span class="{{ $ui('avatar') }}" aria-hidden="true">
                        <template x-if="safeUrl(person.avatar)"><img :src="safeUrl(person.avatar)" alt=""></template>
                        <template x-if="!safeUrl(person.avatar)"><span x-text="initial(person.name)"></span></template>
                        <span class="{{ $ui('online') }}" x-show="person.online"></span>
                    </span>
                    <span class="{{ $ui('person-text') }}">
                        <span class="{{ $ui('person-name') }}" dir="auto" x-text="person.name"></span>
                        <span class="{{ $ui('person-contact') }}" x-show="person.contact" x-text="person.contact"></span>
                    </span>
                    <span class="{{ $ui('chips') }}">
                        <template x-for="role in personRoles(person)" :key="role.id">
                            <span class="{{ $ui('chip') }}" :style="roleStyle(role)" :data-state="membershipState(person, role)" x-text="role.label"></span>
                        </template>
                        <span class="{{ $ui('chip chip-plain') }}" x-show="(person.permissions ?? []).length" x-text="tc('people_view.direct_count', (person.permissions ?? []).length)"></span>
                        <span class="{{ $ui('chip chip-plain') }}" x-show="!person.roles.length && !(person.permissions ?? []).length">{{ __('access-center::messages.ui.person_sheet.no_access') }}</span>
                    </span>
                    <span class="{{ $ui('sr-only') }}" x-show="person.online">{{ __('access-center::messages.ui.people_view.online') }}</span>
                </button>
            </li>
        </template>
    </ul>
</div>
