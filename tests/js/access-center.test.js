import { test } from 'node:test';
import assert from 'node:assert/strict';
import { accessCenter, nextTabIndex, register } from '../../resources/js/access-center.js';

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
