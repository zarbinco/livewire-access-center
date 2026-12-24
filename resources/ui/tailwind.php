<?php

declare(strict_types=1);

/*
 * The 'tailwind' UI kit: Tailwind CSS v4 utilities, for apps without
 * daisyUI, such as the Laravel starter kits with Flux. Colours are the
 * page's own --ac-* variables, which follow the page's theme setting, use
 * Tailwind's zinc greys with this kit and Flux's accent colour when the app
 * has one. Layout comes from the package's own CSS.
 *
 * Keys are element names, as the views give them to $ui(). A key with
 * several names is used when an element has exactly those names; otherwise
 * the classes of each name are joined. Replace any entry from the app with
 * config('access-center.ui_classes').
 */

$button = 'inline-flex min-h-9 cursor-pointer items-center justify-center gap-1.5 whitespace-nowrap rounded-lg border px-3.5 py-1.5 text-sm font-medium shadow-xs transition-colors disabled:cursor-not-allowed disabled:opacity-50';
$small = 'inline-flex min-h-8 cursor-pointer items-center justify-center gap-1.5 whitespace-nowrap rounded-lg border px-3 py-1 text-sm font-medium shadow-xs transition-colors disabled:cursor-not-allowed disabled:opacity-50';
$tag = 'inline-flex items-center whitespace-nowrap rounded-md px-1.5 py-0.5 text-[0.6875rem] font-medium ring-1 ring-inset';
$alert = 'grid gap-2 rounded-lg border px-3.5 py-3 text-sm';
$chip = 'inline-flex items-center rounded-full px-2.5 py-0.5 text-[0.8125rem] font-medium';

return [
    'badge' => 'inline-flex items-center whitespace-nowrap rounded-full bg-(--ac-warning)/10 px-2.5 py-0.5 text-xs font-medium text-(--ac-text) ring-1 ring-(--ac-warning)/30 ring-inset',
    'notice' => 'rounded-lg border border-(--ac-warning)/40 bg-(--ac-warning)/8 px-4 py-3 text-sm',
    'stat' => 'rounded-xl border border-(--ac-border) bg-(--ac-bg) px-4 py-3.5 shadow-xs',
    'stat stat-findings' => 'rounded-xl border border-(--ac-border) bg-(--ac-bg) shadow-xs',
    'tabs' => 'inline-flex flex-wrap gap-1 rounded-lg bg-(--ac-surface) p-1 ring-1 ring-(--ac-border) ring-inset',
    'tab' => 'min-h-8 cursor-pointer rounded-md px-3 py-1 text-sm font-medium text-(--ac-muted) transition-colors hover:text-(--ac-text) aria-selected:bg-(--ac-bg) aria-selected:text-(--ac-text) aria-selected:shadow-xs',

    'tag' => $tag.' bg-(--ac-surface) text-(--ac-muted) ring-(--ac-border)',
    'tag tag-kind' => $tag.' bg-(--ac-surface) text-(--ac-muted) ring-(--ac-border) data-[kind=super]:bg-[var(--ac-role,var(--ac-primary))]/10 data-[kind=super]:text-(--ac-text) data-[kind=super]:ring-[var(--ac-role,var(--ac-primary))]/30',
    'tag tag-new' => $tag.' bg-(--ac-success)/10 text-(--ac-success) ring-(--ac-success)/25',
    'tag tag-sensitive' => $tag.' bg-(--ac-warning)/10 text-(--ac-warning) ring-(--ac-warning)/25',
    'tag tag-online' => $tag.' bg-(--ac-success)/10 text-(--ac-success) ring-(--ac-success)/25',
    'count' => 'rounded-full bg-(--ac-surface) px-2 py-0.5 text-xs font-medium text-(--ac-muted)',
    'chip' => $chip.' bg-[var(--ac-role,var(--ac-primary))]/15 text-(--ac-text) data-[state=add]:outline-2 data-[state=add]:-outline-offset-2 data-[state=add]:outline-dashed data-[state=add]:outline-(--ac-success)',
    'chip chip-plain' => $chip.' bg-(--ac-surface) text-(--ac-muted)',
    'kbd' => 'rounded border border-(--ac-border) bg-(--ac-surface) px-1.5 font-sans text-xs text-(--ac-muted)',

    'button' => $button.' border-(--ac-border) bg-(--ac-bg) text-(--ac-text) hover:bg-(--ac-surface)',
    'button button-primary' => $button.' border-transparent bg-(--ac-primary) text-(--ac-primary-text) hover:opacity-90',
    'button button-danger' => $button.' border-(--ac-danger)/40 bg-(--ac-bg) text-(--ac-danger) hover:bg-(--ac-danger)/10',
    'button button-small' => $small.' border-(--ac-border) bg-(--ac-bg) text-(--ac-text) hover:bg-(--ac-surface)',
    'button button-small button-primary' => $small.' border-transparent bg-(--ac-primary) text-(--ac-primary-text) hover:opacity-90',
    'button palette-button' => $button.' border-(--ac-border) bg-(--ac-bg) text-(--ac-muted) hover:bg-(--ac-surface)',
    'button-icon' => 'text-lg leading-none',
    'icon-button' => 'inline-grid size-9 flex-none cursor-pointer place-items-center rounded-lg text-(--ac-muted) transition-colors hover:bg-(--ac-surface) hover:text-(--ac-text)',
    'link-button' => 'cursor-pointer font-medium text-(--ac-primary) underline underline-offset-2 hover:no-underline',

    'input' => 'block min-h-9 w-full rounded-lg border border-(--ac-border) bg-(--ac-bg) px-3 py-1.5 text-sm text-(--ac-text) shadow-xs placeholder:text-(--ac-muted) aria-invalid:border-(--ac-danger)',
    'input-textarea' => 'resize-y',
    'switch' => 'relative h-5 w-9 flex-none cursor-pointer appearance-none rounded-full bg-(--ac-border) transition-colors before:absolute before:start-0.5 before:top-0.5 before:size-4 before:rounded-full before:bg-white before:shadow-xs before:transition-transform checked:bg-[var(--ac-role,var(--ac-primary))] checked:before:translate-x-4 disabled:cursor-not-allowed disabled:opacity-55 rtl:checked:before:-translate-x-4',

    'alert' => $alert.' border-(--ac-border) bg-(--ac-surface)',
    'alert alert-warning' => $alert.' border-(--ac-warning)/40 bg-(--ac-warning)/8',
    'alert alert-error' => $alert.' border-(--ac-danger)/40 bg-(--ac-danger)/8',
];
