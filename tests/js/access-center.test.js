import { test } from 'node:test';
import assert from 'node:assert/strict';
import { accessCenter, nextCell, nextTabIndex, register } from '../../resources/js/access-center.js';
import { buildChangeSet } from '../../resources/js/lib/changes.js';

test('arrow keys move to the next and previous tab and wrap around', () => {
    assert.equal(nextTabIndex(0, 3, 'ArrowRight'), 1);
    assert.equal(nextTabIndex(2, 3, 'ArrowRight'), 0);
    assert.equal(nextTabIndex(0, 3, 'ArrowLeft'), 2);
    assert.equal(nextTabIndex(1, 3, 'ArrowLeft'), 0);
});

test('arrow keys follow the screen order on right-to-left pages', () => {
    assert.equal(nextTabIndex(0, 3, 'ArrowLeft', true), 1);
    assert.equal(nextTabIndex(0, 3, 'ArrowRight', true), 2);
});

test('Home and End jump to the first and last tab', () => {
    assert.equal(nextTabIndex(1, 3, 'Home'), 0);
    assert.equal(nextTabIndex(1, 3, 'End'), 2);
});

test('other keys and empty tab lists do nothing', () => {
    assert.equal(nextTabIndex(0, 3, 'Enter'), null);
    assert.equal(nextTabIndex(0, 3, 'ArrowDown'), null);
    assert.equal(nextTabIndex(0, 0, 'ArrowRight'), null);
});

test('registers the accessCenter component with Alpine', () => {
    const registered = {};

    register({ data: (name, callback) => { registered[name] = callback; } });

    assert.equal(registered.accessCenter, accessCenter);
    assert.equal(typeof accessCenter().onTabKey, 'function');
});

test('the tab handler focuses and activates the next tab', () => {
    const calls = [];
    const tabs = [0, 1, 2].map((index) => ({
        focus: () => calls.push(`focus ${index}`),
        click: () => calls.push(`click ${index}`),
    }));
    const list = { querySelectorAll: () => tabs };
    globalThis.getComputedStyle = () => ({ direction: 'ltr' });

    let prevented = false;
    accessCenter().onTabKey({ currentTarget: list, target: tabs[2], key: 'ArrowRight', preventDefault: () => { prevented = true; } });

    assert.equal(prevented, true);
    assert.deepEqual(calls, ['focus 0', 'click 0']);
});

const snapshot = {
    guard: 'web',
    fingerprint: 'abc',
    sessions_supported: true,
    actor: 1,
    roles: [
        { id: 1, name: 'super-admin', label: 'Super admin', kind: 'super', color: '#7c3aed', icon: 'key', permissions: [] },
        { id: 2, name: 'editor', label: 'Editor', kind: 'custom', color: null, icon: null, permissions: ['posts.view', 'posts.publish'] },
        { id: 3, name: 'archived', label: 'Archived', kind: 'custom', color: null, icon: 'missing', permissions: [] },
    ],
    permissions: [
        { id: 1, name: 'posts.view', label: 'See posts', group: 'Posts', requires: [], sensitive: false },
        { id: 2, name: 'posts.update', label: 'Edit posts', group: 'Posts', requires: [['posts.view']], sensitive: false },
        { id: 3, name: 'posts.publish', label: 'Publish posts', group: 'Posts', requires: [['posts.update', 'posts.create']], sensitive: true },
    ],
    people: [
        { id: 1, name: 'Sara', roles: [1], permissions: [] },
        { id: 2, name: 'Reza', roles: [2], permissions: [] },
        { id: 3, name: 'Ali', roles: [2], permissions: [] },
    ],
};

const copy = {
    or: ' or ',
    people: { one: ':count person', other: ':count people' },
    permissions: { one: ':count permission', other: ':count permissions' },
    nobody: 'Nobody yet',
    every_permission: 'Every permission',
    ungrouped: 'Other',
    matrix: { cell: { on: 'has it', off: 'does not have it', add: 'will get it', rem: 'will lose it', auto: 'has every permission' }, needs: 'Also needs :requirement.' },
};

function component() {
    const page = accessCenter();

    page.configure({ snapshot, locale: 'en', copy, colors: ['#123456'], icons: { key: '<svg>key</svg>' }, can: {}, readOnly: false });

    return page;
}

test('reads its settings from the JSON script in the page', () => {
    const page = accessCenter();
    page.$root = { querySelector: (selector) => (selector === 'script[data-ac-config]' ? { textContent: JSON.stringify({ snapshot, copy, locale: 'en' }) } : null) };

    page.init();

    assert.equal(page.draft.roles.length, 3);
    assert.equal(page.t('nobody'), 'Nobody yet');
});

test('starts with a draft that is a copy of what is saved', () => {
    const page = component();

    page.draft.roles[1].permissions.push('posts.update');

    assert.deepEqual(page.base.roles[1].permissions, ['posts.view', 'posts.publish']);
    assert.deepEqual(snapshot.roles[1].permissions, ['posts.view', 'posts.publish']);
    assert.deepEqual(page.stats, { roles: 3, permissions: 3, people: 3 });
});

test('describes roles by their people and permissions', () => {
    const page = component();
    const [superAdmin, editor, archived] = page.draft.roles;

    assert.equal(page.rolePeople(superAdmin), '1 person');
    assert.equal(page.rolePeople(editor), '2 people');
    assert.equal(page.rolePeople(archived), 'Nobody yet');
    assert.equal(page.rolePermissions(superAdmin), 'Every permission');
    assert.equal(page.rolePermissions(editor), '2 permissions');
});

test('gives roles their colour and icon, or steady fallbacks', () => {
    const page = component();
    const [superAdmin, editor, archived] = page.draft.roles;

    assert.deepEqual(page.roleStyle(superAdmin), { '--ac-role': '#7c3aed' });
    assert.deepEqual(page.roleStyle(editor), { '--ac-role': '#123456' });
    assert.equal(page.roleIcon(superAdmin), '<svg>key</svg>');
    assert.equal(page.roleIcon(editor), null);
    assert.equal(page.roleIcon(archived), null, 'an icon the server did not send');
    assert.equal(page.initial(archived.label), 'A');
});

