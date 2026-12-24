{{-- Things worth a look, with a way to open each one and a fix where there is one. --}}
<aside
    class="{{ $ui('sheet') }}"
    id="ac-findings-sheet"
    aria-labelledby="ac-findings-title"
    x-show="findingsOpen"
    x-cloak
    x-transition.opacity
>
    <div class="{{ $ui('sheet-panel sheet-findings') }}">
        <header class="{{ $ui('sheet-head') }}">
            <div class="{{ $ui('sheet-heading') }}">
                <h2 class="{{ $ui('sheet-title') }}" id="ac-findings-title">{{ __('access-center::messages.ui.findings.title') }}</h2>
                <p class="{{ $ui('sheet-meta') }}">{{ __('access-center::messages.ui.findings.hint') }}</p>
            </div>
            <button type="button" class="{{ $ui('icon-button') }}" data-ac-sheet-close x-on:click="close()" aria-label="{{ __('access-center::messages.ui.close') }}">
                <svg viewBox="0 0 20 20" aria-hidden="true"><path d="M5 5l10 10M15 5L5 15" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg>
            </button>
        </header>

        <div class="{{ $ui('sheet-body') }}">
            <p class="{{ $ui('empty') }}" x-show="!findings.length">{{ __('access-center::messages.ui.findings.clear') }}</p>

            <ul class="{{ $ui('findings') }}" x-show="findings.length">
                <template x-for="finding in findings" :key="finding.key">
                    <li class="{{ $ui('finding') }}" :data-level="finding.level">
                        <span class="{{ $ui('finding-mark') }}" aria-hidden="true"></span>
                        <div class="{{ $ui('finding-body') }}">
                            <span class="{{ $ui('sr-only') }}" x-text="t('findings.levels.' + finding.level)"></span>
                            <p class="{{ $ui('finding-text') }}" x-text="finding.text"></p>
                            <div class="{{ $ui('finding-actions') }}">
                                <button type="button" class="{{ $ui('button button-small button-primary') }}" x-show="finding.fix" x-on:click="fixFinding(finding)">{{ __('access-center::messages.ui.findings.fix') }}</button>
                                <button type="button" class="{{ $ui('button button-small') }}" x-show="canOpenFinding(finding)" x-on:click="openFinding(finding)">{{ __('access-center::messages.ui.findings.open') }}</button>
                            </div>
                        </div>
                    </li>
                </template>
            </ul>
        </div>
    </div>
</aside>
