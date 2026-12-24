<div
    class="ac"
    id="access-center"
    data-ac-theme="{{ $theme }}"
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

    <header class="ac-header">
        <div class="ac-heading">
            <h1 class="ac-title">{{ __('access-center::messages.title') }}</h1>
            <p class="ac-subtitle">{{ __('access-center::messages.description') }}</p>
        </div>

        @if ($readOnly)
            <p class="ac-badge" role="status">{{ __('access-center::messages.read_only_badge') }}</p>
        @endif
    </header>

    @if ($readOnly)
        <p class="ac-notice">{{ __('access-center::messages.read_only') }}</p>
    @endif

    <dl class="ac-stats" aria-label="{{ __('access-center::messages.stats.label') }}">
        @foreach ($stats as $key => $value)
            <div class="ac-stat">
                <dt class="ac-stat-label">{{ __('access-center::messages.stats.'.$key) }}</dt>
                <dd class="ac-stat-value" x-text="number(stats.{{ $key }})">{{ \Zarbinco\AccessCenter\Facades\AccessCenter::formatNumber($value) }}</dd>
            </div>
        @endforeach
    </dl>

    @if ($views === [])
        <p class="ac-empty">{{ __('access-center::messages.no_views') }}</p>
    @else
        <div class="ac-tabs" role="tablist" aria-label="{{ __('access-center::messages.views.label') }}" x-on:keydown="onTabKey($event)">
            @foreach ($views as $key)
                <button
                    type="button"
                    role="tab"
                    class="ac-tab"
                    id="ac-tab-{{ $key }}"
                    aria-controls="ac-panel"
                    aria-selected="{{ $view === $key ? 'true' : 'false' }}"
                    tabindex="{{ $view === $key ? '0' : '-1' }}"
                    wire:click="$set('view', '{{ $key }}')"
                >{{ __('access-center::messages.views.'.$key) }}</button>
            @endforeach
        </div>

        <section class="ac-panel" id="ac-panel" role="tabpanel" aria-labelledby="ac-tab-{{ $view }}" wire:key="ac-panel-{{ $view }}">
            @if ($view === 'matrix')
                @include('access-center::livewire.partials.matrix')
            @elseif ($view === 'people')
                @include('access-center::livewire.partials.people')
            @else
                <p class="ac-empty">{{ __('access-center::messages.coming_soon') }}</p>
            @endif
        </section>
    @endif

    {{-- Drawn by the page's script; Livewire leaves it alone. --}}
    <div class="ac-overlays" wire:ignore>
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
        @include('access-center::livewire.partials.toasts')
    </div>
</div>
