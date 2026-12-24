{{-- The package's own toasts, for config('access-center.notifier') = 'toast'. --}}
<div class="ac-toasts" role="status" aria-live="polite">
    <template x-for="toast in toasts" :key="toast.id">
        <div class="ac-toast" :data-type="toast.type" x-transition.opacity>
            <span class="ac-toast-mark" aria-hidden="true"></span>
            <span class="ac-toast-text" x-text="toast.message"></span>
            <button type="button" class="ac-icon-button" x-on:click="dismiss(toast.id)" aria-label="{{ __('access-center::messages.ui.close') }}">
                <svg viewBox="0 0 20 20" aria-hidden="true"><path d="M6 6l8 8M14 6l-8 8" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg>
            </button>
        </div>
    </template>
</div>
