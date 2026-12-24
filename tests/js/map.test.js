import { test } from 'node:test';
import assert from 'node:assert/strict';
import { linkPath, mapLinks } from '../../resources/js/lib/map.js';

const state = {
    roles: [
        { id: 1, name: 'super-admin', kind: 'super', permissions: [] },
        { id: 2, name: 'editor', kind: 'custom', permissions: ['posts.view', 'posts.publish'] },
        { id: 3, name: 'archived', kind: 'custom', permissions: [] },
    ],
    permissions: [{ name: 'posts.view' }, { name: 'posts.update' }, { name: 'posts.publish' }],
    people: [
        { id: 1, roles: [1], permissions: [] },
        { id: 2, roles: [2], permissions: ['posts.update'] },
        { id: 3, roles: [2], permissions: [] },
    ],
};

const sorted = (set) => [...set].sort();

test('nothing is lit without a focus', () => {
    const links = mapLinks(null, state);

    assert.equal(links.people.size + links.roles.size + links.permissions.size + links.edges.length, 0);
});

test('a role lights its people and permissions', () => {
    const links = mapLinks({ type: 'role', id: '2' }, state);

    assert.deepEqual(sorted(links.people), ['2', '3']);
    assert.deepEqual(sorted(links.permissions), ['posts.publish', 'posts.view']);
    assert.deepEqual(links.edges, [
        ['person:2', 'role:2', 'role'],
        ['person:3', 'role:2', 'role'],
        ['role:2', 'permission:posts.view', 'grant'],
        ['role:2', 'permission:posts.publish', 'grant'],
    ]);
});

test('a super role lights every permission without drawing a line to each', () => {
    const links = mapLinks({ type: 'role', id: 1 }, state);

    assert.equal(links.all, true);
    assert.equal(links.permissions.size, 3);
    assert.deepEqual(links.edges, [['person:1', 'role:1', 'role']]);
});

test('a person lights their roles, what those give, and direct permissions', () => {
    const links = mapLinks({ type: 'person', id: 2 }, state);

    assert.deepEqual(sorted(links.roles), ['2']);
    assert.deepEqual(sorted(links.permissions), ['posts.publish', 'posts.update', 'posts.view']);
    assert.deepEqual(links.edges.filter(([, , kind]) => kind !== 'grant'), [
        ['person:2', 'role:2', 'role'],
        ['person:2', 'permission:posts.update', 'direct'],
    ]);
});

test('a permission lights the roles that give it and everyone who holds it', () => {
    const links = mapLinks({ type: 'permission', id: 'posts.view' }, state);

    assert.deepEqual(sorted(links.roles), ['1', '2']);
    assert.deepEqual(sorted(links.people), ['1', '2', '3']);

    const direct = mapLinks({ type: 'permission', id: 'posts.update' }, state);
    assert.deepEqual(sorted(direct.people), ['1', '2']);
    assert.deepEqual(direct.edges.filter(([, , kind]) => kind === 'direct'), [['person:2', 'permission:posts.update', 'direct']]);
});

test('unknown focus lights nothing', () => {
    for (const active of [{ type: 'role', id: 9 }, { type: 'person', id: 9 }, { type: 'permission', id: 'nope' }]) {
        assert.equal(mapLinks(active, state).edges.length, 0);
    }
});

test('lines leave from the sides that face each other, in either direction', () => {
    const origin = { left: 100, top: 50 };
    const left = { left: 110, right: 210, top: 60, bottom: 80 };
    const right = { left: 300, right: 400, top: 160, bottom: 180 };

    assert.equal(linkPath(left, right, origin), 'M110 20 C155 20 155 120 200 120');
    assert.equal(linkPath(right, left, origin), 'M200 120 C155 120 155 20 110 20', 'right to left pages draw the same line');
});
