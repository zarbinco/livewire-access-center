{{-- People, roles and permissions side by side, with lines to what the one in focus is linked to. --}}
<div class="{{ $ui('map-wrap') }}" wire:ignore x-init="watchMap($el)" x-effect="mapLit = mapLinks; requestMapDraw()">
    <p class="{{ $ui('hint map-hint') }}">{{ __('access-center::messages.ui.map.hint') }}</p>

    <div class="{{ $ui('map') }}" :data-active="mapActive ? 'true' : null" x-on:mouseleave="leaveMap()">
        <svg class="{{ $ui('map-lines') }}" x-ref="mapLines" aria-hidden="true" focusable="false"></svg>

        <section class="{{ $ui('map-column') }}" aria-labelledby="ac-map-people">
            <h3 class="{{ $ui('map-title') }}" id="ac-map-people">
                <span>{{ __('access-center::messages.ui.map.people') }}</span>
                <span class="{{ $ui('count') }}" x-text="number(draft.people.length)"></span>
            </h3>
            <p class="{{ $ui('muted') }}" x-show="!draft.people.length">{{ __('access-center::messages.ui.people_view.empty') }}</p>
            <ul class="{{ $ui('map-list') }}">
                <template x-for="person in draft.people" :key="person.id">
                    <li>
                        <button
                            type="button"
                            class="{{ $ui('map-item') }}"
                            aria-controls="ac-person-sheet"
                            :data-map-key="'person:' + person.id"
                            :data-map="mapState('person', person.id)"
                            x-on:mouseenter="hoverMap('person', person.id)"
                            x-on:focus="hoverMap('person', person.id)"
                            x-on:blur="leaveMap()"
                            x-on:click="selectPerson(person.id)"
                        >
                            <span class="{{ $ui('avatar avatar-small') }}" aria-hidden="true">
                                <template x-if="safeUrl(person.avatar)"><img :src="safeUrl(person.avatar)" alt=""></template>
                                <template x-if="!safeUrl(person.avatar)"><span x-text="initial(person.name)"></span></template>
                                <span class="{{ $ui('online') }}" x-show="person.online"></span>
                            </span>
                            <span class="{{ $ui('map-label') }}" dir="auto" x-text="person.name"></span>
                        </button>
                    </li>
                </template>
            </ul>
        </section>

        <section class="{{ $ui('map-column') }}" aria-labelledby="ac-map-roles">
            <h3 class="{{ $ui('map-title') }}" id="ac-map-roles">
                <span>{{ __('access-center::messages.ui.map.roles') }}</span>
                <span class="{{ $ui('count') }}" x-text="number(draft.roles.length)"></span>
            </h3>
            <ul class="{{ $ui('map-list') }}">
                <template x-for="role in draft.roles" :key="role.id">
                    <li>
                        <button
                            type="button"
                            class="{{ $ui('map-item map-role') }}"
                            aria-controls="ac-role-sheet"
                            :style="roleStyle(role)"
                            :data-map-key="'role:' + role.id"
                            :data-map="mapState('role', role.id)"
                            x-on:mouseenter="hoverMap('role', role.id)"
                            x-on:focus="hoverMap('role', role.id)"
                            x-on:blur="leaveMap()"
                            x-on:click="select(role.id)"
                        >
                            <span class="{{ $ui('glyph glyph-small') }}" aria-hidden="true">
                                <template x-if="roleIcon(role)"><span class="{{ $ui('glyph-icon') }}" x-html="roleIcon(role)"></span></template>
                                <template x-if="!roleIcon(role)"><span x-text="initial(role.label)"></span></template>
                            </span>
                            <span class="{{ $ui('map-text') }}">
                                <span class="{{ $ui('map-label') }}" dir="auto" x-text="role.label"></span>
                                <span class="{{ $ui('map-meta') }}" x-text="rolePeople(role)"></span>
                            </span>
                        </button>
                    </li>
                </template>
            </ul>
        </section>

        <section class="{{ $ui('map-column') }}" aria-labelledby="ac-map-permissions">
            <h3 class="{{ $ui('map-title') }}" id="ac-map-permissions">
                <span>{{ __('access-center::messages.ui.map.permissions') }}</span>
                <span class="{{ $ui('count') }}" x-text="number(draft.permissions.length)"></span>
            </h3>
            <template x-for="group in groups" :key="group.key">
                <div class="{{ $ui('map-group') }}">
                    <p class="{{ $ui('group-label') }}" x-text="group.label"></p>
                    <ul class="{{ $ui('map-list') }}">
                        <template x-for="permission in group.permissions" :key="permission.name">
                            <li>
                                <button
                                    type="button"
                                    class="{{ $ui('map-item') }}"
                                    aria-controls="ac-permission-sheet"
                                    :data-map-key="'permission:' + permission.name"
                                    :data-map="mapState('permission', permission.name)"
                                    x-on:mouseenter="hoverMap('permission', permission.name)"
                                    x-on:focus="hoverMap('permission', permission.name)"
                                    x-on:blur="leaveMap()"
                                    x-on:click="selectPermission(permission.id)"
                                >
                                    <span class="{{ $ui('map-label') }}" x-text="permission.label"></span>
                                    <span class="{{ $ui('tag tag-sensitive') }}" x-show="permission.sensitive">{{ __('access-center::messages.ui.sensitive') }}</span>
                                </button>
                            </li>
                        </template>
                    </ul>
                </div>
            </template>
        </section>
    </div>
</div>
