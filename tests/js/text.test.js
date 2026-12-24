import { test } from 'node:test';
import assert from 'node:assert/strict';
import { createText } from '../../resources/js/lib/text.js';

const copy = {
    people: { one: ':count person', other: ':count people' },
    nobody: 'Nobody yet',
    matrix: { needs: 'Also needs :requirement.' },
};

test('reads dotted keys and fills in replacements', () => {
    const { t } = createText(copy, 'en');

    assert.equal(t('nobody'), 'Nobody yet');
    assert.equal(t('matrix.needs', { requirement: 'See posts' }), 'Also needs See posts.');
});

test('shows the key when a text is missing', () => {
    const { t } = createText(copy, 'en');

    assert.equal(t('matrix.missing'), 'matrix.missing');
    assert.equal(t('matrix'), 'matrix');
});

test('picks the plural form by the rules of the language', () => {
    const { tc } = createText(copy, 'en');

    assert.equal(tc('people', 1), '1 person');
    assert.equal(tc('people', 0), '0 people');
    assert.equal(tc('people', 1200), '1,200 people');
});

test('writes numbers with the digits of the language', () => {
    const { tc, number } = createText({ people: { one: ':count نفر', other: ':count نفر' } }, 'fa');

    assert.equal(number(12), '۱۲');
    assert.equal(tc('people', 3), '۳ نفر');
});

test('falls back to the other form, and to plain text without forms', () => {
    const { tc } = createText({ only: { other: ':count items' }, plain: ':count things' }, 'en');

    assert.equal(tc('only', 1), '1 items');
    assert.equal(tc('plain', 2), '2 things');
});

test('survives a locale the browser does not know', () => {
    const { number } = createText({}, 'not a locale!');

    assert.equal(number(5), '5');
});

test('isolates names in right-to-left texts, but not numbers', () => {
    const { t, tc } = createText({ needs: 'به :name نیاز دارد', people: { other: ':count نفر' } }, 'fa', true);

    assert.equal(t('needs', { name: 'posts.view' }), 'به \u2068posts.view\u2069 نیاز دارد');
    assert.equal(tc('people', 2), '۲ نفر');
});
