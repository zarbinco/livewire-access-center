{{-- Staged changes wait here until they are applied. --}}
<div class="{{ $ui('changes') }}" role="region" aria-label="{{ __('access-center::messages.ui.changes.label') }}" x-show="changeCount > 0" x-cloak x-transition.opacity>
    <p class="{{ $ui('changes-text') }}" role="status">
        <strong x-text="tc('changes.count', changeCount)"></strong>
        <span>{{ __('access-center::messages.ui.changes.not_saved') }}</span>
    </p>
    <div class="{{ $ui('changes-actions') }}">
        <button type="button" class="{{ $ui('button') }}" x-on:click="undo()" :disabled="!canUndo" aria-keyshortcuts="Control+Z Meta+Z">{{ __('access-center::messages.ui.changes.undo') }}</button>
        <button type="button" class="{{ $ui('button') }}" x-on:click="discard()">{{ __('access-center::messages.ui.changes.discard') }}</button>
        <button type="button" class="{{ $ui('button button-primary') }}" x-on:click="openReview()">{{ __('access-center::messages.ui.changes.review') }}</button>
    </div>
</div>
