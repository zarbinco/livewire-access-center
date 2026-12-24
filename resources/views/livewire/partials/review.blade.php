{{-- What the staged changes will do, before they are applied. --}}
<dialog
    class="{{ $ui('dialog dialog-wide') }}"
    x-ref="reviewDialog"
    aria-labelledby="ac-review-title"
    x-on:cancel="review.applying && $event.preventDefault()"
>
    <div class="{{ $ui('dialog-body') }}">
        <h2 class="{{ $ui('dialog-title') }}" id="ac-review-title">{{ __('access-center::messages.ui.review.title') }}</h2>

        <template x-if="review.stale">
            <div class="{{ $ui('alert alert-warning') }}" role="alert">
                <p>{{ __('access-center::messages.ui.review.stale') }}</p>
                <div class="{{ $ui('dialog-actions') }}">
                    <button type="button" class="{{ $ui('button button-primary') }}" x-on:click="restage()">{{ __('access-center::messages.ui.review.restage') }}</button>
                    <button type="button" class="{{ $ui('button') }}" x-on:click="reloadFresh()">{{ __('access-center::messages.ui.review.reload') }}</button>
                </div>
            </div>
        </template>

        <template x-if="!review.stale">
            <div class="{{ $ui('review') }}">
                <p class="{{ $ui('muted') }}" x-text="tc('changes.count', changeCount)"></p>

                <ul class="{{ $ui('review-list') }}">
                    <template x-for="item in reviewItems" :key="item.key">
                        <li class="{{ $ui('review-item') }}" :data-kind="item.kind">
                            <span class="{{ $ui('review-mark') }}" aria-hidden="true"></span>
                            <span class="{{ $ui('review-text') }}">
                                <span dir="auto" x-text="item.text"></span>
                                <span class="{{ $ui('review-detail') }}" x-show="item.detail" x-text="item.detail"></span>
                            </span>
                        </li>
                    </template>
                </ul>

                <p class="{{ $ui('alert alert-warning') }}" x-show="sensitiveGiven.length" x-text="t('review.sensitive', { list: permissionLabels(sensitiveGiven) })"></p>

                <div class="{{ $ui('alert alert-error') }}" role="alert" x-show="review.errors.length">
                    <p>{{ __('access-center::messages.ui.review.not_applied') }}</p>
                    <ul>
                        <template x-for="error in review.errors" :key="error">
                            <li x-text="error"></li>
                        </template>
                    </ul>
                </div>
            </div>
        </template>

        <div class="{{ $ui('dialog-actions') }}" x-show="!review.stale">
            <button type="button" class="{{ $ui('button button-primary') }}" x-on:click="apply()" :disabled="review.applying" :aria-busy="review.applying.toString()">
                <span x-show="!review.applying">{{ __('access-center::messages.ui.review.apply') }}</span>
                <span x-show="review.applying">{{ __('access-center::messages.ui.review.applying') }}</span>
            </button>
            <button type="button" class="{{ $ui('button') }}" x-on:click="closeReview()" :disabled="review.applying">{{ __('access-center::messages.ui.review.back') }}</button>
        </div>
    </div>
</dialog>