test('says what each cell means, with requirements that are not met', () => {
    const page = component();
    const [superAdmin, editor] = page.draft.roles;
    const [view, update, publish] = page.draft.permissions;

    assert.equal(page.cellText(editor, view), 'has it');
    assert.equal(page.cellText(editor, update), 'does not have it');
    assert.equal(page.cellText(editor, publish), 'has it. Also needs Edit posts or posts.create.');
    assert.equal(page.cellText(superAdmin, publish), 'has every permission');

    editor.permissions = ['posts.view', 'posts.update'];

    assert.equal(page.cellText(editor, update), 'will get it');
    assert.equal(page.cellText(editor, publish), 'will lose it');
});

test('groups the permissions of the draft', () => {
    assert.deepEqual(component().groups.map((group) => [group.label, group.permissions.length]), [['Posts', 3]]);
});

test('arrow keys move between matrix cells, following the screen on right-to-left pages', () => {
    assert.deepEqual(nextCell(2, 3, 'ArrowUp'), [1, 3]);
    assert.deepEqual(nextCell(2, 3, 'ArrowDown'), [3, 3]);
    assert.deepEqual(nextCell(2, 3, 'ArrowLeft'), [2, 2]);
    assert.deepEqual(nextCell(2, 3, 'ArrowRight'), [2, 4]);
    assert.deepEqual(nextCell(2, 3, 'ArrowLeft', true), [2, 4]);
    assert.equal(nextCell(2, 3, 'Enter'), null);
});

test('the matrix key handler focuses the next cell', () => {
    const page = component();
    const focused = [];
    const cell = { dataset: { row: '1', column: '1' } };
    cell.closest = () => cell;
    page.$root = { querySelector: (selector) => ({ focus: () => focused.push(selector) }) };
    globalThis.getComputedStyle = () => ({ direction: 'ltr' });

    let prevented = false;
    page.onMatrixKey({ target: cell, key: 'ArrowDown', preventDefault: () => { prevented = true; } });
    page.onMatrixKey({ target: cell, key: 'a', preventDefault: () => { throw new Error('not for other keys'); } });

    assert.equal(prevented, true);
    assert.deepEqual(focused, ['[data-ac-cell][data-row="2"][data-column="1"]']);
});

function editor(overrides = {}) {
    const page = accessCenter();
    const features = Object.fromEntries(['roles.create', 'roles.update', 'roles.delete', 'roles.permissions', 'roles.appearance'].map((key) => [key, true]));

    page.configure({
        snapshot,
        locale: 'en',
        copy: {
            ...copy,
            errors: { name_required: 'required', name_long: 'long :max', name_reserved: 'reserved', name_taken: 'taken' },
            changes: { count: { one: ':count change', other: ':count changes' } },
        },
        colors: ['#123456'],
        icons: { key: '<svg>key</svg>', star: '<svg>star</svg>' },
        features,
        can: { ...features },
        readOnly: false,
        reserved: ['super-admin'],
        ...overrides,
    });
    page.$nextTick = (callback) => callback();
    page.$refs = {};

    return page;
}

test('toggles permissions of roles, never of super roles', () => {
    const page = editor();

    page.toggle(2, 'posts.update');
    page.toggle(2, 'posts.view');
    page.toggle(1, 'posts.view');
    page.toggle(2, 'not.a.permission');

    assert.deepEqual(page.findRole(2).permissions, ['posts.publish', 'posts.update']);
    assert.deepEqual(page.findRole(1).permissions, []);
    assert.equal(page.changeCount, 2);
});

test('only offers what the features and abilities allow', () => {
    const readOnly = editor({ readOnly: true });
    const noPermissions = editor({ can: { 'roles.permissions': false, 'roles.create': true } });
    const featureOff = editor({ features: { 'roles.create': false }, can: { 'roles.create': true } });

    readOnly.toggle(2, 'posts.update');
    noPermissions.toggle(2, 'posts.update');

    assert.deepEqual(readOnly.findRole(2).permissions, ['posts.view', 'posts.publish']);
    assert.deepEqual(noPermissions.findRole(2).permissions, ['posts.view', 'posts.publish']);
    assert.equal(featureOff.canCreateRole, false);
    assert.equal(readOnly.canDelete(readOnly.findRole(2)), false);
    assert.equal(editor().canRename(editor().findRole(1)), false, 'super roles keep their name');
});

test('undo steps back one change at a time, and discard can be undone', () => {
    const page = editor();

    page.toggle(2, 'posts.update');
    page.setColor(2, '#abcdef');
    page.undo();

    assert.equal(page.findRole(2).color, null);
    assert.ok(page.findRole(2).permissions.includes('posts.update'));

    page.discard();
    assert.equal(page.changeCount, 0);

    page.undo();
    assert.equal(page.changeCount, 1);
});

test('dragging the colour picker is one undo step', () => {
    const page = editor();

    page.setColor(2, '#111111');
    page.setColor(2, '#222222');
    page.setColor(2, '#333333');
    page.setColor(2, 'red');

    assert.equal(page.findRole(2).color, '#333333');
    assert.equal(page.history.length, 1);

    page.undo();
    assert.equal(page.findRole(2).color, null);
});

test('fixes unmet requirements with the first choice', () => {
    const page = editor();

    page.fixUnmet(2, 'posts.publish');

    assert.deepEqual(page.findRole(2).permissions, ['posts.view', 'posts.publish', 'posts.update']);
    assert.deepEqual(page.unmet(page.findRole(2), page.findPermission('posts.publish')), []);
});

test('checks role names', () => {
    const page = editor();

    assert.equal(page.nameError('  '), 'required');
    assert.equal(page.nameError('x'.repeat(256)), 'long 255');
    assert.equal(page.nameError('Super-Admin'), 'reserved');
    assert.equal(page.nameError('EDITOR'), 'taken');
    assert.equal(page.nameError('editor', 2), null, 'a role keeps its own name');
    assert.equal(page.nameError('author'), null);
});

