<?php

declare(strict_types=1);

/*
 * The 'mary' UI kit: daisyUI 5 classes, the ones maryUI's components render,
 * so the controls take the app's daisyUI theme. Layout comes from the
 * package's own CSS, which takes its colours from the same theme.
 *
 * Keys are element names, as the views give them to $ui(). A key with
 * several names is used when an element has exactly those names; otherwise
 * the classes of each name are joined. Replace any entry from the app with
 * config('access-center.ui_classes').
 */

return [
    'badge' => 'badge badge-warning badge-soft',
    'notice' => 'alert alert-warning alert-soft text-sm',
    'stat' => 'card card-border bg-base-100 px-4 py-3.5',
    'stat stat-findings' => 'card card-border bg-base-100',
    'tabs' => 'tabs tabs-box tabs-sm',
    'tab' => 'tab font-semibold',

    'tag' => 'badge badge-sm badge-ghost',
    'tag tag-kind' => 'badge badge-sm badge-ghost data-[kind=super]:badge-primary data-[kind=super]:badge-soft',
    'tag tag-new' => 'badge badge-sm badge-success badge-soft',
    'tag tag-sensitive' => 'badge badge-sm badge-warning badge-soft',
    'tag tag-online' => 'badge badge-sm badge-success badge-soft',
    'count' => 'badge badge-sm badge-ghost',
    'chip' => 'badge badge-sm badge-soft [--badge-color:var(--ac-role,var(--color-primary))] data-[state=add]:outline-2 data-[state=add]:-outline-offset-2 data-[state=add]:outline-dashed data-[state=add]:outline-success',
    'chip chip-plain' => 'badge badge-sm badge-ghost',
    'kbd' => 'kbd kbd-sm',

    'button' => 'btn btn-sm',
    'button button-primary' => 'btn btn-sm btn-primary',
    'button button-danger' => 'btn btn-sm btn-error btn-outline',
    'button button-small' => 'btn btn-xs',
    'button button-small button-primary' => 'btn btn-xs btn-primary',
    'button palette-button' => 'btn btn-sm btn-ghost',
    'button-icon' => 'text-base leading-none',
    'icon-button' => 'btn btn-sm btn-square btn-ghost',
    'link-button' => 'link link-primary font-semibold',

    'input' => 'input input-sm',
    'input input-code' => 'input input-sm',
    'input input-select' => 'select select-sm',
    'input input-textarea' => 'textarea textarea-sm',
    'switch' => 'toggle toggle-sm checked:[--input-color:var(--ac-role,var(--color-primary))]',

    'alert' => 'alert alert-soft text-sm',
    'alert alert-warning' => 'alert alert-soft alert-warning text-sm',
    'alert alert-error' => 'alert alert-soft alert-error text-sm',
];
