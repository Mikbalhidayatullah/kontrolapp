import { test } from 'node:test';
import assert from 'node:assert/strict';
import { existsSync, readFileSync } from 'node:fs';
const read = (path) => {
    const url = new URL(`../../${path}`, import.meta.url);
    return existsSync(url) ? readFileSync(url, 'utf8') : '';
};

test('screen tables have colored headers and clear total rows', () => {
    const css = read('resources/css/table-polish.css');
    assert.match(css, /^@media screen/);
    assert.match(css, /--workspace-table-header: #dbeafe/);
    assert.match(css, /--workspace-table-ink: #1e3a8a/);
    assert.match(css, /> tfoot/);
    assert.match(read('resources/css/app.css'), /@import "\.\/table-polish.css"/);
});

test('striping and hover exclude LRFK category rows and document previews', () => {
    const css = read('resources/css/table-polish.css');
    assert.match(css, /table:not\(\.lrfk-table\):not\(dialog table\)/);
    assert.match(css, /nth-child\(even\)/);
    assert.match(css, /:focus-within/);
    assert.match(css, /@media \(hover: hover\)/);
    assert.doesNotMatch(css, /data-lrfk-level|animation|transform|translate/);
});
