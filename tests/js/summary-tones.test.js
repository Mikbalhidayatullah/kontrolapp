import { test } from 'node:test';
import assert from 'node:assert/strict';
import { existsSync, readFileSync } from 'node:fs';

const read = (path) => {
    const url = new URL(`../../${path}`, import.meta.url);
    return existsSync(url) ? readFileSync(url, 'utf8') : '';
};

test('Perjadin metrics have four explicit distinct visual tones', () => {
    const template = read('resources/views/perjadin.blade.php');
    const tones = [...template.matchAll(/data-summary-tone="([a-z]+)"/g)].map(m => m[1]);
    assert.equal(tones.length, 4);
    assert.equal(new Set(tones).size, 4);
});

test('summary tones are shared screen-only styles without recoloring LRFK rows', () => {
    const css = read('resources/css/summary-tones.css');
    assert.match(css, /^@media screen/);
    for (const tone of ['info', 'finance', 'success', 'history', 'expense', 'source', 'context']) {
        assert.ok(css.includes(`[data-summary-tone="${tone}"]`));
    }
    assert.match(css, /background-color: var\(--summary-surface,/);
    assert.match(css, /border-left: 3px solid var\(--summary-accent,/);
    assert.doesNotMatch(css, /data-lrfk-level|tbody|nth-child/);
});

test('existing list summary panels opt into the shared visual tones', () => {
    for (const file of ['lrfk', 'tax-entries', 'perjadin-payments', 'saving-allocations']) {
        const markers = read(`resources/views/${file}/index.blade.php`).match(/data-summary-tone=/g) ?? [];
        assert.ok(markers.length >= 4, file);
    }
    assert.ok((read('resources/views/lembar-kontrol.blade.php').match(/data-summary-tone=/g) ?? []).length >= 5);
    assert.match(read('resources/views/dasborapp.blade.php'), /data-summary-tone=/);
});

test('shared add/edit Perjadin form has five distinct section heading tones', () => {
    const template = read('resources/views/add-perjadin.blade.php');
    const tones = [...template.matchAll(/data-summary-tone="([a-z]+)"/g)].map(m => m[1]);
    assert.equal(tones.length, 5);
    assert.equal(new Set(tones).size, 5);
    assert.match(template, /\$isEdit \? route\('perjadin.update'/);
    assert.match(read('resources/css/summary-tones.css'), /\[data-form-heading\]/);
});

test('form heading treatment is reused across all create/edit modules', () => {
    const files = ['add-perjadin.blade.php', 'add-data-kontrol.blade.php', 'tax-entries/form.blade.php',
        'lrfk/form.blade.php', 'saving-allocations/form.blade.php', 'saving-allocations/reduction-form.blade.php',
        'local-transport-sbus/form.blade.php', 'users/create.blade.php', 'users/edit.blade.php',
        'perjadin-employees/create.blade.php', 'perjadin-employees/edit.blade.php', 'perjadin-registrations/form.blade.php'];
    for (const file of files) assert.match(read(`resources/views/${file}`), /data-form-heading|<x-ui\.form-heading/, file);
});

test('shared form style never overrides visibility or input state', () => {
    const css = read('resources/css/summary-tones.css');
    assert.match(css, /\[data-form-heading\] \.h-10\.w-10/);
    assert.doesNotMatch(css, /display:|visibility:|pointer-events:|\[hidden\]/);
});