test('renames a role, and a label that repeated the name follows it', () => {
    const page = editor();
    const archived = page.findRole(3);
    archived.label = 'archived';
    archived.name = 'archived';

    assert.equal(page.rename(3, ' old-posts '), true);
    assert.equal(archived.name, 'old-posts');
    assert.equal(archived.label, 'old-posts');
    assert.equal(page.rename(2, 'old-posts'), false);
    assert.equal(page.rename(1, 'boss'), false);
});

test('sets labels, descriptions and icons', () => {
    const page = editor();

    page.setLabel(2, '  Chief editor ');
    page.setDescription(2, ' Leads the team ');
    page.setIcon(2, 'star');
    page.setIcon(2, 'unknown');

    assert.equal(page.findRole(2).label, 'Chief editor');
    assert.equal(page.findRole(2).description, 'Leads the team');
    assert.equal(page.findRole(2).icon, 'star');

    page.setLabel(2, '');
    page.setIcon(2, null);
    assert.equal(page.findRole(2).label, 'editor');
    assert.equal(page.findRole(2).icon, null);
});

test('creates a role from the dialog, starting from another role', () => {
    const page = editor();
    const dialog = { closed: false, close() { this.closed = true; }, showModal() {} };
    page.$refs = { newRoleDialog: dialog };

    page.openNewRole();
    page.newRole.name = 'editor';
    assert.equal(page.createRole(), false);
    assert.equal(page.newRole.errors.name, 'taken');

    page.newRole = { name: 'moderator', label: '', from: '2', errors: {} };
    assert.equal(page.createRole(), true);

    const created = page.findRole('new-1');
    assert.equal(dialog.closed, true);
    assert.equal(created.label, 'moderator');
    assert.deepEqual(created.permissions, ['posts.view', 'posts.publish']);
    assert.equal(page.selected, 'new-1');
    assert.equal(page.changes[0].type, 'role.created');
});

test('deletes custom roles and takes them from their people', () => {
    const page = editor();

    page.select(2);
    page.deleteRole(2);
    page.deleteRole(1);

    assert.equal(page.findRole(2), null);
    assert.ok(page.findRole(1));
    assert.deepEqual(page.draft.people.map((person) => person.roles), [[1], [], []]);
    assert.equal(page.selected, null);
    assert.deepEqual(page.changes.map((change) => change.type), ['role.deleted']);
});

test('opening the open role closes it; undo closes a role that no longer exists', () => {
    const page = editor();

    page.select(2);
    assert.equal(page.selectedRole.name, 'editor');
    page.select('2');
    assert.equal(page.selectedRole, null);

    page.newRole = { name: 'temp', label: '', from: '', errors: {} };
    page.createRole();
    assert.equal(page.selected, 'new-1');
    page.undo();
    assert.equal(page.selected, null);
});

test('Ctrl Z undoes unless typing; Escape closes the panel', () => {
    const page = editor();
    const key = (key, extra = {}) => ({ key, ctrlKey: false, metaKey: false, shiftKey: false, defaultPrevented: false, target: { tagName: 'DIV', closest: () => null }, preventDefault() {}, ...extra });

    page.toggle(2, 'posts.update');
    page.onKeydown(key('z', { ctrlKey: true, target: { tagName: 'INPUT', closest: () => null } }));
    assert.equal(page.changeCount, 1);
    page.onKeydown(key('z', { metaKey: true }));
    assert.equal(page.changeCount, 0);

    page.select(2);
    page.onKeydown(key('Escape'));
    assert.equal(page.selected, null);
});

function dialog() {
    return { open: false, showModal() { this.open = true; }, close() { this.open = false; } };
}

test('applies the change set and starts again from the new snapshot', async () => {
    const page = editor();
    const sent = [];
    page.$refs = { reviewDialog: dialog(), newRoleDialog: dialog() };
    page.newRole = { name: 'moderator', label: '', from: '', errors: {} };
    page.createRole();
    page.toggle(2, 'posts.update');

    const fresh = { ...JSON.parse(JSON.stringify(snapshot)), fingerprint: 'f2' };
    fresh.roles.push({ id: 9, name: 'moderator', label: 'moderator', kind: 'custom', permissions: [] });
    page.$wire = { apply: async (set) => { sent.push(set); return { ok: true, errors: [], stale: false, snapshot: fresh, created: { 'new-1': 9 }, redirect: null }; } };

    page.openReview();
    assert.equal(page.$refs.reviewDialog.open, true);

    await page.apply();

    assert.equal(sent.length, 1);
    assert.equal(sent[0].fingerprint, 'abc');
    assert.deepEqual(sent[0].roles.create, [{ key: 'new-1', name: 'moderator', permissions: [] }]);
    assert.equal(page.base.fingerprint, 'f2');
    assert.equal(page.changeCount, 0);
    assert.equal(page.history.length, 0);
    assert.equal(page.selected, 9, 'the new role stays open under its real id');
    assert.equal(page.$refs.reviewDialog.open, false);
});

test('keeps the dialog open with the errors when nothing was applied', async () => {
    const page = editor();
    page.$refs = { reviewDialog: dialog() };
    page.toggle(2, 'posts.update');
    page.$wire = { apply: async () => ({ ok: false, errors: ['Nope.', ''], stale: false, snapshot: null }) };

    page.openReview();
    await page.apply();

    assert.deepEqual(page.review.errors, ['Nope.']);
    assert.equal(page.changeCount, 1);
    assert.equal(page.$refs.reviewDialog.open, true);

    page.$wire = { apply: async () => { throw new Error('offline'); } };
    page.copy = undefined;
    await page.apply();
    assert.equal(page.review.errors.length, 1);
    assert.equal(page.review.applying, false);
});

