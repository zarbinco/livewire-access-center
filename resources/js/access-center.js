/**
 * Behaviour of the Access Center page, written for the Alpine.js copy that
 * ships with Livewire. Built to resources/dist/access-center.js.
 */

import { countChanges, describeChanges, isNewRole } from './lib/changes.js';
import { autoColor, cellState, clone, findById, initial, membersOf, permissionGroups, sameId, unmetRequirements } from './lib/model.js';
import { createText } from './lib/text.js';

const TAB_KEYS = ['ArrowLeft', 'ArrowRight', 'Home', 'End'];

const HISTORY_LIMIT = 100;

const COLOR = /^#[0-9a-f]{6}$/;

const NAME_LENGTH = 255;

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

        /** Earlier drafts, as JSON, for undo. */
        history: [],
        coalescing: null,
        nextKey: 1,

        /** Id of the role open in the panel. */
        selected: null,
        confirmingDelete: false,
        returnFocus: null,
        activeCell: [0, 0],
        newRole: { name: '', label: '', from: '', errors: {} },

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
            this.history = [];
            this.coalescing = null;

            if (this.selected !== null && !this.findRole(this.selected)) {
                this.selected = null;
            }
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

        iconLabel(name) {
            return String(name).replaceAll('-', ' ');
        },

        /* What the viewer may do */

        /**
         * Whether an action is turned on and the viewer may take it. The
         * server checks again, with the subject, when the change is applied.
         */
        allowed(action) {
            return !this.config.readOnly && this.config.features[action] === true && this.config.can[action] === true;
        },

        get canCreateRole() {
            return this.allowed('roles.create');
        },

        canToggle(role) {
            return Boolean(role) && role.kind !== 'super' && this.allowed('roles.permissions');
        },

        canRename(role) {
            return Boolean(role) && role.kind === 'custom' && this.allowed(isNewRole(role) ? 'roles.create' : 'roles.update');
        },

        canEditDetails(role) {
            return Boolean(role) && this.allowed(isNewRole(role) ? 'roles.create' : 'roles.update');
        },

        canEditAppearance(role) {
            return Boolean(role) && this.allowed('roles.appearance');
        },

        canDelete(role) {
            return Boolean(role) && role.kind === 'custom' && (isNewRole(role) || this.allowed('roles.delete'));
        },

        /* Staged changes */

        get changes() {
            return describeChanges(this.base, this.draft);
        },

        get changeCount() {
            return countChanges(this.changes);
        },

        get canUndo() {
            return this.history.length > 0;
        },

        /**
         * Change the draft and remember the step for undo. Changes with the
         * same coalesce key in a row, such as dragging the colour picker,
         * are one step.
         */
        mutate(change, coalesce = null) {
            if (coalesce === null || coalesce !== this.coalescing) {
                this.history.push(JSON.stringify(this.draft));

                if (this.history.length > HISTORY_LIMIT) {
                    this.history.shift();
                }
            }

            this.coalescing = coalesce;
            change();
        },

        undo() {
            const previous = this.history.pop();

            if (previous === undefined) {
                return;
            }

            this.draft = JSON.parse(previous);
            this.coalescing = null;
            this.keepSelection();
        },

        /** Drop every staged change; undo brings them back. */
        discard() {
            if (!this.changeCount) {
                return;
            }

            this.mutate(() => {
                this.draft = clone(this.base);
            });
            this.coalescing = null;
            this.keepSelection();
        },

        keepSelection() {
            if (this.selected !== null && !this.findRole(this.selected)) {
                this.selected = null;
            }

            this.confirmingDelete = false;
        },

        toggle(roleId, name) {
            const role = this.findRole(roleId);

            if (!this.canToggle(role) || !this.findPermission(name)) {
                return;
            }

            this.mutate(() => {
                role.permissions = role.permissions.includes(name)
                    ? role.permissions.filter((held) => held !== name)
                    : [...role.permissions, name];
            });
        },

        /** Give the role the first choice of each requirement it lacks. */
        fixUnmet(roleId, name) {
            const role = this.findRole(roleId);
            const missing = this.unmet(role, this.findPermission(name)).map((group) => group[0]);

            if (!this.canToggle(role) || !missing.length) {
                return;
            }

            this.mutate(() => {
                role.permissions = [...new Set([...role.permissions, ...missing])];
            });
        },

        /**
         * Why a role name cannot be used, or null when it can.
         */
        nameError(value, roleId = null) {
            const name = String(value ?? '').trim();
            const folded = name.toLocaleLowerCase();

            if (name === '') {
                return this.t('errors.name_required');
            }

            if ([...name].length > NAME_LENGTH) {
                return this.t('errors.name_long', { max: NAME_LENGTH });
            }

            if (this.config.reserved.some((reserved) => reserved.toLocaleLowerCase() === folded)) {
                return this.t('errors.name_reserved');
            }

            if (this.draft.roles.some((role) => !sameId(role.id, roleId) && role.name.toLocaleLowerCase() === folded)) {
                return this.t('errors.name_taken');
            }

            return null;
        },

        rename(roleId, value) {
            const role = this.findRole(roleId);
            const name = String(value ?? '').trim();

            if (!this.canRename(role) || name === role.name || this.nameError(name, roleId)) {
                return false;
            }

            this.mutate(() => {
                // A label that repeats the name follows it.
                if (role.label === role.name) {
                    role.label = name;
                }

                role.name = name;
            });

            return true;
        },

        /** An empty label shows the name. */
        setLabel(roleId, value) {
            const role = this.findRole(roleId);
            const label = String(value ?? '').trim().slice(0, NAME_LENGTH) || role?.name;

            if (!this.canEditDetails(role) || label === role.label) {
                return;
            }

            this.mutate(() => {
                role.label = label;
            });
        },

        setDescription(roleId, value) {
            const role = this.findRole(roleId);
            const description = String(value ?? '').trim().slice(0, 2000) || null;

            if (!this.canEditDetails(role) || description === role.description) {
                return;
            }

            this.mutate(() => {
                role.description = description;
            });
        },

        /** A hex colour, or null for the automatic one. */
        setColor(roleId, value) {
            const role = this.findRole(roleId);
            const color = value === null ? null : String(value).trim().toLowerCase();

            if (!this.canEditAppearance(role) || (color !== null && !COLOR.test(color)) || color === role.color) {
                return;
            }

            this.mutate(() => {
                role.color = color;
            }, `color:${roleId}`);
        },

        /** An icon name, or null for the first letter. */
        setIcon(roleId, icon) {
            const role = this.findRole(roleId);

            if (!this.canEditAppearance(role) || (icon !== null && !this.config.icons[icon]) || icon === role.icon) {
                return;
            }

            this.mutate(() => {
                role.icon = icon;
            });
        },

        deleteRole(roleId) {
            const role = this.findRole(roleId);

            if (!this.canDelete(role)) {
                return;
            }

            this.mutate(() => {
                this.draft.roles = this.draft.roles.filter((candidate) => !sameId(candidate.id, roleId));

                for (const person of this.draft.people) {
                    person.roles = person.roles.filter((id) => !sameId(id, roleId));
                }
            });

            this.close();
        },

        /* New role */

        openNewRole(fromId = '') {
            if (!this.canCreateRole) {
                return;
            }

            this.newRole = { name: '', label: '', from: fromId === '' ? '' : String(fromId), errors: {} };
            this.$refs.newRoleDialog?.showModal();
            this.$nextTick(() => this.$refs.newRoleName?.focus());
        },

        /** Roles whose permissions a new role can start with. */
        get startingRoles() {
            return this.draft.roles.filter((role) => role.kind !== 'super');
        },

        createRole() {
            const name = this.newRole.name.trim();
            const error = this.nameError(name);

            this.newRole.errors = error ? { name: error } : {};

            if (error || !this.canCreateRole) {
                return false;
            }

            const source = this.newRole.from === '' ? null : this.findRole(this.newRole.from);
            const key = `new-${this.nextKey++}`;
            const role = {
                id: key,
                key,
                name,
                label: this.newRole.label.trim().slice(0, NAME_LENGTH) || name,
                description: null,
                color: null,
                icon: null,
                kind: 'custom',
                permissions: source && this.allowed('roles.permissions') ? [...source.permissions] : [],
                members: [],
            };

            this.mutate(() => {
                this.draft.roles.push(role);
            });
            this.$refs.newRoleDialog?.close();
            this.select(key);

            return true;
        },

        /* Role panel */

        get selectedRole() {
            return this.selected === null ? null : this.findRole(this.selected);
        },

        /**
         * Open a role in the panel; opening the open role closes it.
         */
        select(roleId) {
            if (this.selected !== null && sameId(this.selected, roleId)) {
                this.close();

                return;
            }

            const active = globalThis.document?.activeElement;

            if (active && !active.closest?.('.ac-sheet')) {
                this.returnFocus = active;
            }

            this.selected = roleId;
            this.confirmingDelete = false;
            this.coalescing = null;
            this.$nextTick?.(() => this.$root?.querySelector?.('[data-ac-sheet-close]')?.focus({ preventScroll: true }));
        },

        close() {
            this.selected = null;
            this.confirmingDelete = false;

            const origin = this.returnFocus;
            this.returnFocus = null;

            if (origin?.isConnected) {
                origin.focus({ preventScroll: true });
            }
        },

        /**
         * Page-wide keys: Ctrl or Cmd + Z undoes, Escape closes the panel.
         *
         * @param {KeyboardEvent} event
         */
        onKeydown(event) {
            if (event.defaultPrevented || event.target?.closest?.('dialog[open]')) {
                return;
            }

            const typing = /^(INPUT|TEXTAREA|SELECT)$/.test(event.target?.tagName ?? '') || event.target?.isContentEditable;

            if ((event.ctrlKey || event.metaKey) && !event.shiftKey && event.key.toLowerCase() === 'z' && !typing && this.canUndo) {
                event.preventDefault();
                this.undo();
            } else if (event.key === 'Escape' && this.selected !== null) {
                event.preventDefault();
                this.close();
            }
        },

        /* Matrix */

        isActiveCell(row, column) {
            return this.activeCell[0] === row && this.activeCell[1] === column;
        },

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
