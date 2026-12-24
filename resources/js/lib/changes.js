/**
 * Turns the difference between what is saved (base) and what the person
 * staged (draft) into the change set the server applies, and into a list
 * of changes to show before applying. Pure functions; nothing is changed.
 */

import { sameId } from './model.js';

const text = (value) => (typeof value === 'string' && value.trim() !== '' ? value.trim() : null);

/** A label that only repeats the name is no label of its own. */
const ownLabel = (role) => (text(role.label) !== null && text(role.label) !== role.name ? text(role.label) : null);

const sorted = (list) => [...list].map(String).sort();

const sameList = (a, b) => JSON.stringify(sorted(a)) === JSON.stringify(sorted(b));

export const isNewRole = (role) => typeof role.key === 'string' && role.key !== '';

/**
 * The change set for AccessCenter::apply(), as described in
 * src/Changes/ChangeSet.php. Sections without changes are left out.
 *
 * @param {object} base The snapshot as saved.
 * @param {object} draft The snapshot with the staged changes.
 */
export function buildChangeSet(base, draft) {
    const set = { fingerprint: base.fingerprint, roles: { create: [], update: [], delete: [] }, people: [] };
    const deleted = new Set();

    for (const before of base.roles) {
        if (!draft.roles.some((role) => sameId(role.id, before.id))) {
            set.roles.delete.push(before.id);
            deleted.add(String(before.id));
        }
    }

    for (const role of draft.roles) {
        if (isNewRole(role)) {
            const create = { key: role.key, name: role.name.trim(), permissions: sorted(role.permissions) };

            for (const [field, value] of Object.entries({ label: ownLabel(role), description: text(role.description), color: role.color, icon: role.icon })) {
                if (value) {
                    create[field] = value;
                }
            }

            set.roles.create.push(create);
            continue;
        }

        const before = base.roles.find((candidate) => sameId(candidate.id, role.id));

        if (!before) {
            continue;
        }

        const update = {};
        const renamed = role.name.trim() !== before.name;

        if (renamed) {
            update.name = role.name.trim();
        }

        // A label that followed the old name is cleared, so it follows the new one.
        if (ownLabel(role) !== ownLabel(before) || (renamed && ownLabel(before) === null)) {
            update.label = ownLabel(role);
        }

        for (const field of ['description', 'color', 'icon']) {
            if (text(role[field]) !== text(before[field])) {
                update[field] = text(role[field]);
            }
        }

        if (role.kind !== 'super' && !sameList(role.permissions, before.permissions)) {
            update.permissions = sorted(role.permissions);
        }

        if (Object.keys(update).length) {
            set.roles.update.push({ id: role.id, ...update });
        }
    }

    const roleRef = (id) => draft.roles.find((role) => sameId(role.id, id))?.key || id;

    for (const person of draft.people) {
        const before = base.people.find((candidate) => sameId(candidate.id, person.id)) ?? { roles: [], permissions: [] };
        const change = { id: person.id };
        const add = person.roles.filter((id) => !before.roles.some((old) => sameId(old, id))).map(roleRef);
        const remove = before.roles.filter((id) => !deleted.has(String(id)) && !person.roles.some((now) => sameId(now, id)));
        const grant = (person.permissions ?? []).filter((name) => !(before.permissions ?? []).includes(name));
        const revoke = (before.permissions ?? []).filter((name) => !(person.permissions ?? []).includes(name));

        for (const [field, list] of Object.entries({ add, remove, grant, revoke })) {
            if (list.length) {
                change[field] = list;
            }
        }

        if (Object.keys(change).length > 1) {
            set.people.push(change);
        }
    }

    for (const action of ['create', 'update', 'delete']) {
        if (!set.roles[action].length) {
            delete set.roles[action];
        }
    }

    if (!Object.keys(set.roles).length) {
        delete set.roles;
    }

    if (!set.people.length) {
        delete set.people;
    }

    return set;
}

/**
 * The staged changes, one entry per thing a person would check:
 *
 * - { type: 'role.created', role }
 * - { type: 'role.deleted', role, members }
 * - { type: 'role.renamed', role, from, to }
 * - { type: 'role.details', role, fields } label and description
 * - { type: 'role.appearance', role } colour and icon
 * - { type: 'role.permissions', role, added, removed }
 * - { type: 'person.roles', person, added, removed }
 * - { type: 'person.permissions', person, added, removed }
 *
 * @returns {Array<object>}
 */
export function describeChanges(base, draft) {
    const set = buildChangeSet(base, draft);
    const changes = [];
    const draftRole = (id) => draft.roles.find((role) => sameId(role.id, id));
    const baseRole = (id) => base.roles.find((role) => sameId(role.id, id));

    for (const create of set.roles?.create ?? []) {
        const role = draft.roles.find((candidate) => candidate.key === create.key);
        changes.push({ type: 'role.created', role });

        if (create.permissions.length) {
            changes.push({ type: 'role.permissions', role, added: create.permissions, removed: [] });
        }
    }

    for (const id of set.roles?.delete ?? []) {
        const role = baseRole(id);
        changes.push({ type: 'role.deleted', role, members: base.people.filter((person) => person.roles.some((held) => sameId(held, id))) });
    }

    for (const update of set.roles?.update ?? []) {
        const role = draftRole(update.id);
        const before = baseRole(update.id);

        if ('name' in update) {
            changes.push({ type: 'role.renamed', role, from: before.name, to: update.name });
        }

        const fields = ['label', 'description'].filter((field) => field in update && !(field === 'label' && 'name' in update && update.label === null && ownLabel(before) === null));

        if (fields.length) {
            changes.push({ type: 'role.details', role, fields });
        }

        if ('color' in update || 'icon' in update) {
            changes.push({ type: 'role.appearance', role });
        }

        if ('permissions' in update) {
            changes.push({
                type: 'role.permissions',
                role,
                added: update.permissions.filter((name) => !before.permissions.includes(name)),
                removed: before.permissions.filter((name) => !update.permissions.includes(name)),
            });
        }
    }

    for (const change of set.people ?? []) {
        const person = draft.people.find((candidate) => sameId(candidate.id, change.id));
        const roleOf = (ref) => draft.roles.find((role) => sameId(role.id, ref) || role.key === ref) ?? baseRole(ref);

        if (change.add || change.remove) {
            changes.push({ type: 'person.roles', person, added: (change.add ?? []).map(roleOf), removed: (change.remove ?? []).map(roleOf) });
        }

        if (change.grant || change.revoke) {
            changes.push({ type: 'person.permissions', person, added: change.grant ?? [], removed: change.revoke ?? [] });
        }
    }

    return changes;
}

/**
 * How many changes are staged: each permission or role given or taken
 * counts once, everything else once per role.
 */
export function countChanges(changes) {
    return changes.reduce((count, change) => count + ('added' in change ? change.added.length + change.removed.length : 1), 0);
}
