import { test } from 'node:test';
import assert from 'node:assert/strict';
import { builtInFindings } from '../../resources/js/lib/findings.js';

const state = () => ({
    roles: [
        { id: 1, name: 'super-admin', kind: 'super', permissions: [] },
        { id: 2, name: 'editor', kind: 'custom', permissions: ['posts.view', 'posts.publish'] },
        { id: 3, name: 'archived', kind: 'custom', permissions: [] },
        { id: 4, name: 'guest', kind: 'custom', permissions: [] },
        { id: 5, name: 'staff', kind: 'protected', permissions: ['posts.view'] },
    ],
    permissions: [
        { name: 'posts.view', requires: [] },
        { name: 'posts.update', requires: [['posts.view']] },
        { name: 'posts.publish', requires: [['posts.update', 'posts.create']] },
        { name: 'posts.delete', requires: [] },
    ],
    people: [
        { id: 1, roles: [1], permissions: [] },
        { id: 2, roles: [2, 5], permissions: ['posts.delete'] },
        { id: 3, roles: [4], permissions: [] },
    ],
});

test('finds what is worth a look, warnings first', () => {
    const findings = builtInFindings(state());

    assert.deepEqual(findings.map((finding) => [finding.level, finding.key]), [
        ['warning', 'unmet:2'],
        ['notice', 'empty_role:3'],
        ['notice', 'role_gives_nothing:4'],
        ['notice', 'direct:2'],
        ['notice', 'unused:posts.update'],
    ]);
    assert.deepEqual(findings[0].permissions.map((permission) => permission.name), ['posts.publish']);
    assert.deepEqual(findings[3].permissions.map((permission) => permission.name), ['posts.delete']);
});

test('only custom roles count as empty or giving nothing', () => {
    const current = state();
    current.people = [];

    assert.deepEqual(builtInFindings(current).filter((finding) => finding.type === 'empty_role').map((finding) => finding.role.id), [2, 3, 4]);
});

test('warns about more super role holders than the limit, unless the limit is 0', () => {
    const current = state();
    current.people.push({ id: 4, roles: [1], permissions: [] }, { id: 5, roles: [1], permissions: [] });

    assert.equal(builtInFindings(current, { superPeopleMax: 2 }).find((finding) => finding.type === 'many_super').count, 3);
    assert.equal(builtInFindings(current, { superPeopleMax: 3 }).some((finding) => finding.type === 'many_super'), false);
    assert.equal(builtInFindings(current, { superPeopleMax: 0 }).some((finding) => finding.type === 'many_super'), false);
    assert.equal(builtInFindings(current).some((finding) => finding.type === 'many_super'), false, 'the default limit is 3');
});

test('nothing to find in a tidy state', () => {
    assert.deepEqual(builtInFindings({ roles: [], permissions: [], people: [] }), []);
});
