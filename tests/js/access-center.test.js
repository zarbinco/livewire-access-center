import { test } from 'node:test';
import assert from 'node:assert/strict';
import { accessCenter, nextCell, nextTabIndex, register } from '../../resources/js/access-center.js';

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
