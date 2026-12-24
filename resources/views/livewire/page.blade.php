<div
    class="{{ $ui->root() }}"
    id="access-center"
    data-ac-theme="{{ $theme }}"
    data-ac-ui="{{ $ui->kit() }}"
    @if ($font === 'inherit') data-ac-font="inherit" @elseif ($font !== null) style="--ac-font: {{ $font }}" @endif
    dir="{{ $rtl ? 'rtl' : 'ltr' }}"
    x-data="accessCenter"
    x-on:keydown.window="onKeydown($event)"
    x-on:access-center-notify.window="notify($event.detail)"
>
    @assets
        <link rel="stylesheet" href="{{ $assets->url('access-center.css') }}">
        <script src="{{ $assets->url('access-center.js') }}"></script>
    @endassets

    <script type="application/json" data-ac-config>@json($client)</script>

    <header class="{{ $ui('header') }}">
        <div class="{{ $ui('heading') }}">
            <h1 class="{{ $ui('title') }}">{{ __('access-center::messages.title') }}</h1>
            <p class="{{ $ui('subtitle') }}">{{ __('access-center::messages.description') }}</p>
        </div>

        @if ($readOnly)
            <p class="{{ $ui('badge') }}" role="status">{{ __('access-center::messages.read_only_badge') }}</p>
        @endif
    </header>

    @if ($readOnly)
        <p class="{{ $ui('notice') }}">{{ __('access-center::messages.read_only') }}</p>
    @endif

    <dl class="{{ $ui('stats') }}" aria-label="{{ __('access-center::messages.stats.label') }}">
        @foreach ($stats as $key => $value)
            <div class="{{ $ui('stat') }}">
                <dt class="{{ $ui('stat-label') }}">{{ __('access-center::messages.stats.'.$key) }}</dt>
                <dd class="{{ $ui('stat-value') }}" x-text="number(stats.{{ $key }})">{{ \Zarbinco\AccessCenter\Facades\AccessCenter::formatNumber($value) }}</dd>
            </div>
        @endforeach
        @if ($findings)
            <div class="{{ $ui('stat stat-findings') }}" :data-level="findingsLevel">
                <dt class="{{ $ui('stat-label') }}">{{ __('access-center::messages.ui.findings.label') }}</dt>
                <dd class="{{ $ui('stat-value') }}">
                    <button type="button" class="{{ $ui('stat-button') }}" aria-controls="ac-findings-sheet" :aria-expanded="findingsOpen.toString()" x-on:click="openFindings()">
                        <span x-text="number(findings.length)"></span>
                        <span class="{{ $ui('stat-note') }}" x-text="findingsLevel === 'clear' ? t('findings.clear') : t('findings.show')"></span>
                    </button>
                </dd>
            </div>
        @endif
    </dl>

    @if ($views === [])
        <p class="{{ $ui('empty') }}">{{ __('access-center::messages.no_views') }}</p>
    @else
        <div class="{{ $ui('view-bar') }}">
            <div class="{{ $ui('tabs') }}" role="tablist" aria-label="{{ __('access-center::messages.views.label') }}" x-on:keydown="onTabKey($event)">
                @foreach ($views as $key)
                    <button
                        type="button"
                        role="tab"
                        class="{{ $ui('tab') }}"
                        id="ac-tab-{{ $key }}"
                        aria-controls="ac-panel"
                        aria-selected="{{ $view === $key ? 'true' : 'false' }}"
                        tabindex="{{ $view === $key ? '0' : '-1' }}"
                        wire:click="$set('view', '{{ $key }}')"
                    >{{ __('access-center::messages.views.'.$key) }}</button>
                @endforeach
            </div>
            @if ($palette)
                <button type="button" class="{{ $ui('button palette-button') }}" x-on:click="openPalette()" aria-haspopup="dialog">
                    <svg viewBox="0 0 20 20" aria-hidden="true"><circle cx="8.5" cy="8.5" r="5.5" fill="none" stroke="currentColor" stroke-width="1.6"/><path d="M13 13l4 4" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"/></svg>
                    <span>{{ __('access-center::messages.ui.palette.open') }}</span>
                    <kbd class="{{ $ui('kbd') }}" x-text="paletteShortcut">Ctrl K</kbd>
                </button>
            @endif
        </div>

        <section class="{{ $ui('panel') }}" id="ac-panel" role="tabpanel" aria-labelledby="ac-tab-{{ $view }}" wire:key="ac-panel-{{ $view }}">
            @if ($view === 'map')
                @include('access-center::livewire.partials.map')
            @elseif ($view === 'matrix')
                @include('access-center::livewire.partials.matrix')
            @elseif ($view === 'people')
                @include('access-center::livewire.partials.people')
            @endif
        </section>
    @endif

    {{-- Drawn by the page's script; Livewire leaves it alone. --}}
    <div class="{{ $ui('overlays') }}" wire:ignore>
        @unless ($readOnly)
            @include('access-center::livewire.partials.changes-bar')
            @include('access-center::livewire.partials.new-role')
            @include('access-center::livewire.partials.new-permission')
            @include('access-center::livewire.partials.finder')
            @include('access-center::livewire.partials.review')
        @endunless
        @include('access-center::livewire.partials.role-sheet')
        @include('access-center::livewire.partials.permission-sheet')
        @include('access-center::livewire.partials.person-sheet')
        @if ($findings)
            @include('access-center::livewire.partials.findings-sheet')
        @endif
        @if ($palette)
            @include('access-center::livewire.partials.palette')
        @endif
        @include('access-center::livewire.partials.toasts')
    </div>
</div>
