{{-- Ctrl K: find a role, permission or person, or run an action. --}}
<dialog class="ac-dialog ac-palette" x-ref="paletteDialog" aria-label="{{ __('access-center::messages.ui.palette.label') }}">
    <div class="ac-palette-body">
        <label class="ac-search ac-palette-search">
            <span class="ac-sr-only">{{ __('access-center::messages.ui.palette.label') }}</span>
            <svg viewBox="0 0 20 20" aria-hidden="true"><circle cx="8.5" cy="8.5" r="5.5" fill="none" stroke="currentColor" stroke-width="1.6"/><path d="M13 13l4 4" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"/></svg>
            <input
                type="text"
                class="ac-input"
                role="combobox"
                aria-autocomplete="list"
                aria-expanded="true"
                aria-controls="ac-palette-options"
                autocomplete="off"
                spellcheck="false"
                placeholder="{{ __('access-center::messages.ui.palette.placeholder') }}"
                x-ref="paletteInput"
                x-model="palette.query"
                x-on:input="palette.active = 0"
                x-on:keydown="onPaletteKey($event)"
                :aria-activedescendant="paletteResults.length ? 'ac-palette-option-' + palette.active : null"
            >
        </label>

        <ul class="ac-palette-options" id="ac-palette-options" role="listbox" aria-label="{{ __('access-center::messages.ui.palette.label') }}">
            <template x-for="(item, index) in paletteResults" :key="item.key">
                <li
                    class="ac-palette-option"
                    role="option"
                    :id="'ac-palette-option-' + index"
                    :aria-selected="(index === palette.active).toString()"
                    x-on:mousemove="palette.active = index"
                    x-on:click="runPaletteItem(item)"
                >
                    <span class="ac-palette-kind" x-text="t('palette.kinds.' + item.kind)"></span>
                    <span class="ac-palette-label" dir="auto" x-text="item.label"></span>
                    <span class="ac-palette-detail" dir="auto" x-show="item.detail && item.detail !== item.label" x-text="item.detail"></span>
                </li>
            </template>
        </ul>
        <p class="ac-muted ac-palette-empty" x-show="!paletteResults.length">{{ __('access-center::messages.ui.palette.none') }}</p>
        <p class="ac-hint ac-palette-hint">{{ __('access-center::messages.ui.palette.hint') }}</p>
    </div>
</dialog>
