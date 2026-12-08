import { test } from 'node:test';
import assert from 'node:assert/strict';
import { existsSync, readFileSync } from 'node:fs';

const read = (path) => {
    const url = new URL(`../../${path}`, import.meta.url);
    return existsSync(url) ? readFileSync(url, 'utf8') : '';
};

test('semantic palette is screen-only, scoped outside navigation, and uses neutral surfaces', () => {
    const css = read('resources/css/semantic-palette.css');
    assert.match(css, /^@media screen\s*\{/);
    assert.match(css, /--workspace-background:\s*#f7f7f7/);
    assert.match(css, /--workspace-ink:\s*#262626/);
    assert.match(css, /--workspace-muted:\s*#595959/);
    assert.match(css, /--color-slate-500:\s*#737373/);
    assert.doesNotMatch(css, /--lrfk-|data-lrfk-level|\bnav\b/);
    assert.match(read('resources/css/app.css'), /@import "\.\/semantic-palette.css"/);
});

test('commands and downloads have distinct colors from completed and pending status', () => {
    const css = read('resources/css/semantic-palette.css');
    for (const color of ['#1d4ed8', '#166534', '#92400e', '#b91c1c']) {
        assert.ok(css.includes(color));
    }
    assert.match(css, /form\[action\*="\/export\/"\]/);
    assert.match(css, /form\[action\*="\/halaman-bayar\/konfirmasi"\]/);
    assert.match(css, /\.perjadin-export-summary/);
    assert.match(css, /--workspace-download-background:\s*#fff/);
    assert.match(css, /--workspace-download-ink:\s*#166534/);
    assert.match(css, /--workspace-download-border:\s*#15803d/);
    assert.match(css, /background-color: var\(--workspace-download-hover\)/);
    assert.match(css, /:is\(input\[type="checkbox"\], input\[type="radio"\]\)/);
});

test('neutral reference panels exclude selected cost groups and LRFK detail ink is preserved', () => {
    const css = read('resources/css/semantic-palette.css');
    assert.match(css, /:not\(\[data-group\]\)\[class\*="bg-sky-50"\]/);
    assert.match(css, /\[data-group\]:has\(\[data-group-toggle\]:checked\)/);
    assert.match(css, /\.lrfk-table tbody\s*\{\s*--color-slate-700:\s*oklch\(37\.2% 0\.044 257\.287\)/);
});