test('offers to keep the changes on top of a newer snapshot, or to drop them', async () => {
    const fresh = { ...JSON.parse(JSON.stringify(snapshot)), fingerprint: 'f2' };
    fresh.roles[1].permissions = ['posts.view', 'posts.publish', 'posts.delete'];
    fresh.permissions.push({ id: 4, name: 'posts.delete', label: 'Delete posts', group: 'Posts', requires: [], sensitive: true });

    const page = editor();
    page.$refs = { reviewDialog: dialog() };
    page.toggle(2, 'posts.update');
    page.$wire = { apply: async () => ({ ok: false, errors: ['stale'], stale: true, snapshot: fresh }) };
    page.openReview();
    await page.apply();

    assert.equal(page.review.stale, fresh);
    page.restage();

    assert.equal(page.base.fingerprint, 'f2');
    assert.deepEqual(page.findRole(2).permissions.sort(), ['posts.delete', 'posts.publish', 'posts.update', 'posts.view']);
    assert.equal(page.changeCount, 1);
    assert.equal(page.review.stale, null);

    page.review.stale = { ...fresh, fingerprint: 'f3' };
    page.reloadFresh();
    assert.equal(page.base.fingerprint, 'f3');
    assert.equal(page.changeCount, 0);
    assert.equal(page.$refs.reviewDialog.open, false);
});

test('describes the staged changes for review', () => {
    const page = editor({
        copy: {
            ...copy,
            list_separator: ', ',
            review: { role_gets: ':role gets :list', role_loses: ':role loses :list', role_deleted: 'Delete :role', lose_role: ':people lose it', and_more: ':list and :count more' },
        },
    });

    page.toggle(2, 'posts.update');
    page.toggle(2, 'posts.view');
    page.deleteRole(3);

    assert.deepEqual(page.reviewItems.map((item) => [item.kind, item.text, item.detail]), [
        ['remove', 'Delete Archived', null],
        ['add', 'Editor gets Edit posts', null],
        ['remove', 'Editor loses See posts', null],
    ]);
    assert.equal(page.names(['a', 'b', 'c', 'd', 'e', 'f']), 'a, b, c, d and 2 more');
    assert.deepEqual(page.sensitiveGiven, []);

    const other = editor();
    other.toggle(3, 'posts.publish');
    other.toggle(3, 'posts.view');
    assert.deepEqual(other.sensitiveGiven, ['posts.publish']);
});

test('shows toasts and lets them go', () => {
    const page = editor();
    const timers = [];
    globalThis.setTimeout = (callback, time) => timers.push([callback, time]);

    page.notify({ type: 'success', message: 'Changes applied.' });
    page.notify({ type: 'weird', message: 'Hello' });
    page.notify({ message: '' });

    assert.deepEqual(page.toasts.map((toast) => [toast.type, toast.message]), [['success', 'Changes applied.'], ['info', 'Hello']]);

    timers[0][0]();
    assert.deepEqual(page.toasts.map((toast) => toast.message), ['Hello']);
});

test('warns before leaving with changes that are not applied', () => {
    const listeners = {};
    const target = (name) => ({ addEventListener: (event, callback) => { listeners[`${name}:${event}`] = callback; }, removeEventListener: (event) => { delete listeners[`${name}:${event}`]; } });
    let answer = false;
    globalThis.window = { ...target('window'), confirm: () => answer };
    globalThis.document = target('document');

    const page = editor();
    page.guardLeaving();

    const event = () => ({ prevented: false, preventDefault() { this.prevented = true; } });
    const clean = event();
    listeners['window:beforeunload'](clean);
    assert.equal(clean.prevented, false);

    page.toggle(2, 'posts.update');
    const unload = event();
    listeners['window:beforeunload'](unload);
    assert.equal(unload.prevented, true);

    const stay = event();
    listeners['document:livewire:navigate'](stay);
    assert.equal(stay.prevented, true);

    answer = true;
    const leave = event();
    listeners['document:livewire:navigate'](leave);
    assert.equal(leave.prevented, false);

    page.destroy();
    assert.deepEqual(Object.keys(listeners), []);

    delete globalThis.window;
    delete globalThis.document;
});

function permissionEditor() {
    const keys = ['roles.permissions', 'permissions.create', 'permissions.update', 'permissions.delete'];
    const features = Object.fromEntries(keys.map((key) => [key, true]));
    const page = editor({
        features,
        can: { ...features },
        copy: { ...copy, errors: { name_required: 'required', name_long: 'long', permission_taken: 'taken' } },
    });
    page.$refs = { newPermissionDialog: dialog() };

    return page;
}

test('renames a permission everywhere it is held', () => {
    const page = permissionEditor();

    assert.equal(page.permissionNameError('POSTS.VIEW'), 'taken');
    assert.equal(page.permissionNameError('posts.view', 1), null);
    assert.equal(page.renamePermission(3, 'posts.release'), true);

    assert.equal(page.findPermission('posts.release').label, 'Publish posts', 'a label of its own stays');
    assert.deepEqual(page.findRole(2).permissions, ['posts.view', 'posts.release']);
    assert.deepEqual(page.changes.map((change) => change.type), ['permission.renamed']);
});

test('creates a permission, ready to give to roles', () => {
    const page = permissionEditor();

    page.openNewPermission();
    page.newPermission.name = 'posts.view';
    assert.equal(page.createPermission(), false);
    assert.equal(page.newPermission.errors.name, 'taken');

    page.newPermission.name = 'comments.pin';
    assert.equal(page.createPermission(), true);

    const created = page.findPermission('comments.pin');
    assert.equal(created.group, 'comments');
    assert.equal(page.selectedPermission, created);
    assert.equal(page.$refs.newPermissionDialog.open, false);

    page.toggle(2, 'comments.pin');
    assert.deepEqual(page.rolesWith(created).map((role) => role.id), [1, 2]);
    assert.deepEqual(page.changes.map((change) => change.type), ['permission.created', 'role.permissions']);
});

test('deletes a permission from every role and person', () => {
    const page = permissionEditor();
    page.draft.people[1].permissions = ['posts.view'];
    page.base.people[1].permissions = ['posts.view'];

    assert.deepEqual(page.peopleWith(page.findPermission('posts.view')).map((person) => person.id), [2]);

    page.selectPermission(1);
    page.deletePermission(1);

    assert.equal(page.findPermission('posts.view'), null);
    assert.deepEqual(page.findRole(2).permissions, ['posts.publish']);
    assert.deepEqual(page.draft.people[1].permissions, []);
    assert.equal(page.selectedPermission, null);
    assert.deepEqual(page.changes.map((change) => change.type), ['permission.deleted']);
});

