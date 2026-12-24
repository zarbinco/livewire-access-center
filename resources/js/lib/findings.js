/**
 * Built-in findings: things in the staged state that are worth a look.
 * They are worked out in the page, so they follow every staged change.
 */

import { sameId, unmetRequirements } from './model.js';

/**
 * @param {{roles: object[], permissions: object[], people: object[]}} state
 * @param {{superPeopleMax?: number}} options
 * @returns {Array<{key: string, type: string, level: 'warning'|'notice', role?: object, person?: object, permission?: object, permissions?: object[], count?: number}>}
 */
export function builtInFindings(state, options = {}) {
    const findings = [];
    const holders = (role) => state.people.filter((person) => person.roles.some((id) => sameId(id, role.id)));

    for (const role of state.roles) {
        if (role.kind === 'super') {
            continue;
        }

        const unmet = state.permissions.filter((permission) => unmetRequirements(role, permission).length > 0);

        if (unmet.length) {
            findings.push({ key: `unmet:${role.id}`, type: 'unmet', level: 'warning', role, permissions: unmet });
        }

        if (role.kind !== 'custom') {
            continue;
        }

        if (!holders(role).length) {
            findings.push({ key: `empty_role:${role.id}`, type: 'empty_role', level: 'notice', role });
        } else if (!role.permissions.length) {
            findings.push({ key: `role_gives_nothing:${role.id}`, type: 'role_gives_nothing', level: 'notice', role });
        }
    }

    const supers = state.roles.filter((role) => role.kind === 'super');
    const superPeople = state.people.filter((person) => supers.some((role) => person.roles.some((id) => sameId(id, role.id))));
    const max = Number.isInteger(options.superPeopleMax) ? options.superPeopleMax : 3;

    if (supers.length && max > 0 && superPeople.length > max) {
        findings.push({ key: 'many_super', type: 'many_super', level: 'warning', role: supers[0], count: superPeople.length, max });
    }

    for (const person of state.people) {
        const direct = (person.permissions ?? []).map((name) => state.permissions.find((permission) => permission.name === name)).filter(Boolean);

        if (direct.length) {
            findings.push({ key: `direct:${person.id}`, type: 'direct', level: 'notice', person, permissions: direct });
        }
    }

    for (const permission of state.permissions) {
        const given = state.roles.some((role) => role.kind !== 'super' && role.permissions.includes(permission.name))
            || state.people.some((person) => (person.permissions ?? []).includes(permission.name));

        if (!given) {
            findings.push({ key: `unused:${permission.name}`, type: 'unused_permission', level: 'notice', permission });
        }
    }

    return findings.sort((a, b) => (a.level === b.level ? 0 : a.level === 'warning' ? -1 : 1));
}
