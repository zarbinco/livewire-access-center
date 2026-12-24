/**
 * The Map view: which people, roles and permissions belong to the one in
 * focus, and the lines between them.
 */

import { sameId } from './model.js';

export const personKey = (id) => `person:${id}`;
export const roleKey = (id) => `role:${id}`;
export const permissionKey = (name) => `permission:${name}`;

/**
 * Everything linked to the active person, role or permission.
 *
 * Super roles hold every permission: the permissions are lit, but no lines
 * are drawn to them, so the map stays readable.
 *
 * @param {{type: 'person'|'role'|'permission', id: string|number}|null} active
 * @param {{roles: object[], permissions: object[], people: object[]}} state
 * @returns {{people: Set<string>, roles: Set<string>, permissions: Set<string>, all: boolean, edges: Array<[string, string, string]>}}
 *          Edges are [from, to, kind], kind being 'role' (person to role), 'grant' (role to permission) or 'direct'.
 */
export function mapLinks(active, state) {
    const links = { people: new Set(), roles: new Set(), permissions: new Set(), all: false, edges: [] };

    if (!active) {
        return links;
    }

    const roleOf = (id) => state.roles.find((role) => sameId(role.id, id));
    const holds = (role, name) => role.kind === 'super' || role.permissions.includes(name);
    const litRole = (role) => {
        links.roles.add(String(role.id));

        if (role.kind === 'super') {
            links.all = true;
        }
    };

    if (active.type === 'role') {
        const role = roleOf(active.id);

        if (!role) {
            return links;
        }

        litRole(role);

        for (const person of state.people.filter((candidate) => candidate.roles.some((id) => sameId(id, role.id)))) {
            links.people.add(String(person.id));
            links.edges.push([personKey(person.id), roleKey(role.id), 'role']);
        }

        for (const permission of state.permissions.filter((candidate) => holds(role, candidate.name))) {
            links.permissions.add(permission.name);

            if (role.kind !== 'super') {
                links.edges.push([roleKey(role.id), permissionKey(permission.name), 'grant']);
            }
        }
    } else if (active.type === 'person') {
        const person = state.people.find((candidate) => sameId(candidate.id, active.id));

        if (!person) {
            return links;
        }

        links.people.add(String(person.id));

        for (const role of person.roles.map(roleOf).filter(Boolean)) {
            litRole(role);
            links.edges.push([personKey(person.id), roleKey(role.id), 'role']);

            for (const permission of state.permissions.filter((candidate) => holds(role, candidate.name))) {
                links.permissions.add(permission.name);

                if (role.kind !== 'super') {
                    links.edges.push([roleKey(role.id), permissionKey(permission.name), 'grant']);
                }
            }
        }

        for (const name of person.permissions ?? []) {
            if (state.permissions.some((permission) => permission.name === name)) {
                links.permissions.add(name);
                links.edges.push([personKey(person.id), permissionKey(name), 'direct']);
            }
        }
    } else if (active.type === 'permission') {
        const permission = state.permissions.find((candidate) => candidate.name === active.id);

        if (!permission) {
            return links;
        }

        links.permissions.add(permission.name);

        for (const role of state.roles.filter((candidate) => holds(candidate, permission.name))) {
            links.roles.add(String(role.id));
            links.edges.push([roleKey(role.id), permissionKey(permission.name), 'grant']);

            for (const person of state.people.filter((candidate) => candidate.roles.some((id) => sameId(id, role.id)))) {
                links.people.add(String(person.id));
                links.edges.push([personKey(person.id), roleKey(role.id), 'role']);
            }
        }

        for (const person of state.people.filter((candidate) => (candidate.permissions ?? []).includes(permission.name))) {
            links.people.add(String(person.id));
            links.edges.push([personKey(person.id), permissionKey(permission.name), 'direct']);
        }
    }

    return links;
}

/**
 * A curved line between two boxes, from the side of one that faces the
 * other, in the coordinates of the box that holds them both.
 *
 * @param {{left: number, right: number, top: number, bottom: number}} from
 * @param {{left: number, right: number, top: number, bottom: number}} to
 * @param {{left: number, top: number}} origin
 */
export function linkPath(from, to, origin) {
    const forward = (from.left + from.right) / 2 <= (to.left + to.right) / 2;
    const x1 = (forward ? from.right : from.left) - origin.left;
    const x2 = (forward ? to.left : to.right) - origin.left;
    const y1 = (from.top + from.bottom) / 2 - origin.top;
    const y2 = (to.top + to.bottom) / 2 - origin.top;
    const middle = (x1 + x2) / 2;
    const round = (value) => Math.round(value * 10) / 10;

    return `M${round(x1)} ${round(y1)} C${round(middle)} ${round(y1)} ${round(middle)} ${round(y2)} ${round(x2)} ${round(y2)}`;
}