test('permission editing follows its features', () => {
    const page = editor();

    assert.equal(page.canCreatePermission, false);
    assert.equal(page.renamePermission(1, 'posts.read'), false);
    page.deletePermission(1);
    assert.ok(page.findPermission('posts.view'));
});

test('a role and a permission are never open at the same time', () => {
    const page = permissionEditor();

    page.select(2);
    page.selectPermission(1);
    assert.equal(page.selected, null);
    assert.equal(page.selectedPermission.name, 'posts.view');

    page.select(2);
    assert.equal(page.selectedPermission, null);
    assert.equal(page.selectedRole.name, 'editor');
});

function peopleEditor(overrides = {}) {
    const keys = ['roles.permissions', 'people.assign', 'people.add', 'people.direct_permissions'];
    const features = Object.fromEntries(keys.map((key) => [key, true]));

    return editor({
        features,
        can: { ...features },
        copy: { ...copy, person_sheet: { direct_source: 'directly', no_access: 'No access' } },
        ...overrides,
    });
}

test('finds people by name, contact and role', () => {
    const page = peopleEditor();
    page.draft.people[1].contact = 'reza@example.com';

    assert.deepEqual(page.visiblePeople.map((person) => person.id), [1, 2, 3]);

    page.peopleQuery = '  EXAMPLE ';
    assert.deepEqual(page.visiblePeople.map((person) => person.id), [2]);

    page.peopleQuery = '';
    page.peopleRole = '2';
    assert.deepEqual(page.visiblePeople.map((person) => person.id), [2, 3]);
});

test('gives and takes roles, and only a super holder touches super roles', () => {
    const page = peopleEditor();

    page.toggleRole(3, 3);
    page.toggleRole(3, 2);
    assert.deepEqual(page.findPerson(3).roles, [3]);
    assert.equal(page.membershipState(page.findPerson(3), page.findRole(3)), 'add');
    assert.equal(page.membershipState(page.findPerson(3), page.findRole(2)), 'rem');

    page.toggleRole(2, 1);
    assert.deepEqual(page.findPerson(2).roles, [2, 1], 'the viewer holds the super role');

    const outsider = peopleEditor({ snapshot: { ...snapshot, actor: 2 } });
    outsider.toggleRole(3, 1);
    assert.equal(outsider.assignBlock(outsider.findPerson(3), outsider.findRole(1)), 'super_only');
    assert.deepEqual(outsider.findPerson(3).roles, [2]);
});

test('someone must keep a super role', () => {
    const page = peopleEditor();
    const sara = page.findPerson(1);

    assert.equal(page.assignBlock(sara, page.findRole(1)), 'last_super');
    page.toggleRole(1, 1);
    assert.deepEqual(sara.roles, [1]);

    page.toggleRole(2, 1);
    assert.equal(page.assignBlock(sara, page.findRole(1)), null, 'another person holds it now');
    page.toggleRole(1, 1);
    assert.deepEqual(sara.roles, []);
    assert.equal(page.assignBlock(page.findPerson(2), page.findRole(1)), 'last_super');
});

test('people need their own abilities to change', () => {
    const noAssign = peopleEditor({ can: { 'people.assign': false, 'people.add': true } });
    const readOnly = peopleEditor({ readOnly: true });

    noAssign.toggleRole(3, 3);
    readOnly.toggleRole(3, 3);

    assert.equal(noAssign.assignBlock(noAssign.findPerson(3), noAssign.findRole(3)), 'not_allowed');
    assert.deepEqual(noAssign.findPerson(3).roles, [2]);
    assert.deepEqual(readOnly.findPerson(3).roles, [2]);
    assert.equal(readOnly.canGrant(readOnly.findPerson(3)), false);
    assert.equal(readOnly.canRemoveAll(readOnly.findPerson(3)), false);
});

test('grants and revokes direct permissions when the feature is on', () => {
    const page = peopleEditor();
    const off = peopleEditor({ features: { 'people.assign': true } });

    page.toggleDirect(3, 'posts.update');
    page.toggleDirect(3, 'not.a.permission');
    off.toggleDirect(3, 'posts.update');

    assert.deepEqual(page.findPerson(3).permissions, ['posts.update']);
    assert.equal(page.directState(page.findPerson(3), 'posts.update'), 'add');
    assert.deepEqual(off.findPerson(3).permissions, []);
    assert.deepEqual(page.changes.map((change) => change.type), ['person.permissions']);

    page.toggleDirect(3, 'posts.update');
    assert.equal(page.changeCount, 0);
});

test('shows what a person can do and where it comes from', () => {
    const page = peopleEditor();
    const ali = page.findPerson(3);

    page.toggleDirect(3, 'posts.view');

    assert.deepEqual(page.effective(ali).permissions.map((item) => [item.permission.name, item.sources]), [
        ['posts.view', ['Editor', 'directly']],
        ['posts.publish', ['Editor']],
    ]);
    assert.deepEqual(page.effective(page.findPerson(1)), { all: true, permissions: [] });
    assert.equal(page.personSummary(ali), '2 permissions');
    assert.equal(page.personSummary(page.findPerson(1)), 'Every permission');

    page.removeAllAccess(3);
    assert.equal(page.personSummary(ali), 'No access');
});

test('removes all access a person may lose, and nothing else', () => {
    const page = peopleEditor();
    page.toggleRole(2, 1);
    page.toggleDirect(2, 'posts.view');

    page.removeAllAccess(1);
    assert.deepEqual(page.findPerson(1).roles, []);

    page.removeAllAccess(2);
    assert.deepEqual(page.findPerson(2).roles, [1], 'the last super role stays');
    assert.deepEqual(page.findPerson(2).permissions, []);

    assert.deepEqual(buildChangeSet(page.base, page.draft).people, [
        { id: 1, remove: [1] },
        { id: 2, add: [1], remove: [2] },
    ]);
});

