import { test } from 'node:test';
import assert from 'node:assert/strict';
import { autoColor, cellState, findById, initial, membersOf, permissionGroups, unmetRequirements } from '../../resources/js/lib/model.js';

test('groups permissions in catalog order with ungrouped ones last, and numbers the rows', () => {
    const groups = permissionGroups([
        { name: 'misc', group: null },
        { name: 'posts.view', group: 'Posts' },
        { name: 'users.view', group: 'People' },
        { name: 'posts.create', group: 'Posts' },
    ], 'Other');

    assert.deepEqual(groups.map((group) => [group.key, group.label]), [['Posts', 'Posts'], ['People', 'People'], ['', 'Other']]);
    assert.deepEqual(groups.flatMap((group) => group.permissions.map((permission) => [permission.name, permission.row])), [
        ['posts.view', 0], ['posts.create', 1], ['users.view', 2], ['misc', 3],
    ]);
});

test('puts groups the app names first, in its order, with its labels', () => {
    const groups = permissionGroups([
        { name: 'misc', group: null },
        { name: 'posts.view', group: 'posts' },
        { name: 'users.view', group: 'users' },
        { name: 'comments.view', group: 'comments' },
        { name: 'posts.create', group: 'posts' },
    ], 'Other', [{ key: 'users', label: 'People' }, { key: 'missing', label: 'Missing' }, { key: 'posts', label: 'Blog' }]);

    assert.deepEqual(groups.map((group) => [group.key, group.label]), [['users', 'People'], ['posts', 'Blog'], ['comments', 'comments'], ['', 'Other']]);
    assert.deepEqual(groups.flatMap((group) => group.permissions.map((permission) => [permission.name, permission.row])), [
        ['users.view', 0], ['posts.view', 1], ['posts.create', 2], ['comments.view', 3], ['misc', 4],
    ]);
});

test('does not change the permissions it groups', () => {
    const permissions = [{ name: 'posts.view', group: 'Posts' }];

    permissionGroups(permissions, 'Other');

    assert.deepEqual(permissions, [{ name: 'posts.view', group: 'Posts' }]);
});

test('tells the state of a cell', () => {
    const before = { kind: 'custom', permissions: ['posts.view', 'posts.delete'] };
    const now = { kind: 'custom', permissions: ['posts.view', 'posts.create'] };

    assert.equal(cellState(now, before, 'posts.view'), 'on');
    assert.equal(cellState(now, before, 'posts.create'), 'add');
    assert.equal(cellState(now, before, 'posts.delete'), 'rem');
    assert.equal(cellState(now, before, 'posts.publish'), 'off');
    assert.equal(cellState(now, null, 'posts.view'), 'add');
    assert.equal(cellState({ kind: 'super', permissions: [] }, null, 'posts.view'), 'auto');
});

test('lists requirements the role does not meet', () => {
    const publish = { name: 'posts.publish', requires: [['posts.view'], ['posts.update', 'posts.create']] };

    assert.deepEqual(unmetRequirements({ kind: 'custom', permissions: ['posts.publish'] }, publish), [['posts.view'], ['posts.update', 'posts.create']]);
    assert.deepEqual(unmetRequirements({ kind: 'custom', permissions: ['posts.publish', 'posts.view', 'posts.create'] }, publish), []);
    assert.deepEqual(unmetRequirements({ kind: 'custom', permissions: ['posts.view'] }, publish), [], 'only for permissions the role has');
    assert.deepEqual(unmetRequirements({ kind: 'super', permissions: ['posts.publish'] }, publish), []);
    assert.deepEqual(unmetRequirements({ kind: 'custom', permissions: [] }, null), []);
});

test('picks the same colour for the same name', () => {
    const colors = ['#111111', '#222222', '#333333'];

    assert.equal(autoColor('editor', colors), autoColor('editor', colors));
    assert.ok(colors.includes(autoColor('رسانه', colors)));
    assert.equal(autoColor('editor', []), '#64748b');
});

test('takes the first letter of a label', () => {
    assert.equal(initial('editor'), 'E');
    assert.equal(initial('  ویراستار'), 'و');
    assert.equal(initial('😀 fun'), '😀');
    assert.equal(initial(''), '?');
    assert.equal(initial(null), '?');
});

test('finds by id whether it is a number or a string', () => {
    const roles = [{ id: 1 }, { id: 'a2' }];

    assert.equal(findById(roles, '1'), roles[0]);
    assert.equal(findById(roles, 'a2'), roles[1]);
    assert.equal(findById(roles, 3), null);
});

test('lists the members of a role', () => {
    const people = [{ id: 1, roles: [1, 2] }, { id: 2, roles: ['2'] }, { id: 3, roles: [] }];

    assert.deepEqual(membersOf({ id: 2 }, people).map((person) => person.id), [1, 2]);
    assert.deepEqual(membersOf({ id: 9 }, people), []);
});
