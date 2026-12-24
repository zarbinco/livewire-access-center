{{-- Things worth a look, with a way to open each one and a fix where there is one. --}}
<aside
    class="ac-sheet"
    id="ac-findings-sheet"
    aria-labelledby="ac-findings-title"
    x-show="findingsOpen"
    x-cloak
    x-transition.opacity
>
    <div class="ac-sheet-panel ac-sheet-findings">
        <header class="ac-sheet-head">
            <div class="ac-sheet-heading">
                <h2 class="ac-sheet-title" id="ac-findings-title">{{ __('access-center::messages.ui.findings.title') }}</h2>
                <p class="ac-sheet-meta">{{ __('access-center::messages.ui.findings.hint') }}</p>
            </div>
            <button type="button" class="ac-icon-button" data-ac-sheet-close x-on:click="close()" aria-label="{{ __('access-center::messages.ui.close') }}">
                <svg viewBox="0 0 20 20" aria-hidden="true"><path d="M5 5l10 10M15 5L5 15" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg>
            </button>
        </header>

        <div class="ac-sheet-body">
            <p class="ac-empty" x-show="!findings.length">{{ __('access-center::messages.ui.findings.clear') }}</p>

            <ul class="ac-findings" x-show="findings.length">
                <template x-for="finding in findings" :key="finding.key">
                    <li class="ac-finding" :data-level="finding.level">
                        <span class="ac-finding-mark" aria-hidden="true"></span>
                        <div class="ac-finding-body">
                            <span class="ac-sr-only" x-text="t('findings.levels.' + finding.level)"></span>
                            <p class="ac-finding-text" x-text="finding.text"></p>
                            <div class="ac-finding-actions">
                                <button type="button" class="ac-button ac-button-small ac-button-primary" x-show="finding.fix" x-on:click="fixFinding(finding)">{{ __('access-center::messages.ui.findings.fix') }}</button>
                                <button type="button" class="ac-button ac-button-small" x-show="canOpenFinding(finding)" x-on:click="openFinding(finding)">{{ __('access-center::messages.ui.findings.open') }}</button>
                            </div>
                        </div>
                    </li>
                </template>
            </ul>
        </div>
    </div>
</aside>
