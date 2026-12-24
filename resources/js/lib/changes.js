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

/**
 * Put the staged changes on top of a newer snapshot, after someone else
 * changed access meanwhile. Each change is replayed as a difference:
 * permissions and roles given or taken, names, labels, colours and icons
 * changed, roles created or deleted. Changes to roles or people that no
 * longer exist are dropped, and so are permissions that no longer exist.
 *
 * @param {object} base The snapshot the changes were staged on.
 * @param {object} draft The staged snapshot.
 * @param {object} fresh The newer snapshot.
 * @returns {object} A draft based on the newer snapshot.
 */
export function rebase(base, draft, fresh) {
    const result = JSON.parse(JSON.stringify(fresh));
    const exists = new Set(fresh.permissions.map((permission) => permission.name));
    const find = (list, id) => list.find((item) => sameId(item.id, id));
    const deleted = base.roles.filter((role) => !find(draft.roles, role.id)).map((role) => String(role.id));
    const apply = (list, added, removed) => [...new Set([...list.filter((item) => !removed.includes(item)), ...added])];
    const difference = (now, before) => [now.filter((item) => !before.includes(item)), before.filter((item) => !now.includes(item))];

    for (const role of draft.roles) {
        if (isNewRole(role)) {
            result.roles.push({ ...JSON.parse(JSON.stringify(role)), permissions: role.permissions.filter((name) => exists.has(name)), members: [] });
            continue;
        }

        const before = find(base.roles, role.id);
        const target = find(result.roles, role.id);

        if (!before || !target) {
            continue;
        }

        for (const field of ['name', 'label', 'description', 'color', 'icon']) {
            if (role[field] !== before[field]) {
                target[field] = role[field];
            }
        }

        if (target.kind !== 'super') {
            const [added, removed] = difference(role.permissions, before.permissions);
            target.permissions = apply(target.permissions, added, removed).filter((name) => exists.has(name));
        }
    }

    result.roles = result.roles.filter((role) => !deleted.includes(String(role.id)));

    const known = (id) => result.roles.some((role) => sameId(role.id, id));

    for (const person of draft.people) {
        const before = find(base.people, person.id) ?? { roles: [], permissions: [] };
        let target = find(result.people, person.id);
        const [addedRoles, removedRoles] = difference(person.roles.map(String), before.roles.map(String));
        const [granted, revoked] = difference(person.permissions ?? [], before.permissions ?? []);

        if (!addedRoles.length && !removedRoles.length && !granted.length && !revoked.length) {
            continue;
        }

        if (!target) {
            target = { ...JSON.parse(JSON.stringify(person)), roles: [], permissions: [] };
            result.people.push(target);
        }

        const roleId = (id) => result.roles.find((role) => String(role.id) === id)?.id ?? id;

        target.roles = apply(target.roles.map(String), addedRoles, removedRoles).filter(known).map(roleId);
        target.permissions = apply(target.permissions ?? [], granted, revoked).filter((name) => exists.has(name));
    }

    for (const person of result.people) {
        person.roles = person.roles.filter(known);
    }

    return result;
}
