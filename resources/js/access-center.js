/**
 * Behaviour of the Access Center page, written for the Alpine.js copy that
 * ships with Livewire. Built to resources/dist/access-center.js.
 */

import { autoColor, cellState, clone, findById, initial, membersOf, permissionGroups, unmetRequirements } from './lib/model.js';
import { createText } from './lib/text.js';

const TAB_KEYS = ['ArrowLeft', 'ArrowRight', 'Home', 'End'];

const EMPTY_SNAPSHOT = { guard: '', roles: [], permissions: [], people: [], sessions_supported: false, fingerprint: '', actor: null };

/**
 * The index of the tab to move to after a key press, or null when the key
 * does not move between tabs. On right-to-left pages the arrow keys follow
 * the order on screen.
 *
 * @param {number} current
 * @param {number} count
 * @param {string} key
 * @param {boolean} rtl
 * @returns {number|null}
 */
export function nextTabIndex(current, count, key, rtl = false) {
    if (count < 1 || !TAB_KEYS.includes(key)) {
        return null;
    }

    if (key === 'Home') {
        return 0;
    }

    if (key === 'End') {
        return count - 1;
    }

    const forward = (key === 'ArrowRight') !== rtl;

    return (current + (forward ? 1 : -1) + count) % count;
}

/**
 * The matrix cell to move to after an arrow key, as [row, column], or
 * null for other keys. Left and right follow the screen order.
 *
 * @param {number} row
 * @param {number} column
 * @param {string} key
 * @param {boolean} rtl
 * @returns {[number, number]|null}
 */
export function nextCell(row, column, key, rtl = false) {
    const steps = {
        ArrowUp: [-1, 0],
        ArrowDown: [1, 0],
        ArrowLeft: [0, rtl ? 1 : -1],
        ArrowRight: [0, rtl ? -1 : 1],
    };

    if (!steps[key]) {
        return null;
    }

    return [row + steps[key][0], column + steps[key][1]];
}

/**
 * The Alpine component on the page root: x-data="accessCenter". Its
 * settings come from the JSON in <script data-ac-config> inside the root.
 */
export function accessCenter() {
    return {
        config: { locale: 'en', features: {}, can: {}, readOnly: true, copy: {}, icons: {}, iconChoices: [], colors: [], reserved: [] },
        base: clone(EMPTY_SNAPSHOT),
        draft: clone(EMPTY_SNAPSHOT),
        text: createText({}, 'en'),

        init() {
            const source = this.$root?.querySelector?.('script[data-ac-config]');

            if (source) {
                this.configure(JSON.parse(source.textContent));
            }
        },

        /**
         * @param {object} config What the server sends: snapshot, locale, features, can, copy, icons, colors.
         */
        configure(config) {
            const { snapshot, ...settings } = config;

            this.config = { ...this.config, ...settings };
            this.text = createText(this.config.copy ?? {}, this.config.locale ?? 'en');
            this.load(snapshot ?? EMPTY_SNAPSHOT);
        },

        /**
         * Start again from a snapshot of what is saved.
         */
        load(snapshot) {
            this.base = clone({ ...EMPTY_SNAPSHOT, ...snapshot });
            this.draft = clone(this.base);
        },

        t(key, replacements = {}) {
            return this.text.t(key, replacements);
        },

        tc(key, count, replacements = {}) {
            return this.text.tc(key, count, replacements);
        },

        number(value) {
            return this.text.number(value);
        },

        /* Reading the snapshot */

        get stats() {
            return { roles: this.base.roles.length, permissions: this.base.permissions.length, people: this.base.people.length };
        },

        get groups() {
            return permissionGroups(this.draft.permissions, this.t('ungrouped'));
        },

        findRole(id, state = this.draft) {
            return findById(state.roles, id);
        },

        findPermission(name, state = this.draft) {
            return state.permissions.find((permission) => permission.name === name) ?? null;
        },

        members(role, state = this.draft) {
            return membersOf(role, state.people);
        },

        roleColor(role) {
            return role?.color ?? autoColor(role?.name ?? '', this.config.colors);
        },

        roleStyle(role) {
            return { '--ac-role': this.roleColor(role) };
        },

        roleIcon(role) {
            return role?.icon && this.config.icons[role.icon] ? this.config.icons[role.icon] : null;
        },

        initial(text) {
            return initial(text);
        },

        /**
         * How many people hold a role, as text.
         */
        rolePeople(role) {
            const count = this.members(role).length;

            return count ? this.tc('people', count) : this.t('nobody');
        },

        /**
         * How many permissions a role has, as text. Super roles have them all.
         */
        rolePermissions(role) {
            return role.kind === 'super' ? this.t('every_permission') : this.tc('permissions', role.permissions.length);
        },

        /* Matrix */

        cellState(role, permission) {
            return cellState(role, this.findRole(role.id, this.base), permission);
        },

        /**
         * What a screen reader says for a cell; the row and column headers
         * already name the permission and the role.
         */
        cellText(role, permission) {
            const state = this.t(`matrix.cell.${this.cellState(role, permission.name)}`);
            const unmet = this.unmetText(role, permission);

            return unmet ? `${state}. ${unmet}` : state;
        },

        unmet(role, permission) {
            return unmetRequirements(role, permission);
        },

        unmetText(role, permission) {
            return this.unmet(role, permission)
                .map((group) => this.t('matrix.needs', {
                    requirement: group.map((name) => this.findPermission(name)?.label ?? name).join(this.t('or')),
                }))
                .join(' ');
        },

        /**
         * Arrow keys move between the matrix cells.
         *
         * @param {KeyboardEvent} event
         */
        onMatrixKey(event) {
            const cell = event.target?.closest?.('[data-ac-cell]');

            if (!cell) {
                return;
            }

            const rtl = getComputedStyle(cell).direction === 'rtl';
            const next = nextCell(Number(cell.dataset.row), Number(cell.dataset.column), event.key, rtl);

            if (next === null) {
                return;
            }

            event.preventDefault();
            this.$root.querySelector(`[data-ac-cell][data-row="${next[0]}"][data-column="${next[1]}"]`)?.focus();
        },

        /**
         * Arrow keys, Home and End move between the view tabs.
         *
         * @param {KeyboardEvent} event
         */
        onTabKey(event) {
            const list = event.currentTarget;
            const tabs = [...list.querySelectorAll('[role="tab"]')];
            const rtl = getComputedStyle(list).direction === 'rtl';
            const next = nextTabIndex(Math.max(tabs.indexOf(event.target), 0), tabs.length, event.key, rtl);

            if (next === null) {
                return;
            }

            event.preventDefault();
            tabs[next].focus();
            tabs[next].click();
        },
    };
}

/**
 * Register the components with Alpine.
 *
 * @param {{ data: (name: string, callback: Function) => void }} Alpine
 */
export function register(Alpine) {
    Alpine.data('accessCenter', accessCenter);
}

if (typeof window !== 'undefined' && typeof document !== 'undefined') {
    if (window.Alpine) {
        register(window.Alpine);
    } else {
        document.addEventListener('alpine:init', () => register(window.Alpine));
    }
}
