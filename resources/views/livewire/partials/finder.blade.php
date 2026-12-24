{{-- Find someone: to open their panel, or to add them to a role. --}}
<dialog class="{{ $ui('dialog finder') }}" x-ref="finderDialog" aria-labelledby="ac-finder-title" x-on:close="finder.request++">
    <form class="{{ $ui('dialog-body') }}" method="dialog" x-on:submit.prevent="finder.results.length === 1 && pickPerson(finder.results[0])" novalidate>
        <h2 class="{{ $ui('dialog-title') }}" id="ac-finder-title" x-text="finderRole ? t('finder.title_role', { role: finderRole.label }) : t('finder.title')"></h2>

        <label class="{{ $ui('field') }}">
            <span class="{{ $ui('label') }}">{{ __('access-center::messages.ui.finder.search') }}</span>
            <input
                type="search"
                class="{{ $ui('input') }}"
                maxlength="100"
                autocomplete="off"
                spellcheck="false"
                x-ref="finderInput"
                x-model="finder.term"
                x-on:input.debounce.300ms="searchFinder()"
                aria-describedby="ac-finder-hint"
                aria-controls="ac-finder-results"
            >
            <span class="{{ $ui('hint') }}" id="ac-finder-hint">{{ __('access-center::messages.ui.finder.hint') }}</span>
        </label>

        <div class="{{ $ui('finder-results') }}" id="ac-finder-results" aria-live="polite">
            <p class="{{ $ui('muted') }}" x-show="finder.searching">{{ __('access-center::messages.ui.finder.searching') }}</p>
            <p class="{{ $ui('alert alert-error') }}" x-show="!finder.searching && finder.failed">{{ __('access-center::messages.ui.finder.failed') }}</p>
            <p class="{{ $ui('alert alert-warning') }}" x-show="!finder.searching && finder.limited">{{ __('access-center::messages.ui.finder.limited') }}</p>
            <p class="{{ $ui('muted') }}" x-show="!finder.searching && !finder.failed && !finder.limited && finder.searched !== '' && !finder.results.length">{{ __('access-center::messages.ui.finder.none') }}</p>

            <ul class="{{ $ui('people-list') }}" x-show="!finder.searching && finder.results.length">
                <template x-for="result in finder.results" :key="result.id">
                    <li>
                        <button
                            type="button"
                            class="{{ $ui('person-row person-open') }}"
                            :aria-disabled="(finderState(result).member || finderState(result).block !== null).toString()"
                            x-on:click="pickPerson(result)"
                        >
                            <span class="{{ $ui('avatar') }}" aria-hidden="true">
                                <template x-if="safeUrl(result.avatar)"><img :src="safeUrl(result.avatar)" alt=""></template>
                                <template x-if="!safeUrl(result.avatar)"><span x-text="initial(result.name)"></span></template>
                            </span>
                            <span class="{{ $ui('person-text') }}">
                                <span class="{{ $ui('person-name') }}" dir="auto" x-text="result.name"></span>
                                <span class="{{ $ui('person-contact') }}" x-show="result.contact" x-text="result.contact"></span>
                            </span>
                            <span class="{{ $ui('tag') }}" x-show="finderState(result).member">{{ __('access-center::messages.ui.finder.member') }}</span>
                            <span class="{{ $ui('tag') }}" x-show="!finderState(result).member && finderState(result).known && !finderRole">{{ __('access-center::messages.ui.finder.has_access') }}</span>
                            <span class="{{ $ui('finder-block') }}" x-show="finderState(result).block !== null" x-text="finderState(result).block === 'not_allowed' ? t('finder.not_allowed') : t('person_sheet.blocked.' + finderState(result).block)"></span>
                        </button>
                    </li>
                </template>
            </ul>
        </div>

        <div class="{{ $ui('dialog-actions') }}">
            <button type="button" class="{{ $ui('button') }}" x-on:click="closeFinder()">{{ __('access-center::messages.ui.cancel') }}</button>
        </div>
    </form>
</dialog>
