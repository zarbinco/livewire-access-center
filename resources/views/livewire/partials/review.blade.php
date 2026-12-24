{{-- What the staged changes will do, before they are applied. --}}
<dialog
    class="ac-dialog ac-dialog-wide"
    x-ref="reviewDialog"
    aria-labelledby="ac-review-title"
    x-on:cancel="review.applying && $event.preventDefault()"
>
    <div class="ac-dialog-body">
        <h2 class="ac-dialog-title" id="ac-review-title">{{ __('access-center::messages.ui.review.title') }}</h2>

        <template x-if="review.stale">
            <div class="ac-alert ac-alert-warning" role="alert">
                <p>{{ __('access-center::messages.ui.review.stale') }}</p>
                <div class="ac-dialog-actions">
                    <button type="button" class="ac-button ac-button-primary" x-on:click="restage()">{{ __('access-center::messages.ui.review.restage') }}</button>
                    <button type="button" class="ac-button" x-on:click="reloadFresh()">{{ __('access-center::messages.ui.review.reload') }}</button>
                </div>
            </div>
        </template>

        <template x-if="!review.stale">
            <div class="ac-review">
                <p class="ac-muted" x-text="tc('changes.count', changeCount)"></p>

                <ul class="ac-review-list">
                    <template x-for="item in reviewItems" :key="item.key">
                        <li class="ac-review-item" :data-kind="item.kind">
                            <span class="ac-review-mark" aria-hidden="true"></span>
                            <span class="ac-review-text">
                                <span dir="auto" x-text="item.text"></span>
                                <span class="ac-review-detail" x-show="item.detail" x-text="item.detail"></span>
                            </span>
                        </li>
                    </template>
                </ul>

                <p class="ac-alert ac-alert-warning" x-show="sensitiveGiven.length" x-text="t('review.sensitive', { list: permissionLabels(sensitiveGiven) })"></p>

                <div class="ac-alert ac-alert-error" role="alert" x-show="review.errors.length">
                    <p>{{ __('access-center::messages.ui.review.not_applied') }}</p>
                    <ul>
                        <template x-for="error in review.errors" :key="error">
                            <li x-text="error"></li>
                        </template>
                    </ul>
                </div>
            </div>
        </template>

        <div class="ac-dialog-actions" x-show="!review.stale">
            <button type="button" class="ac-button ac-button-primary" x-on:click="apply()" :disabled="review.applying" :aria-busy="review.applying.toString()">
                <span x-show="!review.applying">{{ __('access-center::messages.ui.review.apply') }}</span>
                <span x-show="review.applying">{{ __('access-center::messages.ui.review.applying') }}</span>
            </button>
            <button type="button" class="ac-button" x-on:click="closeReview()" :disabled="review.applying">{{ __('access-center::messages.ui.review.back') }}</button>
        </div>
    </div>
</dialog>