test('warns about sensitive permissions that come with a new role', () => {
    const page = peopleEditor();

    page.toggleRole(3, 3);
    assert.deepEqual(page.sensitiveGiven, []);

    page.toggle(3, 'posts.publish');
    assert.deepEqual(page.sensitiveGiven, ['posts.publish'], 'the role itself gets it');

    const fresh = peopleEditor();
    fresh.draft.people.push({ id: 4, name: 'Mina', roles: [], permissions: [] });
    fresh.base.people.push({ id: 4, name: 'Mina', roles: [], permissions: [] });
    fresh.toggleRole(4, 2);
    assert.deepEqual(fresh.sensitiveGiven, ['posts.publish']);

    fresh.toggleRole(3, 2);
    assert.deepEqual(fresh.findPerson(3).roles, []);
    assert.deepEqual(fresh.sensitiveGiven, ['posts.publish'], 'Ali lost it; nobody new gets it twice');
});

test('opens the person or role named in the address', () => {
    const page = peopleEditor();

    page.openFromAddress('?view=people&person=3&role=2');
    assert.equal(page.selectedPerson.name, 'Ali', 'a person wins over a role');

    const other = peopleEditor();
    other.openFromAddress('?role=2');
    assert.equal(other.selectedRole.id, 2);

    const unknown = peopleEditor();
    unknown.openFromAddress('?person=99');
    assert.equal(unknown.selectedPerson, null);
});

test('only one panel is open at a time', () => {
    const page = peopleEditor();

    page.select(2);
    page.selectPerson(3);
    assert.equal(page.selected, null);
    assert.equal(page.selectedPerson.id, 3);

    page.selectPermission(1);
    assert.equal(page.selectedPersonId, null);

    page.selectPerson(3);
    page.selectPerson(3);
    assert.equal(page.selectedPersonId, null, 'opening the open person closes it');
});

function finderPage(overrides = {}, server = []) {
    const page = peopleEditor(overrides);
    page.$refs = { finderDialog: dialog(), finderInput: { focus() {} } };
    page.calls = [];
    page.$wire = { searchPeople: async (term) => {
        page.calls.push(term);
        const people = typeof server === 'function' ? await server(term) : server;

        return Array.isArray(people) ? { people, limited: false } : people;
    } };

    return page;
}

test('finds people who have access here and others on the server', async () => {
    const page = finderPage({}, [
        { id: 3, name: 'Ali', contact: null, avatar: null, url: null },
        { id: 9, name: 'Nora', contact: 'n***@example.com', avatar: null, url: null },
    ]);

    page.openFinder();
    assert.equal(page.$refs.finderDialog.open, true);

    page.finder.term = ' a ';
    await page.searchFinder();
    assert.deepEqual(page.calls, [], 'one letter is not searched');
    assert.deepEqual(page.finder.results, []);

    page.finder.term = 'al';
    await page.searchFinder();
    assert.deepEqual(page.calls, ['al']);
    assert.deepEqual(page.finder.results.map((person) => person.name), ['Ali', 'Nora'], 'people here first, each once');
    assert.deepEqual(page.finderState(page.finder.results[1]), { known: false, member: false, block: null });
});

test('searches only the page when the viewer may not add someone new', async () => {
    const page = finderPage({ can: { 'people.assign': true, 'people.add': false } }, [{ id: 9, name: 'Ali Other' }]);

    page.openFinder(2);
    page.finder.term = 'ali';
    await page.searchFinder();

    assert.deepEqual(page.calls, []);
    assert.deepEqual(page.finder.results.map((person) => person.id), [3]);
});

test('ignores search answers that arrive after a newer search', async () => {
    let release;
    const page = finderPage({}, (term) => (term === 'slow' ? new Promise((resolve) => { release = () => resolve([{ id: 8, name: 'Slow' }]); }) : [{ id: 9, name: 'Fast' }]));

    page.openFinder();
    page.finder.term = 'slow';
    const slow = page.searchFinder();
    page.finder.term = 'fast';
    await page.searchFinder();
    release();
    await slow;

    assert.deepEqual(page.finder.results.map((person) => person.name), ['Fast']);
});

test('says so when the search fails', async () => {
    const page = finderPage({}, () => { throw new Error('offline'); });

    page.openFinder();
    page.finder.term = 'reza';
    await page.searchFinder();

    assert.equal(page.finder.failed, true);
    assert.deepEqual(page.finder.results.map((person) => person.name), ['Reza']);
});

test('adds someone new to the page and opens their panel; undo takes them out', () => {
    const page = finderPage();

    page.openFinder();
    page.pickPerson({ id: 9, name: 'Nora', contact: 'n***@example.com', extra: 'ignored' });

    assert.equal(page.$refs.finderDialog.open, false);
    assert.deepEqual(page.findPerson(9), { id: 9, name: 'Nora', contact: 'n***@example.com', avatar: null, url: null, online: false, roles: [], permissions: [] });
    assert.equal(page.selectedPerson.id, 9);
    assert.equal(page.changeCount, 0, 'nothing changes until they get something');

    page.toggleRole(9, 3);
    assert.deepEqual(buildChangeSet(page.base, page.draft).people, [{ id: 9, add: [3] }]);

    page.undo();
    page.undo();
    assert.equal(page.findPerson(9), null);
    assert.equal(page.selectedPerson, null);
});

test('picking someone who has access opens their panel', () => {
    const page = finderPage();

    page.openFinder();
    page.pickPerson({ id: 3, name: 'Ali' });

    assert.equal(page.selectedPerson.id, 3);
    assert.equal(page.history.length, 0);
});

test('adds people to a role from its panel in one step each', () => {
    const page = finderPage();

    page.select(3);
    page.openFinder(3);
    page.pickPerson({ id: 9, name: 'Nora' });
    page.openFinder(3);
    page.pickPerson({ id: 3, name: 'Ali' });

    assert.equal(page.selectedRole.id, 3, 'the role stays open');
    assert.deepEqual(page.members(page.findRole(3)).map((person) => person.id), [3, 9]);
    assert.equal(page.history.length, 2);
    assert.deepEqual(page.finderState({ id: 3 }), { known: true, member: true, block: null });

    page.pickPerson({ id: 3, name: 'Ali' });
    assert.equal(page.history.length, 2, 'a member is not added twice');

    page.removeMember(3, 9);
    assert.deepEqual(page.findPerson(9).roles, []);
});

