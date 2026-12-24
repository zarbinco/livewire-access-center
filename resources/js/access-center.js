/**
 * Behaviour of the Access Center page, written for the Alpine.js copy that
 * ships with Livewire. Built to resources/dist/access-center.js.
 */

const TAB_KEYS = ['ArrowLeft', 'ArrowRight', 'Home', 'End'];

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
 * The Alpine component on the page root: x-data="accessCenter".
 */
export function accessCenter() {
    return {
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
