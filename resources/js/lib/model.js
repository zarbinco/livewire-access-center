/**
 * Pure helpers over the snapshot the server sends: roles, permissions and
 * people. They never change their arguments.
 */

export const clone = (value) => JSON.parse(JSON.stringify(value));

export const sameId = (a, b) => String(a) === String(b);

export function findById(list, id) {
    return list.find((item) => sameId(item.id, id)) ?? null;
}

/**
 * Permissions in groups, in the order the catalog gives them. Permissions
 * without a group come last.
 *
 * @param {Array<{name: string, group: string|null}>} permissions
 * @param {string} ungrouped Label of the group without a name.
 * @returns {Array<{key: string, label: string, permissions: Array}>} Each permission also gets its row number.
 */
export function permissionGroups(permissions, ungrouped) {
    const groups = new Map();
    const rest = [];

    for (const permission of permissions) {
        if (!permission.group) {
            rest.push(permission);
            continue;
        }

        if (!groups.has(permission.group)) {
            groups.set(permission.group, { key: permission.group, label: permission.group, permissions: [] });
        }

        groups.get(permission.group).permissions.push(permission);
    }

    const result = [...groups.values()];

    if (rest.length) {
        result.push({ key: '', label: ungrouped, permissions: rest });
    }

    // Number the rows across groups, for moving between cells with the keyboard.
    let row = 0;

    return result.map((group) => ({ ...group, permissions: group.permissions.map((permission) => ({ ...permission, row: row++ })) }));
}

/**
 * The state of one matrix cell: 'auto' for super roles, which hold every
 * permission; otherwise 'on' or 'off', or 'add' and 'rem' while a change
 * is staged.
 *
 * @param {{kind: string, permissions: string[]}} role The role as staged.
 * @param {{permissions: string[]}|null} before The role as saved, null for a new role.
 * @param {string} permission
 */
export function cellState(role, before, permission) {
    if (role.kind === 'super') {
        return 'auto';
    }

    const now = role.permissions.includes(permission);
    const was = before ? before.permissions.includes(permission) : false;

    if (now) {
        return was ? 'on' : 'add';
    }

    return was ? 'rem' : 'off';
}

/**
 * Requirements of a permission that the role does not meet. Each entry is
 * a list of names of which the role needs one.
 *
 * @param {{kind: string, permissions: string[]}} role
 * @param {{name: string, requires: string[][]}|null} permission
 * @returns {string[][]}
 */
export function unmetRequirements(role, permission) {
    if (!permission || role.kind === 'super' || !role.permissions.includes(permission.name)) {
        return [];
    }

    return (permission.requires ?? []).filter((group) => !group.some((name) => role.permissions.includes(name)));
}

/**
 * A steady colour for a role without its own, picked from the swatches by
 * its name.
 *
 * @param {string} name
 * @param {string[]} colors
 */
export function autoColor(name, colors) {
    if (!colors.length) {
        return '#64748b';
    }

    let hash = 0;

    for (const character of String(name)) {
        hash = (hash * 31 + character.codePointAt(0)) >>> 0;
    }

    return colors[hash % colors.length];
}

/**
 * The first letter of a label, for roles without an icon.
 *
 * @param {string} text
 */
export function initial(text) {
    return [...String(text ?? '').trim()][0]?.toLocaleUpperCase() ?? '?';
}

/**
 * The people who hold a role.
 *
 * @param {{id: number|string}} role
 * @param {Array<{roles: Array<number|string>}>} people
 */
export function membersOf(role, people) {
    return people.filter((person) => person.roles.some((id) => sameId(id, role.id)));
}