test('the finder follows the role rules', () => {
    const outsider = finderPage({ snapshot: { ...snapshot, actor: 2 } });
    outsider.openFinder(1);
    assert.equal(outsider.finderState({ id: 3, name: 'Ali' }).block, 'super_only');
    outsider.pickPerson({ id: 3, name: 'Ali' });
    assert.deepEqual(outsider.findPerson(3).roles, [2]);

    const noAdd = finderPage({ can: { 'people.assign': true, 'people.add': false } });
    noAdd.openFinder(3);
    assert.equal(noAdd.finderState({ id: 9, name: 'Nora' }).block, 'not_allowed');
    noAdd.openFinder();
    assert.equal(noAdd.finderState({ id: 9, name: 'Nora' }).block, 'not_allowed');
    noAdd.pickPerson({ id: 9, name: 'Nora' });
    assert.equal(noAdd.findPerson(9), null);

    const readOnly = finderPage({ readOnly: true });
    readOnly.openFinder();
    assert.equal(readOnly.$refs.finderDialog.open, false);
});

function signOutPage(answer, overrides = {}) {
    const features = { 'people.assign': true, 'sessions.sign_out': true };
    const page = editor({ features, can: { ...features }, copy: { ...copy, sign_out: { failed: 'offline' } }, ...overrides });
    page.calls = [];
    page.$wire = { signOutEverywhere: async (id) => { page.calls.push(id); return typeof answer === 'function' ? answer(id) : answer; } };

    return page;
}

test('signs a person out everywhere after a confirm, and shows them offline', async () => {
    const page = signOutPage({ ok: true, error: null });
    page.draft.people[2].online = true;
    page.base.people[2].online = true;

    page.selectPerson(3);
    page.confirmSignOut(3);
    assert.equal(page.signOutFor(page.findPerson(3)).confirming, true);
    assert.equal(page.signOutFor(page.findPerson(2)).confirming, false, 'only for that person');

    await page.signOutEverywhere(3);

    assert.deepEqual(page.calls, [3]);
    assert.equal(page.findPerson(3).online, false);
    assert.equal(page.findPerson(3, page.base).online, false);
    assert.equal(page.signOut.confirming, false);
    assert.equal(page.changeCount, 0, 'it is not a staged change');
});

test('viewers who sign themselves out stay online here', async () => {
    const page = signOutPage({ ok: true, error: null });
    page.draft.people[0].online = true;

    assert.equal(page.isActor(page.findPerson(1)), true);
    await page.signOutEverywhere(1);

    assert.equal(page.findPerson(1).online, true);
});

test('keeps the confirm open with the reason when signing out fails', async () => {
    const refused = signOutPage({ ok: false, error: 'not allowed' });
    await refused.signOutEverywhere(3);
    assert.deepEqual(refused.signOut, { id: 3, confirming: true, busy: false, error: 'not allowed' });

    const offline = signOutPage(() => { throw new Error('network'); });
    await offline.signOutEverywhere(3);
    assert.equal(offline.signOut.error, 'offline');

    offline.cancelSignOut();
    assert.equal(offline.signOut.confirming, false);
});

test('offers signing out only when the feature and the ability allow it', async () => {
    const off = signOutPage({ ok: true }, { features: { 'sessions.sign_out': false } });
    const readOnly = signOutPage({ ok: true }, { readOnly: true });

    assert.equal(off.canSignOut(off.findPerson(3)), false);
    assert.equal(readOnly.canSignOut(readOnly.findPerson(3)), false);

    await off.signOutEverywhere(3);
    assert.deepEqual(off.calls, []);
});

test('says so when the viewer searched too often', async () => {
    const page = finderPage({}, { people: [], limited: true });

    page.openFinder();
    page.finder.term = 'nora';
    await page.searchFinder();

    assert.equal(page.finder.limited, true);
    assert.deepEqual(page.finder.results, []);
});

test('the map follows the pointer, else the open panel', () => {
    const page = peopleEditor();

    assert.equal(page.mapActive, null);

    page.select(2);
    assert.deepEqual(page.mapActive, { type: 'role', id: 2 });

    page.hoverMap('person', 3);
    page.mapLit = page.mapLinks;
    assert.equal(page.mapState('person', 3), 'current');
    assert.equal(page.mapState('role', 2), 'lit');
    assert.equal(page.mapState('role', 3), null);
    assert.equal(page.mapState('permission', 'posts.publish'), 'lit');

    page.leaveMap();
    page.selectPermission(1);
    assert.deepEqual(page.mapActive, { type: 'permission', id: 'posts.view' });
});

test('draws a line for each link between the items on the page', () => {
    const page = peopleEditor();
    const item = (key, left, top) => ({ dataset: { mapKey: key }, getBoundingClientRect: () => ({ left, right: left + 100, top, bottom: top + 20 }) });
    const box = {
        getBoundingClientRect: () => ({ left: 0, top: 0 }),
        querySelectorAll: () => [item('person:3', 0, 0), item('role:2', 200, 40), item('permission:posts.view', 400, 0)],
    };
    const svg = { parentElement: box, innerHTML: '' };
    page.$refs = { mapLines: svg };

    page.hoverMap('person', 3);
    page.mapLit = page.mapLinks;
    page.drawMap();

    assert.equal((svg.innerHTML.match(/<path /g) ?? []).length, 2, 'items not on the page get no line');
    assert.match(svg.innerHTML, /data-kind="role" d="M100 10 C150 10 150 50 200 50"/);

    page.leaveMap();
    page.mapLit = page.mapLinks;
    page.drawMap();
    assert.equal(svg.innerHTML, '');
});

function findingsPage(overrides = {}) {
    const keys = ['findings', 'roles.permissions', 'people.assign'];
    const features = Object.fromEntries(keys.map((key) => [key, true]));

    return editor({
        features,
        can: { ...features },
        copy: {
            ...copy,
            list_separator: ', ',
            findings: {
                unmet: ':role is missing permissions needed by :list.',
                empty_role: 'Nobody has :role.',
                role_gives_nothing: ':role gives nothing.',
                many_super: { one: ':count super, max :max.', other: ':count supers, max :max.' },
                direct: { one: ':person has :count direct.', other: ':person has :count direct.' },
                unused_permission: 'Nobody gets :permission.',
            },
        },
        ...overrides,
    });
}

