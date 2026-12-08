import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';

const read = (path) => readFileSync(new URL(`../../${path}`, import.meta.url), 'utf8');
const css = read('resources/css/app.css');

test('workspace visual rules are scoped to the app shell and screen media', () => {
    assert.match(read('resources/views/components/layout.blade.php'), /class="app-shell /);
    assert.match(css, /@media screen\s*\{/);
    assert.match(css, /\.app-shell \[data-page-content\]/);
    assert.match(css, /--radius-3xl:\s*0\.5rem/);
    assert.match(css, /\.app-shell main \.grid > \*\s*\{\s*min-width: 0;/);
    assert.match(css, /p:is\(\.text-2xl, \.text-3xl\)[^{]*\{[^}]*overflow-wrap: anywhere/s);
});

test('login styling stays restrained without changing its submission or fields', () => {
    const login = read('resources/views/app.blade.php');
    assert.doesNotMatch(login, /gradient|radial|shadow-xl/);
    assert.match(login, /route\('login.store'\)/);
    for (const name of ['email', 'password', 'remember']) assert.ok(login.includes(`name="${name}"`));
    assert.match(login, /@csrf/);
});

test('common header and brand omit decorative gradients and retain navigation hooks', () => {
    const header = read('resources/views/components/header.blade.php');
    const navbar = read('resources/views/components/navbar.blade.php');
    assert.doesNotMatch(header, /gradient|radial|text-4xl/);
    assert.match(header, /class="workspace-header"/);
    assert.match(navbar, /data-app-navbar/);
    assert.match(navbar, /data-nav-indicator/);
    assert.match(navbar, /data-mobile-nav-toggle/);
    assert.match(navbar, /class="workspace-brand-mark"/);
});

test('custom select layout excludes hidden controls and dark panels keep contrasting backgrounds', () => {
    assert.match(css, /select:not\(\[multiple\]\):not\(\[size\]\):not\(\.hidden\):not\(\[hidden\]\)/);
    assert.match(css, /\[class\*="bg-gradient-"\]\.text-white\s*\{[^}]*background-color: #26323d/s);
});

test('dashboard remains an operational summary without a decorative hero', () => {
    const dashboard = read('resources/views/dasborapp.blade.php');
    assert.match(dashboard, /class="dashboard-overview /);
    assert.doesNotMatch(dashboard, /bg-gradient|backdrop-blur|text-4xl|tracking-\[0\.22em\]/);
    for (const name of ['tableOneTotals', 'tableTwo', 'tableThree', 'tableTwoOne', 'tableTwoTwo', 'savingEntries', 'latestEntries', 'summaryCards']) {
        assert.ok(dashboard.includes(`$${name}`), `${name} must remain visible`);
    }
});
