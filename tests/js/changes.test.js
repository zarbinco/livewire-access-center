import { test } from 'node:test';
import assert from 'node:assert/strict';
import { buildChangeSet, countChanges, describeChanges } from '../../resources/js/lib/changes.js';
import { clone } from '../../resources/js/lib/model.js';

const base = {
    fingerprint: 'f1',
    roles: [
        { id: 1, name: 'super-admin', label: 'Super admin', description: null, color: '#7c3aed', icon: 'key', kind: 'super', permissions: [] },
        { id: 2, name: 'editor', label: 'Editor', description: 'Runs the blog', color: null, icon: null, kind: 'custom', permissions: ['posts.view', 'posts.update'] },
        { id: 3, name: 'writer', label: 'writer', description: null, color: null, icon: null, kind: 'custom', permissions: ['posts.view'] },
    ],
    permissions: ['posts.view', 'posts.update', 'posts.publish', 'posts.delete', 'reports.view', 'reports.export', 'a', 'b']
        .map((name, index) => ({ id: index + 1, name, label: name })),
    people: [
        { id: 10, name: 'Sara', roles: [1], permissions: [] },
        { id: 11, name: 'Reza', roles: [2, 3], permissions: ['reports.view'] },
    ],
};

test('nothing staged means an empty change set', () => {
    assert.deepEqual(buildChangeSet(base, clone(base)), { fingerprint: 'f1' });
    assert.deepEqual(describeChanges(base, clone(base)), []);
});

test('sends only what changed on a role, with its full permission list', () => {
    const draft = clone(base);
    draft.roles[1].permissions = ['posts.update', 'posts.view', 'posts.publish'];
    draft.roles[1].color = '#123456';
    draft.roles[1].description = '  ';

    assert.deepEqual(buildChangeSet(base, draft).roles, {
        update: [{ id: 2, description: null, color: '#123456', permissions: ['posts.publish', 'posts.update', 'posts.view'] }],
    });
});

test('a permission list in another order is no change', () => {
    const draft = clone(base);
    draft.roles[1].permissions = ['posts.update', 'posts.view'];

    assert.deepEqual(buildChangeSet(base, draft), { fingerprint: 'f1' });
});

test('renames clear a label that only followed the old name', () => {
    const draft = clone(base);
    draft.roles[2].name = 'author';
    draft.roles[2].label = 'author';

    assert.deepEqual(buildChangeSet(base, draft).roles.update, [{ id: 3, name: 'author', label: null }]);
    assert.deepEqual(describeChanges(base, draft).map((change) => change.type), ['role.renamed']);
});

test('renames keep a label of its own', () => {
    const draft = clone(base);
    draft.roles[1].name = 'chief-editor';

    assert.deepEqual(buildChangeSet(base, draft).roles.update, [{ id: 2, name: 'chief-editor' }]);
});

test('an empty label or one that repeats the name clears the label', () => {
    const draft = clone(base);
    draft.roles[1].label = 'editor';

    assert.deepEqual(buildChangeSet(base, draft).roles.update, [{ id: 2, label: null }]);
    assert.deepEqual(describeChanges(base, draft), [{ type: 'role.details', role: draft.roles[1], fields: ['label'] }]);
});

test('never sends permissions for super roles', () => {
    const draft = clone(base);
    draft.roles[0].permissions = ['posts.view'];
    draft.roles[0].icon = 'star';

    assert.deepEqual(buildChangeSet(base, draft).roles.update, [{ id: 1, icon: 'star' }]);
});

test('creates new roles by key and refers to them by key', () => {
    const draft = clone(base);
    draft.roles.push({ id: 'new-1', key: 'new-1', name: ' moderator ', label: 'Moderator', description: null, color: '#0f766e', icon: null, kind: 'custom', permissions: ['b', 'a'] });
    draft.people[0].roles.push('new-1');

    const set = buildChangeSet(base, draft);

    assert.deepEqual(set.roles.create, [{ key: 'new-1', name: 'moderator', permissions: ['a', 'b'], label: 'Moderator', color: '#0f766e' }]);
    assert.deepEqual(set.people, [{ id: 10, add: ['new-1'] }]);
});

test('deletes removed roles without removing them from people again', () => {
    const draft = clone(base);
    draft.roles = draft.roles.filter((role) => role.id !== 3);
    draft.people[1].roles = [2];

    const set = buildChangeSet(base, draft);
    const changes = describeChanges(base, draft);

    assert.deepEqual(set.roles, { delete: [3] });
    assert.equal(set.people, undefined);
    assert.equal(changes.length, 1);
    assert.equal(changes[0].type, 'role.deleted');
    assert.deepEqual(changes[0].members.map((person) => person.id), [11]);
});

test('tracks roles and direct permissions of people', () => {
    const draft = clone(base);
    draft.people[1].roles = [3];
    draft.people[1].permissions = ['reports.export'];
    draft.people.push({ id: 12, name: 'Nora', roles: [2], permissions: [] });

    assert.deepEqual(buildChangeSet(base, draft).people, [
        { id: 11, remove: [2], grant: ['reports.export'], revoke: ['reports.view'] },
        { id: 12, add: [2] },
    ]);

    const changes = describeChanges(base, draft);

    assert.deepEqual(changes.map((change) => change.type), ['person.roles', 'person.permissions', 'person.roles']);
    assert.equal(changes[0].removed[0].name, 'editor');
});