test('lists findings in words, with the app\'s own after the built-in ones', () => {
    const page = findingsPage({
        findings: { superPeopleMax: 3, app: [{ key: 'verify', message: 'Ali is not verified.', level: 'warning', role: null, person: 3, permission: null }] },
    });

    assert.deepEqual(page.findings.map((finding) => [finding.level, finding.text]), [
        ['warning', 'Editor is missing permissions needed by Publish posts.'],
        ['warning', 'Ali is not verified.'],
        ['notice', 'Nobody has Archived.'],
        ['notice', 'Nobody gets Edit posts.'],
    ]);
    assert.equal(page.findingsLevel, 'warning');
    assert.deepEqual(page.findings[1].target, { type: 'person', id: 3 });
});

test('findings follow the staged changes and fix missing permissions in one step', () => {
    const page = findingsPage();

    assert.equal(page.findings[0].fix, true);
    page.fixFinding(page.findings[0]);

    assert.deepEqual(page.findRole(2).permissions, ['posts.view', 'posts.publish', 'posts.update']);
    assert.equal(page.history.length, 1);
    assert.equal(page.findings.some((finding) => finding.key === 'unmet:2'), false);

    page.toggleRole(3, 3);
    assert.equal(page.findings.some((finding) => finding.key === 'empty_role:3'), false);
});

test('no findings when the feature is off, and no fix without the ability', () => {
    assert.deepEqual(findingsPage({ features: { findings: false } }).findings, []);
    assert.equal(findingsPage({ readOnly: true }).findings[0].fix, false);
});

test('opens the findings panel and what a finding points at', () => {
    const page = findingsPage();

    page.select(2);
    page.openFindings();
    assert.equal(page.findingsOpen, true);
    assert.equal(page.selected, null);

    page.openFinding(page.findings.find((finding) => finding.key === 'unused:posts.update'));
    assert.equal(page.findingsOpen, false);
    assert.equal(page.selectedPermission.name, 'posts.update');

    page.openFindings();
    page.openFindings();
    assert.equal(page.findingsOpen, false, 'the tile closes an open panel');

    assert.equal(page.canOpenFinding({ target: { type: 'person', id: 99 } }), false);
    assert.equal(page.canOpenFinding({ target: null }), false);
});

test('takes the app findings that come back after applying', async () => {
    const page = findingsPage();
    page.$refs = { reviewDialog: dialog() };
    page.$wire = { apply: async () => ({ ok: true, errors: [], stale: false, snapshot: { ...snapshot, fingerprint: 'new' }, created: {}, redirect: null, findings: { superPeopleMax: 1, app: [] } }) };
    page.toggle(2, 'posts.update');

    await page.apply();

    assert.equal(page.config.findings.superPeopleMax, 1);
});

function palettePage(overrides = {}) {
    const keys = ['command_palette', 'findings', 'roles.create', 'roles.permissions', 'people.add', 'people.assign'];
    const features = Object.fromEntries(keys.map((key) => [key, true]));
    const page = editor({
        features,
        can: { ...features },
        views: [{ key: 'map', label: 'Map' }, { key: 'people', label: 'People' }],
        copy: { ...copy, new_role: 'New role', palette: { actions: { view: 'Go to :view', findings: 'Findings', review: 'Review' } }, finder: { button: 'Add someone' }, changes: { undo: 'Undo', count: { other: ':count' } } },
        ...overrides,
    });
    page.$refs = { paletteDialog: dialog(), paletteInput: { focus() {} }, newRoleDialog: dialog(), finderDialog: dialog() };
    page.sets = [];
    page.$wire = { set: (name, value) => page.sets.push([name, value]) };

    return page;
}

test('Ctrl K or Cmd K opens the search, also from a text field', () => {
    const page = palettePage();
    const press = (options) => {
        const event = { key: 'k', target: { tagName: 'INPUT' }, defaultPrevented: false, preventDefault() { this.defaultPrevented = true; }, ...options };
        page.onKeydown(event);

        return event;
    };

    assert.equal(press({ ctrlKey: true }).defaultPrevented, true);
    assert.equal(page.$refs.paletteDialog.open, true);

    page.closePalette();
    press({ metaKey: true });
    assert.equal(page.$refs.paletteDialog.open, true);

    const off = palettePage({ features: { command_palette: false } });
    off.onKeydown({ key: 'k', ctrlKey: true, target: {}, preventDefault() {} });
    assert.equal(off.$refs.paletteDialog.open, false);
});

test('offers only the actions the viewer may take', () => {
    const page = palettePage();
    const labels = () => page.paletteItems.filter((item) => item.kind === 'action').map((item) => item.label);

    assert.deepEqual(labels(), ['Go to Map', 'Go to People', 'Findings', 'New role', 'Add someone']);

    page.toggle(2, 'posts.update');
    assert.deepEqual(labels().slice(-2), ['Review', 'Undo']);

    const readOnly = palettePage({ readOnly: true });
    assert.deepEqual(readOnly.paletteItems.filter((item) => item.kind === 'action').map((item) => item.label), ['Go to Map', 'Go to People', 'Findings']);
});

test('the arrow keys and Enter pick a result and open it', () => {
    const page = palettePage();
    const key = (name) => page.onPaletteKey({ key: name, preventDefault() {} });

    page.openPalette();
    page.palette.query = 'ali';
    assert.deepEqual(page.paletteResults.map((item) => item.key), ['person:3']);

    key('Enter');
    assert.equal(page.$refs.paletteDialog.open, false);
    assert.equal(page.selectedPerson.id, 3);

    page.openPalette();
    page.palette.query = 'go to';
    key('ArrowDown');
    key('Enter');
    assert.deepEqual(page.sets, [['view', 'people']]);
});

test('finds roles and permissions by name as well as label', () => {
    const page = palettePage();

    page.palette.query = 'posts.pub';
    page.runPaletteItem(page.paletteResults[0]);
    assert.equal(page.selectedPermission.name, 'posts.publish');

    page.palette.query = 'archived';
    page.runPaletteItem(page.paletteResults[0]);
    assert.equal(page.selectedRole.id, 3);

    page.runPaletteItem(undefined);
});
