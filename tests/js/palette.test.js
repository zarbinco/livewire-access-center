import { test } from 'node:test';
import assert from 'node:assert/strict';
import { nextOption, paletteResults } from '../../resources/js/lib/palette.js';

const items = [
    { key: 'a1', kind: 'action', label: 'New role' },
    { key: 'p1', kind: 'person', label: 'Rosa Post', detail: 'r***@example.com' },
    { key: 'm1', kind: 'permission', label: 'See posts', detail: 'posts.view' },
    { key: 'r1', kind: 'role', label: 'Support', detail: 'support' },
    { key: 'r2', kind: 'role', label: 'Poster', detail: 'poster' },
    { key: 'm2', kind: 'permission', label: 'Delete comments', detail: 'comments.delete' },
];

test('shows the actions before anything is typed', () => {
    assert.deepEqual(paletteResults('  ', items).map((item) => item.key), ['a1']);
});

test('ranks a start of the name, then a start of a word, then any part, then the detail', () => {
    assert.deepEqual(paletteResults('PO', items).map((item) => item.key), ['r2', 'm1', 'p1', 'r1']);
    assert.deepEqual(paletteResults('comments.', items).map((item) => item.key), ['m2']);
    assert.deepEqual(paletteResults('zzz', items), []);
});

test('keeps to the limit', () => {
    assert.equal(paletteResults('o', items, 2).length, 2);
});

test('arrow keys wrap around the options', () => {
    assert.equal(nextOption(0, 3, 'ArrowDown'), 1);
    assert.equal(nextOption(2, 3, 'ArrowDown'), 0);
    assert.equal(nextOption(0, 3, 'ArrowUp'), 2);
    assert.equal(nextOption(1, 3, 'End'), 2);
    assert.equal(nextOption(2, 3, 'Home'), 0);
    assert.equal(nextOption(1, 3, 'x'), 1);
    assert.equal(nextOption(5, 0, 'ArrowDown'), 0);
});
