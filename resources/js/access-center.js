/**
 * Behaviour of the Access Center page, written for the Alpine.js copy that
 * ships with Livewire. Built to resources/dist/access-center.js.
 */

import { buildChangeSet, countChanges, describeChanges, isNewPermission, isNewRole, rebase } from './lib/changes.js';
import { autoColor, cellState, clone, findById, initial, membersOf, permissionGroups, sameId, unmetRequirements } from './lib/model.js';
import { builtInFindings } from './lib/findings.js';
import { linkPath, mapLinks } from './lib/map.js';
import { nextOption, paletteResults } from './lib/palette.js';
import { createText } from './lib/text.js';

const TAB_KEYS = ['ArrowLeft', 'ArrowRight', 'Home', 'End'];

const HISTORY_LIMIT = 100;

const COLOR = /^#[0-9a-f]{6}$/;

const NAME_LENGTH = 255;

/** The group of a permission without one, as the server guesses it: "posts.create" is in "posts". */
const GROUP = /^([^.:\s]+)[.:\s]./u;

const TOAST_TIME = 5000;

/** How many names a review line lists before "and N more". */
const LIST_LIMIT = 4;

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
        config: { locale: 'en', rtl: false, features: {}, can: {}, readOnly: true, copy: {}, icons: {}, iconChoices: [], colors: [], groups: [], reserved: [] },
        base: clone(EMPTY_SNAPSHOT),
        draft: clone(EMPTY_SNAPSHOT),
        text: createText({}, 'en'),

        /** Earlier drafts, as JSON, for undo. */
        history: [],
        coalescing: null,
        nextKey: 1,

        /** Id of the role open in the panel. */
        selected: null,
        /** Id of the permission open in the panel. */
        selectedPermissionId: null,
        /** Id of the person open in the panel. */
        selectedPersonId: null,
        peopleQuery: '',
        peopleRole: '',
        /** The Ctrl K search. */
        palette: { query: '', active: 0 },
        /** Whether the findings panel is open. */
        findingsOpen: false,
        /** The person, role or permission pointed at in the Map view. */
        mapHover: null,
        /** What the map lights up, worked out once for each change. */
        mapLit: mapLinks(null, { roles: [], permissions: [], people: [] }),
        mapFrame: null,
        mapObserver: null,
        /** "Sign out everywhere" in the person panel. */
        signOut: { id: null, confirming: false, busy: false, error: null },
        /** The dialog that finds someone to add, to the page or to a role. */
        finder: { role: null, term: '', results: [], searching: false, searched: '', failed: false, limited: false, request: 0 },
        newPermission: { name: '', errors: {} },
        confirmingDelete: false,
        returnFocus: null,
        activeCell: [0, 0],
        newRole: { name: '', label: '', from: '', errors: {} },
        review: { applying: false, errors: [], stale: null },
        toasts: [],
        nextToast: 1,
        leaveGuards: [],

        init() {
            const source = this.$root?.querySelector?.('script[data-ac-config]');

            if (source) {
                this.configure(JSON.parse(source.textContent));
            }

            this.openFromAddress(globalThis.window?.location?.search ?? '');
            this.guardLeaving();
        },

        /**
         * Open the person or role the address names, such as ?person=5 or
         * ?role=2, so other pages of the app can link straight to them.
         */
        openFromAddress(search) {
            const query = new URLSearchParams(search);
            const person = query.get('person');
            const role = query.get('role');

            if (person !== null && this.findPerson(person)) {
                this.selectPerson(this.findPerson(person).id);
            } else if (role !== null && this.findRole(role)) {
                this.select(this.findRole(role).id);
            }
        },

        destroy() {
            this.mapObserver?.disconnect();
            this.mapObserver = null;

            for (const [target, name, listener] of this.leaveGuards) {
                target.removeEventListener(name, listener);
            }

            this.leaveGuards = [];
        },

        /**
         * Warn before leaving the page with changes that are not applied,
         * also when the app moves between pages with wire:navigate.
         */
        guardLeaving() {
            const win = globalThis.window;
            const doc = globalThis.document;

            if (!win || !doc) {
                return;
            }

            const unload = (event) => {
                if (this.changeCount > 0 && !this.review.applying) {
                    event.preventDefault();
                    event.returnValue = '';
                }
            };

            const navigate = (event) => {
                if (this.changeCount > 0 && !win.confirm(this.t('changes.leave'))) {
                    event.preventDefault();
                }
            };

            win.addEventListener('beforeunload', unload);
            doc.addEventListener('livewire:navigate', navigate);
            this.leaveGuards = [[win, 'beforeunload', unload], [doc, 'livewire:navigate', navigate]];
        },

        /**
         * @param {object} config What the server sends: snapshot, locale, features, can, copy, icons, colors.
         */
        configure(config) {
            const { snapshot, ...settings } = config;

            this.config = { ...this.config, ...settings };
            this.text = createText(this.config.copy ?? {}, this.config.locale ?? 'en', this.config.rtl === true);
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

            this.keepSelection();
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
            return permissionGroups(this.draft.permissions, this.t('ungrouped'), this.config.groups ?? []);
        },

        groupLabel(key) {
            return (this.config.groups ?? []).find((group) => group.key === key)?.label ?? key;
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

        /**
         * A link or image address from the people directory, if it is safe
         * to use: http, https, or a path on this site.
         */
        safeUrl(url) {
            const value = String(url ?? '').trim();

            return /^(https?:\/\/|\/(?!\/))/i.test(value) ? value : null;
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

        get canCreatePermission() {
            return this.allowed('permissions.create');
        },

        canRenamePermission(permission) {
            return Boolean(permission) && this.allowed(isNewPermission(permission) ? 'permissions.create' : 'permissions.update');
        },

        canDeletePermission(permission) {
            return Boolean(permission) && (isNewPermission(permission) || this.allowed('permissions.delete'));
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

            if (this.selectedPermissionId !== null && !this.selectedPermission) {
                this.selectedPermissionId = null;
            }

            if (this.selectedPersonId !== null && !this.selectedPerson) {
                this.selectedPersonId = null;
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

        /* Permissions */

        permissionNameError(value, id = null) {
            const name = String(value ?? '').trim();
            const folded = name.toLocaleLowerCase();

            if (name === '') {
                return this.t('errors.name_required');
            }

            if ([...name].length > NAME_LENGTH) {
                return this.t('errors.name_long', { max: NAME_LENGTH });
            }

            if (this.draft.permissions.some((permission) => !sameId(permission.id, id) && permission.name.toLocaleLowerCase() === folded)) {
                return this.t('errors.permission_taken');
            }

            return null;
        },

        /**
         * Rename a permission everywhere in the draft: roles and people keep it.
         */
        renamePermission(id, value) {
            const permission = findById(this.draft.permissions, id);
            const name = String(value ?? '').trim();

            if (!this.canRenamePermission(permission) || name === permission.name || this.permissionNameError(name, id)) {
                return false;
            }

            const from = permission.name;

            this.mutate(() => {
                if (permission.label === from) {
                    permission.label = name;
                    permission.group = name.match(GROUP)?.[1] ?? null;
                }

                permission.name = name;

                for (const holder of [...this.draft.roles, ...this.draft.people]) {
                    holder.permissions = (holder.permissions ?? []).map((held) => (held === from ? name : held));
                }
            });

            return true;
        },

        deletePermission(id) {
            const permission = findById(this.draft.permissions, id);

            if (!this.canDeletePermission(permission)) {
                return;
            }

            this.mutate(() => {
                this.draft.permissions = this.draft.permissions.filter((candidate) => !sameId(candidate.id, id));

                for (const holder of [...this.draft.roles, ...this.draft.people]) {
                    holder.permissions = (holder.permissions ?? []).filter((held) => held !== permission.name);
                }
            });

            this.close();
        },

        openNewPermission() {
            if (!this.canCreatePermission) {
                return;
            }

            this.newPermission = { name: '', errors: {} };
            this.$refs.newPermissionDialog?.showModal();
            this.$nextTick(() => this.$refs.newPermissionName?.focus());
        },

        createPermission() {
            const name = this.newPermission.name.trim();
            const error = this.permissionNameError(name);

            this.newPermission.errors = error ? { name: error } : {};

            if (error || !this.canCreatePermission) {
                return false;
            }

            const key = `new-permission-${this.nextKey++}`;

            this.mutate(() => {
                this.draft.permissions.push({ id: key, key, name, label: name, group: name.match(GROUP)?.[1] ?? null, description: null, requires: [], sensitive: false });
            });
            this.$refs.newPermissionDialog?.close();
            this.selectPermission(key);

            return true;
        },

        /** Roles that have a permission, super roles included. */
        rolesWith(permission) {
            return this.draft.roles.filter((role) => role.kind === 'super' || role.permissions.includes(permission.name));
        },

        /** People who were granted a permission outside their roles. */
        peopleWith(permission) {
            return this.draft.people.filter((person) => (person.permissions ?? []).includes(permission.name));
        },

        get selectedPermission() {
            return this.selectedPermissionId === null ? null : findById(this.draft.permissions, this.selectedPermissionId);
        },

        /**
         * Open a permission in the panel; opening the open one closes it.
         */
        selectPermission(id) {
            if (this.selectedPermissionId !== null && sameId(this.selectedPermissionId, id)) {
                this.close();

                return;
            }

            this.rememberFocus();
            this.selected = null;
            this.selectedPersonId = null;
            this.selectedPermissionId = id;
            this.findingsOpen = false;
            this.confirmingDelete = false;
            this.coalescing = null;
            this.focusSheet();
        },

        /* People */

        findPerson(id, state = this.draft) {
            return findById(state.people, id);
        },

        get selectedPerson() {
            return this.selectedPersonId === null ? null : this.findPerson(this.selectedPersonId);
        },

        /**
         * Open a person in the panel; opening the open one closes it.
         */
        selectPerson(id) {
            if (this.selectedPersonId !== null && sameId(this.selectedPersonId, id)) {
                this.close();

                return;
            }

            this.rememberFocus();
            this.selected = null;
            this.selectedPermissionId = null;
            this.selectedPersonId = id;
            this.findingsOpen = false;
            this.confirmingDelete = false;
            this.cancelSignOut();
            this.focusSheet();
        },

        /** People shown in the People view: the search and the role filter applied. */
        get visiblePeople() {
            const query = this.peopleQuery.trim().toLocaleLowerCase();

            return this.draft.people.filter((person) => {
                if (this.peopleRole !== '' && !person.roles.some((id) => sameId(id, this.peopleRole))) {
                    return false;
                }

                return query === '' || [person.name, person.contact].some((value) => String(value ?? '').toLocaleLowerCase().includes(query));
            });
        },

        personRoles(person) {
            return this.draft.roles.filter((role) => person.roles.some((id) => sameId(id, role.id)));
        },

        holdsSuper(person, state = this.draft) {
            return state.roles.some((role) => role.kind === 'super' && person.roles.some((id) => sameId(id, role.id)));
        },

        /** Whether the viewer holds a super role, as saved. Only they may give or take one. */
        get actorIsSuper() {
            const actor = this.base.actor === null || this.base.actor === undefined ? null : this.findPerson(this.base.actor, this.base);

            return actor !== null && this.holdsSuper(actor, this.base);
        },

        /** Whether the person had any role or direct permission before these changes. */
        hadAccess(person) {
            const before = this.findPerson(person.id, this.base);

            return Boolean(before) && (before.roles.length > 0 || (before.permissions ?? []).length > 0);
        },

        /**
         * Whether taking this role from this person would leave nobody with a super role.
         */
        isLastSuper(person, role) {
            if (role.kind !== 'super' || !person.roles.some((id) => sameId(id, role.id))) {
                return false;
            }

            return !this.draft.people.some((other) => (other === person
                ? other.roles.some((id) => !sameId(id, role.id) && this.findRole(id)?.kind === 'super')
                : this.holdsSuper(other)));
        },

        /** Why a role cannot be given to or taken from a person here, or null. */
        assignBlock(person, role) {
            if (!person || !role || !this.allowed(this.hadAccess(person) ? 'people.assign' : 'people.add')) {
                return 'not_allowed';
            }

            if (role.kind === 'super' && !this.actorIsSuper) {
                return 'super_only';
            }

            if (this.isLastSuper(person, role)) {
                return 'last_super';
            }

            return null;
        },

        canAssign(person, role) {
            return this.assignBlock(person, role) === null;
        },

        toggleRole(personId, roleId) {
            const person = this.findPerson(personId);
            const role = this.findRole(roleId);

            if (!this.canAssign(person, role)) {
                return;
            }

            this.mutate(() => {
                person.roles = person.roles.some((id) => sameId(id, roleId))
                    ? person.roles.filter((id) => !sameId(id, roleId))
                    : [...person.roles, role.id];
            });
        },

        canGrant(person) {
            return Boolean(person) && this.allowed('people.direct_permissions') && (this.hadAccess(person) || this.allowed('people.add'));
        },

        toggleDirect(personId, name) {
            const person = this.findPerson(personId);

            if (!this.canGrant(person) || !this.findPermission(name)) {
                return;
            }

            this.mutate(() => {
                const held = person.permissions ?? [];
                person.permissions = held.includes(name) ? held.filter((item) => item !== name) : [...held, name];
            });
        },

        /** Whether this viewer may take anything from the person here. */
        canRemoveAll(person) {
            return Boolean(person)
                && (person.roles.some((id) => this.canAssign(person, this.findRole(id)))
                    || (this.canGrant(person) && (person.permissions ?? []).length > 0));
        },

        /** Take every role and direct permission the person may lose here. */
        removeAllAccess(personId) {
            const person = this.findPerson(personId);

            if (!person) {
                return;
            }

            const roles = person.roles.filter((id) => this.canAssign(person, this.findRole(id)));
            const permissions = this.canGrant(person) ? [] : (person.permissions ?? []);

            if (roles.length === 0 && permissions.length === (person.permissions ?? []).length) {
                return;
            }

            this.mutate(() => {
                person.roles = person.roles.filter((id) => !roles.some((removed) => sameId(removed, id)));
                person.permissions = permissions;
            });
        },

        /** The state of a person's role: on, off, add or rem. */
        membershipState(person, role) {
            const now = person.roles.some((id) => sameId(id, role.id));
            const before = this.findPerson(person.id, this.base);
            const was = Boolean(before) && before.roles.some((id) => sameId(id, role.id));

            return now ? (was ? 'on' : 'add') : (was ? 'rem' : 'off');
        },

        directState(person, name) {
            const now = (person.permissions ?? []).includes(name);
            const before = this.findPerson(person.id, this.base);
            const was = Boolean(before) && (before.permissions ?? []).includes(name);

            return now ? (was ? 'on' : 'add') : (was ? 'rem' : 'off');
        },

        /**
         * What a person can do: each permission with where it comes from.
         *
         * @returns {{all: boolean, permissions: Array<{permission: object, sources: string[]}>}}
         */
        effective(person) {
            if (this.holdsSuper(person)) {
                return { all: true, permissions: [] };
            }

            const roles = this.personRoles(person);
            const permissions = [];

            for (const permission of this.draft.permissions) {
                const sources = roles.filter((role) => role.permissions.includes(permission.name)).map((role) => role.label);

                if ((person.permissions ?? []).includes(permission.name)) {
                    sources.push(this.t('person_sheet.direct_source'));
                }

                if (sources.length) {
                    permissions.push({ permission, sources });
                }
            }

            return { all: false, permissions };
        },

        personSummary(person) {
            const roles = this.personRoles(person);

            if (this.holdsSuper(person)) {
                return this.t('every_permission');
            }

            const count = this.effective(person).permissions.length;

            return roles.length || count ? this.tc('permissions', count) : this.t('person_sheet.no_access');
        },

        /* Add someone */

        /** Whether the viewer may add anyone: someone new, or a holder to a role. */
        get canFindPeople() {
            return this.allowed('people.add') || this.allowed('people.assign');
        },

        /**
         * Open the dialog that finds people. With a role, the person picked
         * joins that role; without one, their panel opens.
         */
        openFinder(roleId = null) {
            if (!this.canFindPeople || (roleId !== null && !this.findRole(roleId))) {
                return;
            }

            this.finder = { role: roleId, term: '', results: [], searching: false, searched: '', failed: false, limited: false, request: this.finder.request + 1 };
            this.$refs.finderDialog?.showModal();
            this.$nextTick(() => this.$refs.finderInput?.focus());
        },

        closeFinder() {
            this.finder.request++;
            this.$refs.finderDialog?.close();
        },

        get finderRole() {
            return this.finder.role === null ? null : this.findRole(this.finder.role);
        },

        /**
         * Search people who have access here, and everyone else on the
         * server when the viewer may add someone new.
         */
        async searchFinder() {
            const term = this.finder.term.trim();
            const request = ++this.finder.request;

            if ([...term].length < 2) {
                this.finder = { ...this.finder, results: [], searching: false, searched: '', failed: false, limited: false };

                return;
            }

            const query = term.toLocaleLowerCase();
            const local = this.draft.people.filter((person) => [person.name, person.contact]
                .some((value) => String(value ?? '').toLocaleLowerCase().includes(query)));
            let found = [];
            let failed = false;
            let limited = false;

            if (this.allowed('people.add') && this.$wire) {
                this.finder.searching = true;

                try {
                    const answer = await this.$wire.searchPeople(term);
                    found = answer?.people ?? [];
                    limited = answer?.limited === true;
                } catch {
                    failed = true;
                }

                if (request !== this.finder.request) {
                    return;
                }
            }

            const results = [...local];

            for (const person of Array.isArray(found) ? found : []) {
                if (!results.some((known) => sameId(known.id, person.id))) {
                    results.push(person);
                }
            }

            this.finder = { ...this.finder, results: results.slice(0, 12), searching: false, searched: term, failed, limited };
        },

        /** How a search result stands: who they are and whether they can be picked. */
        finderState(result) {
            const known = this.findPerson(result.id);
            const person = known ?? { ...result, roles: [], permissions: [] };
            const role = this.finderRole;

            if (role) {
                const member = person.roles.some((id) => sameId(id, role.id));

                return { known: Boolean(known), member, block: member ? null : this.assignBlock(person, role) };
            }

            return { known: Boolean(known), member: false, block: known || this.allowed('people.add') ? null : 'not_allowed' };
        },

        /**
         * Pick a search result: add them to the role, or open their panel,
         * adding them to the page first when they have no access yet.
         */
        pickPerson(result) {
            const state = this.finderState(result);

            if (state.block || state.member) {
                return;
            }

            const role = this.finderRole;
            const id = result.id;

            if (!state.known || role) {
                this.mutate(() => {
                    if (!state.known) {
                        const { id: personId, name, contact = null, avatar = null, url = null } = result;
                        this.draft.people.push({ id: personId, name, contact, avatar, url, online: false, roles: [], permissions: [] });
                    }

                    if (role) {
                        const person = this.findPerson(id);
                        person.roles = [...person.roles, role.id];
                    }
                });
            }

            this.closeFinder();

            if (!role) {
                this.selectPerson(id);
            }
        },

        /** Take a role from one of its members, from the role's panel. */
        removeMember(roleId, personId) {
            const person = this.findPerson(personId);
            const role = this.findRole(roleId);

            if (person && role && person.roles.some((id) => sameId(id, roleId))) {
                this.toggleRole(personId, roleId);
            }
        },

        /* Ctrl K search */

        get paletteShortcut() {
            const platform = globalThis.navigator?.userAgentData?.platform ?? globalThis.navigator?.platform ?? '';

            return /mac|iphone|ipad/i.test(platform) ? '⌘K' : 'Ctrl K';
        },

        /** Everything the search can find, actions first. */
        get paletteItems() {
            const items = [];
            const action = (key, label, run) => items.push({ key: `action:${key}`, kind: 'action', label, detail: null, run });

            for (const view of this.config.views ?? []) {
                action(`view:${view.key}`, this.t('palette.actions.view', { view: view.label }), () => this.$wire?.set?.('view', view.key));
            }

            if (this.config.features?.findings === true) {
                action('findings', this.t('palette.actions.findings'), () => this.openFindings());
            }

            if (this.canCreateRole) {
                action('new-role', this.t('new_role'), () => this.openNewRole());
            }

            if (this.canCreatePermission) {
                action('new-permission', this.t('new_permission'), () => this.openNewPermission());
            }

            if (this.allowed('people.add')) {
                action('add-person', this.t('finder.button'), () => this.openFinder());
            }

            if (this.changeCount > 0) {
                action('review', this.t('palette.actions.review'), () => this.openReview());
            }

            if (this.canUndo) {
                action('undo', this.t('changes.undo'), () => this.undo());
            }

            for (const role of this.draft.roles) {
                items.push({ key: `role:${role.id}`, kind: 'role', label: role.label ?? role.name, detail: role.name, run: () => this.select(role.id) });
            }

            for (const permission of this.draft.permissions) {
                items.push({ key: `permission:${permission.id}`, kind: 'permission', label: permission.label ?? permission.name, detail: permission.name, run: () => this.selectPermission(permission.id) });
            }

            for (const person of this.draft.people) {
                items.push({ key: `person:${person.id}`, kind: 'person', label: person.name, detail: person.contact ?? null, run: () => this.selectPerson(person.id) });
            }

            return items;
        },

        get paletteResults() {
            return paletteResults(this.palette.query, this.paletteItems);
        },

        openPalette() {
            if (this.config.features?.command_palette !== true || this.$refs?.paletteDialog?.open) {
                return;
            }

            this.palette = { query: '', active: 0 };
            this.$refs?.paletteDialog?.showModal();
            this.$nextTick?.(() => this.$refs?.paletteInput?.focus());
        },

        closePalette() {
            this.$refs?.paletteDialog?.close();
        },

        onPaletteKey(event) {
            const results = this.paletteResults;

            if (['ArrowDown', 'ArrowUp'].includes(event.key)) {
                event.preventDefault();
                this.palette.active = nextOption(this.palette.active, results.length, event.key);
                this.$nextTick?.(() => this.$root?.querySelector?.(`#ac-palette-option-${this.palette.active}`)?.scrollIntoView?.({ block: 'nearest' }));
            } else if (event.key === 'Enter') {
                event.preventDefault();
                this.runPaletteItem(results[this.palette.active]);
            }
        },

        /** Close the search and do what the chosen result says. */
        runPaletteItem(item) {
            if (!item) {
                return;
            }

            this.closePalette();
            item.run();
        },

        /* Findings */

        /**
         * The built-in findings on the staged state, then the app's own on
         * the saved state, each with its text and what it points at.
         */
        get findings() {
            if (this.config.features?.findings !== true) {
                return [];
            }

            const builtIn = builtInFindings(this.draft, { superPeopleMax: this.config.findings?.superPeopleMax }).map((finding) => ({
                key: finding.key,
                level: finding.level,
                text: this.findingText(finding),
                target: finding.role ? { type: 'role', id: finding.role.id }
                    : finding.person ? { type: 'person', id: finding.person.id }
                        : finding.permission ? { type: 'permission', id: finding.permission.name } : null,
                fix: finding.type === 'unmet' && this.canToggle(finding.role),
            }));

            const app = (this.config.findings?.app ?? []).map((finding) => ({
                key: `app:${finding.key}`,
                level: finding.level === 'warning' ? 'warning' : 'notice',
                text: String(finding.message ?? ''),
                target: finding.role !== null && finding.role !== undefined ? { type: 'role', id: finding.role }
                    : finding.person !== null && finding.person !== undefined ? { type: 'person', id: finding.person }
                        : finding.permission ? { type: 'permission', id: finding.permission } : null,
                fix: false,
            }));

            return [...builtIn, ...app].sort((a, b) => (a.level === b.level ? 0 : a.level === 'warning' ? -1 : 1));
        },

        get findingsLevel() {
            const findings = this.findings;

            return findings.some((finding) => finding.level === 'warning') ? 'warning' : findings.length ? 'notice' : 'clear';
        },

        findingText(finding) {
            const role = finding.role?.label ?? finding.role?.name ?? '';

            switch (finding.type) {
                case 'unmet':
                    return this.t('findings.unmet', { role, list: this.names(finding.permissions.map((permission) => permission.label ?? permission.name)) });
                case 'empty_role':
                    return this.t('findings.empty_role', { role });
                case 'role_gives_nothing':
                    return this.t('findings.role_gives_nothing', { role });
                case 'many_super':
                    return this.tc('findings.many_super', finding.count, { max: this.number(finding.max) });
                case 'direct':
                    return this.tc('findings.direct', finding.permissions.length, { person: finding.person.name });
                case 'unused_permission':
                    return this.t('findings.unused_permission', { permission: finding.permission.label ?? finding.permission.name });
                default:
                    return '';
            }
        },

        openFindings() {
            if (this.findingsOpen) {
                this.close();

                return;
            }

            this.rememberFocus();
            this.selected = null;
            this.selectedPermissionId = null;
            this.selectedPersonId = null;
            this.confirmingDelete = false;
            this.findingsOpen = true;
            this.focusSheet();
        },

        /** Whether a finding points at something that is still here. */
        canOpenFinding(finding) {
            const target = finding?.target;

            return Boolean(target) && Boolean(target.type === 'role' ? this.findRole(target.id)
                : target.type === 'person' ? this.findPerson(target.id)
                    : this.findPermission(target.id));
        },

        /** Open the role, person or permission a finding is about. */
        openFinding(finding) {
            if (!this.canOpenFinding(finding)) {
                return;
            }

            const { type, id } = finding.target;

            if (type === 'role') {
                this.select(this.findRole(id).id);
            } else if (type === 'person') {
                this.selectPerson(this.findPerson(id).id);
            } else {
                this.selectPermission(this.findPermission(id).id);
            }
        },

        /** Give a role every permission its permissions need, as one change. */
        fixRequirements(roleId) {
            const role = this.findRole(roleId);

            if (!this.canToggle(role)) {
                return;
            }

            const missing = new Set();

            for (const name of role.permissions) {
                for (const group of this.unmet(role, this.findPermission(name))) {
                    missing.add(group[0]);
                }
            }

            if (missing.size) {
                this.mutate(() => {
                    role.permissions = [...new Set([...role.permissions, ...missing])];
                });
            }
        },

        fixFinding(finding) {
            if (finding?.fix && finding.target?.type === 'role') {
                this.fixRequirements(finding.target.id);
            }
        },

        /* Map */

        /** The one the map is about: the one pointed at, or the open panel. */
        get mapActive() {
            if (this.mapHover) {
                return this.mapHover;
            }

            if (this.selectedPersonId !== null) {
                return { type: 'person', id: this.selectedPersonId };
            }

            if (this.selected !== null) {
                return { type: 'role', id: this.selected };
            }

            const permission = this.selectedPermission;

            return permission ? { type: 'permission', id: permission.name } : null;
        },

        get mapLinks() {
            return mapLinks(this.mapActive, this.draft);
        },

        /** 'current' for the one in focus, 'lit' for what it is linked to, else null. */
        mapState(type, id) {
            const active = this.mapActive;

            if (active && active.type === type && (type === 'permission' ? active.id === id : sameId(active.id, id))) {
                return 'current';
            }

            const lit = this.mapLit;
            const linked = type === 'person' ? lit.people.has(String(id))
                : type === 'role' ? lit.roles.has(String(id))
                    : lit.all || lit.permissions.has(id);

            return linked ? 'lit' : null;
        },

        hoverMap(type, id) {
            this.mapHover = { type, id };
        },

        leaveMap() {
            this.mapHover = null;
        },

        /** Redraw the lines when the map changes size. */
        watchMap(element) {
            this.mapObserver?.disconnect();
            this.mapObserver = null;

            if (globalThis.ResizeObserver) {
                this.mapObserver = new globalThis.ResizeObserver(() => this.requestMapDraw());
                this.mapObserver.observe(element);
            }

            this.requestMapDraw();
        },

        /** Draw the lines once, at the next frame, however often this is asked. */
        requestMapDraw() {
            const frame = globalThis.requestAnimationFrame;

            if (!frame) {
                this.drawMap();

                return;
            }

            if (this.mapFrame === null) {
                this.mapFrame = frame(() => {
                    this.mapFrame = null;
                    this.drawMap();
                });
            }
        },

        /** Draw a line for each link, between the items on the page. */
        drawMap() {
            const svg = this.$refs?.mapLines;
            const box = svg?.parentElement;

            if (!svg || !box) {
                return;
            }

            const items = new Map([...box.querySelectorAll('[data-map-key]')].map((element) => [element.dataset.mapKey, element]));
            const origin = box.getBoundingClientRect();
            const kinds = ['role', 'grant', 'direct'];

            // Only numbers and fixed names go into the markup.
            svg.innerHTML = this.mapLit.edges
                .filter(([from, to, kind]) => items.has(from) && items.has(to) && kinds.includes(kind))
                .map(([from, to, kind]) => `<path class="ac-map-line" data-kind="${kind}" d="${linkPath(items.get(from).getBoundingClientRect(), items.get(to).getBoundingClientRect(), origin)}"></path>`)
                .join('');
        },

        /* Sign out everywhere */

        canSignOut(person) {
            return Boolean(person) && this.allowed('sessions.sign_out');
        },

        isActor(person) {
            return Boolean(person) && this.base.actor !== null && this.base.actor !== undefined && sameId(person.id, this.base.actor);
        },

        /** The sign-out state, for this person only. */
        signOutFor(person) {
            return person && sameId(this.signOut.id, person.id) ? this.signOut : { id: null, confirming: false, busy: false, error: null };
        },

        confirmSignOut(personId) {
            this.signOut = { id: personId, confirming: true, busy: false, error: null };
        },

        cancelSignOut() {
            if (!this.signOut.busy) {
                this.signOut = { id: null, confirming: false, busy: false, error: null };
            }
        },

        /**
         * End the person's sessions on every device. This happens at once,
         * outside the staged changes.
         */
        async signOutEverywhere(personId) {
            const person = this.findPerson(personId);

            if (!this.canSignOut(person) || this.signOut.busy || !this.$wire) {
                return;
            }

            this.signOut = { id: personId, confirming: true, busy: true, error: null };
            let result;

            try {
                result = await this.$wire.signOutEverywhere(personId);
            } catch {
                result = { ok: false, error: this.t('sign_out.failed') };
            }

            if (!sameId(this.signOut.id, personId)) {
                return;
            }

            if (result?.ok && !this.isActor(person)) {
                for (const state of [this.base, this.draft]) {
                    const held = this.findPerson(personId, state);

                    if (held) {
                        held.online = false;
                    }
                }
            }

            this.signOut = result?.ok
                ? { id: null, confirming: false, busy: false, error: null }
                : { id: personId, confirming: true, busy: false, error: result?.error || this.t('sign_out.failed') };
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

            this.rememberFocus();
            this.selectedPermissionId = null;
            this.selectedPersonId = null;
            this.selected = roleId;
            this.findingsOpen = false;
            this.confirmingDelete = false;
            this.coalescing = null;
            this.focusSheet();
        },

        rememberFocus() {
            const active = globalThis.document?.activeElement;

            if (active && !active.closest?.('.ac-sheet')) {
                this.returnFocus = active;
            }
        },

        focusSheet() {
            this.$nextTick?.(() => {
                const buttons = [...(this.$root?.querySelectorAll?.('[data-ac-sheet-close]') ?? [])];
                buttons.find((button) => button.getClientRects().length > 0)?.focus({ preventScroll: true });
            });
        },

        close() {
            this.selected = null;
            this.selectedPermissionId = null;
            this.selectedPersonId = null;
            this.findingsOpen = false;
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

            if ((event.ctrlKey || event.metaKey) && !event.shiftKey && !event.altKey && event.key.toLowerCase() === 'k' && this.config.features?.command_palette === true) {
                event.preventDefault();
                this.openPalette();
            } else if ((event.ctrlKey || event.metaKey) && !event.shiftKey && event.key.toLowerCase() === 'z' && !typing && this.canUndo) {
                event.preventDefault();
                this.undo();
            } else if (event.key === 'Escape' && (this.selected !== null || this.selectedPermissionId !== null || this.selectedPersonId !== null || this.findingsOpen)) {
                event.preventDefault();
                this.close();
            }
        },

        /* Review and apply */

        openReview() {
            if (!this.changeCount) {
                return;
            }

            this.review = { applying: false, errors: [], stale: null };
            this.$refs.reviewDialog?.showModal();
        },

        closeReview() {
            if (!this.review.applying) {
                this.$refs.reviewDialog?.close();
            }
        },

        /**
         * A list of names for a review line: "A, B and 3 more".
         */
        names(list) {
            const shown = list.slice(0, LIST_LIMIT).join(this.t('list_separator'));

            return list.length > LIST_LIMIT ? this.t('review.and_more', { list: shown, count: list.length - LIST_LIMIT }) : shown;
        },

        permissionLabels(names) {
            return this.names(names.map((name) => this.findPermission(name)?.label ?? this.findPermission(name, this.base)?.label ?? name));
        },

        /**
         * The staged changes in words, for the review dialog.
         *
         * @returns {Array<{key: string, kind: string, text: string, detail: string|null}>}
         */
        get reviewItems() {
            const items = [];

            this.changes.forEach((change, index) => {
                const role = change.role?.label ?? change.role?.name ?? '';
                const person = change.person?.name ?? '';
                const add = (kind, text, detail = null) => items.push({ key: `${index}-${kind}-${items.length}`, kind, text, detail });

                switch (change.type) {
                    case 'permission.created':
                        add('add', this.t('review.permission_created', { name: change.permission?.name ?? '' }));
                        break;
                    case 'permission.renamed':
                        add('change', this.t('review.permission_renamed', { from: change.from, to: change.to }), this.t('review.rename_warning'));
                        break;
                    case 'permission.deleted': {
                        const holders = [...change.roles.map((item) => item.label), ...change.people.map((item) => item.name)];
                        add('remove', this.t('review.permission_deleted', { name: change.permission.label ?? change.permission.name }), holders.length
                            ? this.t('review.lose_permission', { holders: this.names(holders) })
                            : null);
                        break;
                    }
                    case 'role.created':
                        add('add', this.t('review.role_created', { role }));
                        break;
                    case 'role.deleted':
                        add('remove', this.t('review.role_deleted', { role }), change.members.length
                            ? this.t('review.lose_role', { people: this.names(change.members.map((member) => member.name)) })
                            : null);
                        break;
                    case 'role.renamed':
                        add('change', this.t('review.role_renamed', { from: change.from, to: change.to }), this.t('review.rename_warning'));
                        break;
                    case 'role.details':
                        add('change', this.t('review.role_details', { role }));
                        break;
                    case 'role.appearance':
                        add('change', this.t('review.role_appearance', { role }));
                        break;
                    case 'role.permissions':
                        if (change.added.length) {
                            add('add', this.t('review.role_gets', { role, list: this.permissionLabels(change.added) }));
                        }

                        if (change.removed.length) {
                            add('remove', this.t('review.role_loses', { role, list: this.permissionLabels(change.removed) }));
                        }
                        break;
                    case 'person.roles':
                        if (change.added.length) {
                            add('add', this.t('review.person_gets', { person, list: this.names(change.added.map((item) => item?.label ?? '')) }));
                        }

                        if (change.removed.length) {
                            add('remove', this.t('review.person_loses', { person, list: this.names(change.removed.map((item) => item?.label ?? '')) }));
                        }
                        break;
                    case 'person.permissions':
                        if (change.added.length) {
                            add('add', this.t('review.person_granted', { person, list: this.permissionLabels(change.added) }));
                        }

                        if (change.removed.length) {
                            add('remove', this.t('review.person_revoked', { person, list: this.permissionLabels(change.removed) }));
                        }
                        break;
                }
            });

            return items;
        },

        /** Sensitive permissions the changes give to roles or people. */
        get sensitiveGiven() {
            const names = new Set();

            const sensitive = (name) => Boolean(this.findPermission(name)?.sensitive);

            for (const change of this.changes) {
                if ((change.type === 'role.permissions' || change.type === 'person.permissions') && change.added) {
                    change.added.filter(sensitive).forEach((name) => names.add(name));
                }

                if (change.type === 'person.roles' && change.added.length) {
                    const before = this.findPerson(change.person.id, this.base);
                    const held = new Set(before ? [
                        ...(before.permissions ?? []),
                        ...this.base.roles.filter((role) => before.roles.some((id) => sameId(id, role.id))).flatMap((role) => role.permissions),
                    ] : []);

                    change.added
                        .flatMap((role) => role?.permissions ?? [])
                        .filter((name) => sensitive(name) && !held.has(name))
                        .forEach((name) => names.add(name));
                }
            }

            return [...names];
        },

        /**
         * Send the staged changes to the server.
         */
        async apply() {
            if (this.review.applying || !this.changeCount || !this.$wire) {
                return;
            }

            const selectedKey = this.selectedRole?.key ?? null;
            const selectedPermission = this.selectedPermission?.name ?? null;
            this.review = { applying: true, errors: [], stale: null };

            let result;

            try {
                result = await this.$wire.apply(buildChangeSet(this.base, this.draft));
            } catch {
                result = { ok: false, errors: [this.t('review.failed')] };
            }

            this.review.applying = false;

            if (result?.ok) {
                if (result.redirect) {
                    return;
                }

                const created = result.created ?? {};

                if (result.findings) {
                    this.config = { ...this.config, findings: result.findings };
                }

                this.load(result.snapshot ?? this.draft);

                if (selectedKey && created[selectedKey] !== undefined) {
                    this.selected = created[selectedKey];
                }

                if (selectedPermission !== null) {
                    this.selectedPermissionId = this.findPermission(selectedPermission)?.id ?? null;
                }

                this.$refs.reviewDialog?.close();

                return;
            }

            this.review.errors = (result?.errors ?? []).filter(Boolean);

            if (result?.stale && result.snapshot) {
                this.review.stale = result.snapshot;
                this.review.errors = [];
            }
        },

        /** Keep the staged changes, on top of what someone else saved. */
        restage() {
            const fresh = this.review.stale;

            if (!fresh) {
                return;
            }

            const draft = rebase(this.base, this.draft, fresh);

            this.base = clone({ ...EMPTY_SNAPSHOT, ...fresh });
            this.draft = draft;
            this.history = [];
            this.coalescing = null;
            this.review = { applying: false, errors: [], stale: null };
            this.keepSelection();

            if (!this.changeCount) {
                this.$refs.reviewDialog?.close();
            }
        },

        /** Drop the staged changes and show what is saved now. */
        reloadFresh() {
            const fresh = this.review.stale;

            if (fresh) {
                this.load(fresh);
            }

            this.review = { applying: false, errors: [], stale: null };
            this.$refs.reviewDialog?.close();
        },

        /* Messages */

        /**
         * Show a toast; the server sends these as "access-center-notify".
         *
         * @param {{type?: string, message?: string}} detail
         */
        notify(detail) {
            const message = String(detail?.message ?? '');

            if (!message) {
                return;
            }

            const id = this.nextToast++;
            const type = ['success', 'error', 'warning', 'info'].includes(detail?.type) ? detail.type : 'info';

            this.toasts.push({ id, type, message });
            globalThis.setTimeout?.(() => this.dismiss(id), TOAST_TIME);
        },

        dismiss(id) {
            this.toasts = this.toasts.filter((toast) => toast.id !== id);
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
