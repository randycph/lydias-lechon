const fs = require('fs');
const vm = require('vm');
const assert = require('assert');
let clickHandler;
let captured;
const config = { dataset: { report: 'admin.report.sales', url: '/admin/audit/report-action' } };
const document = {
    getElementById: () => config,
    querySelector: () => ({ content: 'csrf-token' }),
    addEventListener: (type, callback) => { clickHandler = callback; },
};
const fetch = (url, options) => {
    captured = { url, options };
    return Promise.resolve();
};
vm.runInNewContext(fs.readFileSync('public/scripts/audit/report-actions.js', 'utf8'), {
    document,
    fetch,
    URLSearchParams,
});
clickHandler({ target: { closest: () => ({ classList: { contains: value => value === 'buttons-excel' } }) } });
assert.strictEqual(captured.url, '/admin/audit/report-action');
assert.strictEqual(captured.options.body.get('report'), 'admin.report.sales');
assert.strictEqual(captured.options.body.get('action'), 'excel');
assert.strictEqual(captured.options.body.get('_token'), 'csrf-token');
console.log('Report Excel button click sends the expected audit request.');
