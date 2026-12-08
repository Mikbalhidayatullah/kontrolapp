import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';

const read = (path) => readFileSync(new URL(`../../${path}`, import.meta.url), 'utf8');

test('Perjadin reuses summaries and keeps row dates and money on one line', () => {
    const template = read('resources/views/perjadin.blade.php');
    assert.match(template, /data-list-summary/);
    assert.match(template, /data-row-actions/);
    assert.match(template, /data-receipt-export/);
    assert.match(template, /perjadin-table/);
    assert.doesNotMatch(template, /<section class="grid gap-4 lg:grid-cols-3">/);
    assert.match(template, /complete_count/);
});

test('shared list controls are screen-only and do not force hidden elements to display', () => {
    const css = read('resources/css/list-workspace.css');
    assert.match(css, /@media screen/);
    assert.match(css, /\.workspace-filter/);
    assert.match(css, /:not\(\.hidden\):not\(\[hidden\]\)/);
    assert.match(css, /\.workspace-money/);
    assert.match(css, /prefers-reduced-motion/);
});

test('content boundaries use a subtle divider without enclosing sections in cards', () => {
    const css = read('resources/css/list-workspace.css');
    assert.match(css, /--workspace-section-divider: 1px solid var\(--workspace-border\)/);
    assert.match(css, /\.perjadin-category \+ \.perjadin-category/);
    assert.match(css, /\.perjadin-toolbar/);
    assert.match(read('resources/css/app.css'), /border-top: var\(--workspace-section-divider, 0\)/);
});

test('Perjadin custom summaries and toolbar share the common panel treatment', () => {
    const css = read('resources/css/list-workspace.css');
    const summary = css.match(/\.perjadin-summary > div\s*\{([^}]+)\}/)?.[1] ?? '';
    assert.match(summary, /background: #fff/);
    assert.match(summary, /border: 1px solid var\(--workspace-border\)/);
    assert.match(summary, /border-radius: 8px/);
    assert.match(css, /\.perjadin-toolbar\s*\{[^}]*background: #fff/);
});

test('base list sizing does not override shared hover and press transitions', () => {
    const css = read('resources/css/list-workspace.css');
    const sizingRule = css.slice(0, css.indexOf('}'));
    assert.doesNotMatch(sizingRule, /transition:/);
});
