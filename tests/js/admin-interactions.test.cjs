const assert = require('assert');
const fs = require('fs');
const vm = require('vm');

const handlers = {};
const calls = [];
const config = {
    dataset: {
        page: 'sales-transaction.index',
        url: '/admin/audit/interaction',
    },
};
const document = {
    getElementById: function () {
        return config;
    },
    querySelector: function () {
        return { content: 'csrf-token' };
    },
    addEventListener: function (name, callback) {
        handlers[name] = callback;
    },
};
const fetch = function (url, options) {
    calls.push({ url: url, options: options });
    return Promise.resolve();
};

vm.runInNewContext(fs.readFileSync('public/scripts/audit/admin-interactions.js', 'utf8'), {
    document: document,
    fetch: fetch,
    URLSearchParams: URLSearchParams,
});

const button = {
    textContent: ' Confirm Payment ',
    getAttribute: function () {
        return null;
    },
    closest: function () {
        return null;
    },
};
handlers.click({
    target: {
        closest: function () {
            return button;
        },
    },
});

assert.strictEqual(calls[0].options.body.get('action'), 'click');
assert.strictEqual(calls[0].options.body.get('label'), 'Confirm Payment');
assert.strictEqual(calls[0].options.body.get('page'), 'sales-transaction.index');
assert.strictEqual(calls[0].options.body.get('_token'), 'csrf-token');

handlers.submit({
    target: {
        id: 'payment-form',
        getAttribute: function () {
            return null;
        },
        closest: function () {
            return null;
        },
        elements: [{ name: 'password', value: 'do-not-record' }],
    },
});

assert.strictEqual(calls[1].options.body.get('action'), 'submit');
assert.strictEqual(calls[1].options.body.get('label'), 'payment-form');
assert.strictEqual(calls[1].options.body.toString().includes('do-not-record'), false);
console.log('Admin interactions record click and submit labels without form values.');
