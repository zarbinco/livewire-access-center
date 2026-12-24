/**
 * The Ctrl K search: rank roles, permissions, people and actions by how
 * well they match what was typed.
 */

const KIND_ORDER = ['action', 'role', 'permission', 'person'];

/**
 * @param {string} query
 * @param {Array<{key: string, kind: string, label: string, detail?: string|null}>} items
 * @param {number} limit
 */
export function paletteResults(query, items, limit = 12) {
    const folded = String(query ?? '').trim().toLocaleLowerCase();
    const order = (item) => KIND_ORDER.indexOf(item.kind);

    if (folded === '') {
        return items.filter((item) => item.kind === 'action').slice(0, limit);
    }

    const score = (item) => {
        const label = String(item.label ?? '').toLocaleLowerCase();
        const detail = String(item.detail ?? '').toLocaleLowerCase();

        if (label.startsWith(folded)) {
            return 4;
        }

        if (label.split(/[\s.:_-]+/u).some((word) => word.startsWith(folded))) {
            return 3;
        }

        if (label.includes(folded)) {
            return 2;
        }

        return detail.includes(folded) ? 1 : 0;
    };

    return items
        .map((item, index) => ({ item, index, score: score(item) }))
        .filter((entry) => entry.score > 0)
        .sort((a, b) => b.score - a.score || order(a.item) - order(b.item) || a.index - b.index)
        .slice(0, limit)
        .map((entry) => entry.item);
}

/**
 * The next option for the arrow keys, wrapping around.
 */
export function nextOption(current, count, key) {
    if (count === 0) {
        return 0;
    }

    if (key === 'ArrowDown') {
        return (current + 1) % count;
    }

    if (key === 'ArrowUp') {
        return (current - 1 + count) % count;
    }

    if (key === 'Home') {
        return 0;
    }

    return key === 'End' ? count - 1 : current;
}
