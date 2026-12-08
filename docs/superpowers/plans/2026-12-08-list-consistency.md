# Perjadin and List Consistency

**Approved scope:** Apply audit recommendations to Perjadin first, then standardize buttons, filters and tables in other pages. Preserve functions, data, calculations and printed/exported formats.

## Steps
- [x] Add failing presentation and permission regression tests.
- [x] Replace Perjadin summary cards with a compact summary strip; reuse category totals in category headings.
- [x] Keep Detail/Edit accessible; move existing POST forms unchanged into a native Lainnya disclosure, retaining CSRF, permissions and confirmations.
- [x] Keep Excel routes/field names/scripts intact; collapse receipt options behind their own disclosure.
- [x] Introduce scoped screen-only list styles and explicit filter labels across list pages, without changing submission behavior.
- [x] Verify mobile/desktop, conditional controls, action menus, exports' markup, and LRFK colors/sticky columns. Run full suites/build.

## Verification
- PHP: 121 tests, 4704 assertions passed using isolated SQLite testing database, not the application's MySQL data.
- JavaScript: 41 tests passed.
- Browser: 1440px desktop and 390px mobile; no page-level horizontal overflow; search and funding menu verified without submitting business actions.
- PPPK/Disetarakan and new funding controls still hide/show correctly. LRFK category colors and sticky identity columns retained.
- Independent read-only review: no findings.

## Guardrails
No controller, model, route, migration, calculator, business JavaScript, PDF/print Blade, or Excel exporter changes. Existing worktree modifications belong to prior approved design work and must be retained. No live data submission during verification.
