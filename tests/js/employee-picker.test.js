import { test } from 'node:test';
import assert from 'node:assert/strict';
import { collectRecipientPayload, clearEmployeeIdentity, initializeEmployeePickers, applyEmployeeStatus } from '../../resources/js/employee-picker.js';

test('selecting a saved employee fills known status and notifies grade controls only on change', () => {
    const events=[];
    const input={value:'PNS',dispatchEvent:event=>events.push(event.type)};
    applyEmployeeStatus({employee_status:'PPPK'},input);
    assert.equal(input.value,'PPPK');
    assert.deepEqual(events,['change']);
    applyEmployeeStatus({employee_status:'PPPK'},input);
    applyEmployeeStatus({employee_status:null},input);
    applyEmployeeStatus({employee_status:'INVALID'},input);
    assert.equal(input.value,'PPPK');
    assert.deepEqual(events,['change']);
    applyEmployeeStatus({employee_status:'PNS'},null);
});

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

function nipPicker() {
    const handlers = {};
    const fields = Object.fromEntries(['id', 'nip', 'bank_version', 'bank_account_name', 'bank_account_number', 'bank_name'].map((key) => [key, { value: 'stored', addEventListener: (event, fn) => { handlers[event] = fn; } }]));
    fields.nip.value = '199001012020011001';
    const consent = { checked: true };
    const selected = { textContent: 'Pegawai tersimpan' };
    const picker = {
        querySelector(selector) {
            if (selector === '[data-employee-search]') return { addEventListener() {}, setAttribute() {} };
            if (selector === '[data-employee-results]') return { hidden: true };
            if (selector === '[data-employee-selected]') return selected;
            if (selector === '[data-employee-consent]') return consent;
            return fields[selector.match(/="([a-z_]+)"/)[1]];
        },
        addEventListener() {},
    };
    initializeEmployeePickers({ querySelectorAll: (selector) => selector === '[data-employee-picker]' ? [picker] : [], addEventListener() {} });
    return { fields, consent, selected, input(value) { fields.nip.value = value; handlers.input(); } };
}

test('adding ordinary or pasted spaces to the same NIP preserves selected bank details', () => {
    const state = nipPicker();
    for (const value of ['19900101 202001 1 001', '19900101\u00a0202001\u200b1\ufeff001', '19900101\u00852020011001']) {
        state.input(value);
        assert.equal(state.fields.bank_account_number.value, 'stored');
        assert.equal(state.fields.id.value, 'stored');
        assert.equal(state.consent.checked, true);
        assert.equal(state.selected.textContent, 'Pegawai tersimpan');
    }
});

test('changing actual NIP digits still clears the previous identity and bank details', () => {
    const state = nipPicker();
    state.input('19910101 202001 1 002');
    assert.equal(state.fields.id.value, '');
    assert.equal(state.fields.bank_account_number.value, '');
    assert.equal(state.consent.checked, false);
});
