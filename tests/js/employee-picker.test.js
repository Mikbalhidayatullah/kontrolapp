import { test } from 'node:test';
import assert from 'node:assert/strict';
import { collectRecipientPayload, clearEmployeeIdentity } from '../../resources/js/employee-picker.js';

test('recipient payload preserves leading zeros and excludes unrelated fields', () => {
    const result = collectRecipientPayload(new Map([
        ['_token', 'secret'], ['confirmed', '1'],
        ['recipients[12][nip]', '199001012020011001'],
        ['recipients[12][bank_account_number]', '0012345678'],
        ['recipients[13][bank_account_number]', '0001234567'],
    ]));
    assert.deepEqual(result, { 12: { nip: '199001012020011001', bank_account_number: '0012345678' }, 13: { bank_account_number: '0001234567' } });
});

test('recipient payload carries all rows in a form exceeding PHP input limits', () => {
    const fields = new Map();
    for (let i = 1; i <= 300; i++) {
        for (const key of ['nip', 'bank_account_name', 'bank_account_number', 'bank_name', 'bank_version']) fields.set(`recipients[${i}][${key}]`, '01234');
    }
    const result = collectRecipientPayload(fields);
    assert.equal(Object.keys(result).length, 300);
    assert.equal(result[300].bank_account_number, '01234');
});

test('changing NIP clears every bank detail from the previously selected person', () => {
    const fields = Object.fromEntries(['id', 'bank_version', 'bank_account_name', 'bank_account_number', 'bank_name'].map((key) => [key, { value: 'previous' }]));
    const consent = { checked: true };
    clearEmployeeIdentity((key) => fields[key], consent);
    assert.equal(fields.id.value, '');
    assert.equal(fields.bank_version.value, 0);
    assert.equal(fields.bank_account_name.value, '');
    assert.equal(fields.bank_account_number.value, '');
    assert.equal(fields.bank_name.value, '');
    assert.equal(consent.checked, false);
});