test('counts each permission or role given or taken', () => {
    const draft = clone(base);
    draft.roles[1].permissions = ['posts.view', 'posts.publish'];
    draft.roles[2].name = 'author';
    draft.roles[2].label = 'author';
    draft.roles.push({ id: 'new-1', key: 'new-1', name: 'x', label: 'x', kind: 'custom', permissions: ['a', 'b'] });

    const changes = describeChanges(base, draft);

    assert.deepEqual(changes.map((change) => change.type), ['role.created', 'role.permissions', 'role.permissions', 'role.renamed']);
    assert.equal(countChanges(changes), 1 + 2 + 1 + 2);
});

test('rebase replays the staged differences on a newer snapshot', async () => {
    const { rebase } = await import('../../resources/js/lib/changes.js');
    const draft = clone(base);
    draft.roles[1].permissions = ['posts.view', 'posts.publish'];
    draft.roles[1].color = '#123456';
    draft.roles = draft.roles.filter((role) => role.id !== 3);
    draft.roles.push({ id: 'new-1', key: 'new-1', name: 'moderator', label: 'moderator', kind: 'custom', permissions: ['posts.view', 'b'], members: [] });
    draft.people[0].roles.push('new-1');
    draft.people[1].roles = [2];

    const fresh = clone(base);
    fresh.fingerprint = 'f2';
    fresh.roles[1].permissions = ['posts.view', 'posts.update', 'posts.delete'];
    fresh.roles[1].label = 'Chief editor';
    fresh.people.push({ id: 12, name: 'Nora', roles: [3], permissions: [] });
    fresh.permissions = fresh.permissions.filter((permission) => permission.name !== 'b');

    const result = rebase(base, draft, fresh);

    assert.equal(result.fingerprint, 'f2');
    assert.deepEqual(result.roles.map((role) => role.id), [1, 2, 'new-1']);
    assert.deepEqual(result.roles[1].permissions.sort(), ['posts.delete', 'posts.publish', 'posts.view'], 'their delete stays, my update removal and publish apply');
    assert.equal(result.roles[1].label, 'Chief editor', 'their label stays');
    assert.equal(result.roles[1].color, '#123456');
    assert.deepEqual(result.roles[2].permissions, ['posts.view'], 'permissions that no longer exist are dropped');
    assert.deepEqual(result.people.map((person) => [person.id, person.roles]), [[10, [1, 'new-1']], [11, [2]], [12, []]]);
    assert.deepEqual(buildChangeSet({ ...fresh, roles: fresh.roles }, result).roles.delete, [3]);
});

test('rebase drops changes to roles someone else deleted', async () => {
    const { rebase } = await import('../../resources/js/lib/changes.js');
    const draft = clone(base);
    draft.roles[2].permissions = ['posts.view', 'posts.update'];

    const fresh = clone(base);
    fresh.roles = fresh.roles.filter((role) => role.id !== 3);
    fresh.people[1].roles = [2];

    const result = rebase(base, draft, fresh);

    assert.deepEqual(result.roles.map((role) => role.id), [1, 2]);
    assert.deepEqual(buildChangeSet(fresh, result), { fingerprint: 'f1' });
});

test('creates, renames and deletes permissions, without noise on the roles that keep them', () => {
    const draft = clone(base);
    draft.permissions.find((permission) => permission.name === 'posts.update').name = 'posts.edit';
    draft.roles[1].permissions = ['posts.view', 'posts.edit'];
    draft.permissions = draft.permissions.filter((permission) => permission.name !== 'reports.view');
    draft.people[1].permissions = [];
    draft.permissions.push({ id: 'new-permission-1', key: 'new-permission-1', name: 'posts.pin', label: 'posts.pin' });
    draft.roles[2].permissions = ['posts.view', 'posts.pin'];

    assert.deepEqual(buildChangeSet(base, draft), {
        fingerprint: 'f1',
        permissions: { create: [{ name: 'posts.pin' }], update: [{ id: 2, name: 'posts.edit' }], delete: [5] },
        roles: { update: [{ id: 3, permissions: ['posts.pin', 'posts.view'] }] },
    });

    const changes = describeChanges(base, draft);

    assert.deepEqual(changes.map((change) => change.type), ['permission.created', 'permission.renamed', 'permission.deleted', 'role.permissions']);
    assert.deepEqual([changes[1].from, changes[1].to], ['posts.update', 'posts.edit']);
    assert.deepEqual(changes[2].people.map((person) => person.id), [11]);
    assert.deepEqual(changes[3].added, ['posts.pin']);
    assert.deepEqual(changes[3].removed, []);
});

test('rebase carries permission renames into a newer snapshot', async () => {
    const { rebase } = await import('../../resources/js/lib/changes.js');
    const draft = clone(base);
    draft.permissions.find((permission) => permission.name === 'posts.update').name = 'posts.edit';
    draft.roles[1].permissions = ['posts.view', 'posts.edit'];

    const fresh = clone(base);
    fresh.roles[2].permissions = ['posts.view', 'posts.update'];

    const result = rebase(base, draft, fresh);

    assert.deepEqual(result.roles[1].permissions, ['posts.view', 'posts.edit']);
    assert.deepEqual(result.roles[2].permissions, ['posts.view', 'posts.edit'], 'their grant follows my rename');
    assert.deepEqual(buildChangeSet(fresh, result), { fingerprint: 'f1', permissions: { update: [{ id: 2, name: 'posts.edit' }] } });
});
