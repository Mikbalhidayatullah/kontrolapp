import { test } from 'node:test';
import assert from 'node:assert/strict';
import { existsSync, readFileSync } from 'node:fs';
const read = (path) => {
    const url = new URL(`../../${path}`, import.meta.url);
    return existsSync(url) ? readFileSync(url, 'utf8') : '';
};

test('monthly context and saving balances have clear dedicated visual boundaries', () => {
    const template = read('resources/views/dasborapp.blade.php');
    assert.match(template, /class="dashboard-period-heading"/);
    assert.equal((template.match(/class="dashboard-balance"/g) ?? []).length, 2);
    assert.match(template, /dashboard-figures/);
});

test('dashboard-only screen styling strengthens colored panels and readable values', () => {
    const css = read('resources/css/dashboard-readability.css');
    assert.match(css, /^@media screen/);
    const palette = read('resources/css/summary-tones.css');
    assert.match(palette, /\[data-summary-tone="sky"\]/);
    assert.match(palette, /--summary-surface: #dbeafe/);
    assert.match(css, /\.dashboard-balance\[data-summary-tone\]/);
    assert.match(css, /font-size: 28px/);
    assert.match(css, /@media \(max-width: 639px\)/);
    assert.doesNotMatch(css, /data-lrfk-level|table|animation|filter:/);
    assert.match(read('resources/css/app.css'), /@import "\.\/dashboard-readability.css"/);
});
