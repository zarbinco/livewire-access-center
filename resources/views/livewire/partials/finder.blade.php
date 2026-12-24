{{-- Find someone: to open their panel, or to add them to a role. --}}
<dialog class="ac-dialog ac-finder" x-ref="finderDialog" aria-labelledby="ac-finder-title" x-on:close="finder.request++">
    <form class="ac-dialog-body" method="dialog" x-on:submit.prevent="finder.results.length === 1 && pickPerson(finder.results[0])" novalidate>
        <h2 class="ac-dialog-title" id="ac-finder-title" x-text="finderRole ? t('finder.title_role', { role: finderRole.label }) : t('finder.title')"></h2>

        <label class="ac-field">
            <span class="ac-label">{{ __('access-center::messages.ui.finder.search') }}</span>
            <input
                type="search"
                class="ac-input"
                maxlength="100"
                autocomplete="off"
                spellcheck="false"
                x-ref="finderInput"
                x-model="finder.term"
                x-on:input.debounce.300ms="searchFinder()"
                aria-describedby="ac-finder-hint"
                aria-controls="ac-finder-results"
            >
            <span class="ac-hint" id="ac-finder-hint">{{ __('access-center::messages.ui.finder.hint') }}</span>
        </label>

        <div class="ac-finder-results" id="ac-finder-results" aria-live="polite">
            <p class="ac-muted" x-show="finder.searching">{{ __('access-center::messages.ui.finder.searching') }}</p>
            <p class="ac-alert ac-alert-error" x-show="!finder.searching && finder.failed">{{ __('access-center::messages.ui.finder.failed') }}</p>
            <p class="ac-alert ac-alert-warning" x-show="!finder.searching && finder.limited">{{ __('access-center::messages.ui.finder.limited') }}</p>
            <p class="ac-muted" x-show="!finder.searching && !finder.failed && !finder.limited && finder.searched !== '' && !finder.results.length">{{ __('access-center::messages.ui.finder.none') }}</p>

            <ul class="ac-people-list" x-show="!finder.searching && finder.results.length">
                <template x-for="result in finder.results" :key="result.id">
                    <li>
                        <button
                            type="button"
                            class="ac-person-row ac-person-open"
                            :aria-disabled="(finderState(result).member || finderState(result).block !== null).toString()"
                            x-on:click="pickPerson(result)"
                        >
                            <span class="ac-avatar" aria-hidden="true">
                                <template x-if="safeUrl(result.avatar)"><img :src="safeUrl(result.avatar)" alt=""></template>
                                <template x-if="!safeUrl(result.avatar)"><span x-text="initial(result.name)"></span></template>
                            </span>
                            <span class="ac-person-text">
                                <span class="ac-person-name" dir="auto" x-text="result.name"></span>
                                <span class="ac-person-contact" x-show="result.contact" x-text="result.contact"></span>
                            </span>
                            <span class="ac-tag" x-show="finderState(result).member">{{ __('access-center::messages.ui.finder.member') }}</span>
                            <span class="ac-tag" x-show="!finderState(result).member && finderState(result).known && !finderRole">{{ __('access-center::messages.ui.finder.has_access') }}</span>
                            <span class="ac-finder-block" x-show="finderState(result).block !== null" x-text="finderState(result).block === 'not_allowed' ? t('finder.not_allowed') : t('person_sheet.blocked.' + finderState(result).block)"></span>
                        </button>
                    </li>
                </template>
            </ul>
        </div>

        <div class="ac-dialog-actions">
            <button type="button" class="ac-button" x-on:click="closeFinder()">{{ __('access-center::messages.ui.cancel') }}</button>
        </div>
    </form>
</dialog>
