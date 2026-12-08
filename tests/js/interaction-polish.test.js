import { test } from 'node:test';
import assert from 'node:assert/strict';
import { existsSync, readFileSync } from 'node:fs';

const read = (path) => {
    const url = new URL(`../../${path}`, import.meta.url);
    return existsSync(url) ? readFileSync(url, 'utf8') : '';
};

test('interaction styles stay on screen and respect reduced motion', () => {
    const css = read('resources/css/interaction-polish.css');
    assert.match(css, /^@media screen/);
    assert.match(css, /prefers-reduced-motion: reduce/);
    assert.match(css, /@media \(hover: hover\)/);
    assert.match(css, /prefers-reduced-motion: no-preference/);
    assert.match(css, /:not\(:disabled\)/);
    assert.match(css, /:not\(\.absolute\)/);
    assert.match(read('resources/css/app.css'), /@import "\.\/interaction-polish.css"/);
});

test('dialogs retain native open state and animate discrete close without changing handlers', () => {
    const css = read('resources/css/interaction-polish.css');
    assert.match(css, /dialog\[open\]/);
    assert.match(css, /display 180ms allow-discrete/);
    assert.match(css, /overlay 180ms allow-discrete/);
    assert.match(css, /@starting-style/);
    assert.match(css, /100dvh - 32px/);
    assert.match(css, /margin: auto/);
    assert.match(css, /data-validation-summary-modal/);
});

test('neutral hover rules exclude filled white-text actions and active tabs', () => {
    const css = read('resources/css/interaction-polish.css');
    assert.match(css, /\[class\*="border-slate-"\]:not\(\.absolute\):not\(\.text-white\):hover/);
});

test('page feedback does not transform content ancestors or animate large tables', () => {
    const css = read('resources/css/interaction-polish.css');
    assert.match(css, /@view-transition/);
    assert.match(css, /navigation: auto/);
    const entrance = css.match(/@keyframes workspace-content-enter\s*\{([\s\S]*?)\n    \}/)?.[1] ?? '';
    assert.match(entrance, /opacity/);
    assert.doesNotMatch(entrance, /transform|translate|scale/);
    assert.doesNotMatch(css, /tbody|data-lrfk-level|will-change|backdrop-filter/);
});
