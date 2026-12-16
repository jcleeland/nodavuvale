const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const path = require('node:path');

const context = {
    window: { usersData: [] },
    document: { addEventListener() {} },
    console,
    Date,
    Number,
};
vm.createContext(context);
vm.runInContext(
    fs.readFileSync(path.join(__dirname, '..', 'views', 'admin', 'js', 'index.js'), 'utf8'),
    context
);

const users = [
    {
        id: 1,
        first_name: 'Zara',
        last_name: 'Approved',
        email: 'zara@example.test',
        relative_name: 'Laisa Example',
        relationship: 'Cousin',
        role: 'member',
        approved: 1,
        registration_date: '2026-01-10 09:00:00',
        last_login: '2026-12-10 10:00:00',
    },
    {
        id: 2,
        first_name: 'Ana',
        last_name: 'Pending',
        email: 'ana@example.test',
        relative_name: 'Samu Example',
        relationship: 'Grandchild',
        role: 'unconfirmed',
        approved: 0,
        registration_date: '2026-12-15 09:00:00',
        last_login: null,
    },
];

assert.equal(context.administrationUserMatches(users[0], 'laisa'), true, 'Search includes the named relative.');
assert.equal(context.administrationUserMatches(users[1], 'grandchild'), true, 'Search includes the relationship.');
assert.equal(context.administrationUserMatches(users[1], 'pending'), true, 'Search includes approval status.');
assert.equal(context.administrationUserMatches(users[0], 'missing'), false, 'Non-matching users are excluded.');

assert.deepEqual(
    users.slice().sort((a, b) => context.compareAdministrationUsers(a, b, 'name_asc')).map(user => user.id),
    [2, 1],
    'Name order sorts A–Z.'
);
assert.deepEqual(
    users.slice().sort((a, b) => context.compareAdministrationUsers(a, b, 'registration_newest')).map(user => user.id),
    [2, 1],
    'Registration order sorts newest first.'
);
assert.deepEqual(
    users.slice().sort((a, b) => context.compareAdministrationUsers(a, b, 'pending_first')).map(user => user.id),
    [2, 1],
    'Approval order puts pending users first.'
);
assert.deepEqual(
    users.slice().sort((a, b) => context.compareAdministrationUsers(a, b, 'last_login_recent')).map(user => user.id),
    [1, 2],
    'Last-login order puts users who have logged in most recently first.'
);

console.log('User administration control tests passed.');
