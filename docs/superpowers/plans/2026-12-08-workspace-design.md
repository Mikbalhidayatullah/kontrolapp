# Workspace Design Cleanup

**Approved scope:** Make the existing website visually cleaner. Keep the dark navbar and all functions, permissions, forms, exports, amounts and stored data unchanged.

## Audit
- Perjadin desktop/mobile: oversized gradient header, strongly rounded/shadowed boxes and repeated decorative panels push data down.
- Dashboard desktop: marketing-scale introduction, nested translucent cards and gradients compete with financial summaries.
- Add Perjadin desktop: repeated rounded containers and oversized heading bands obscure the form hierarchy.
- Navigation and form behavior are retained; accessibility contrast/focus will be checked, not claimed fully compliant.

## Implementation
- [x] Add visual-contract tests before changing templates.
- [x] Simplify shared header, brand, typography, radius, forms and tables using screen-only shell rules.
- [x] Flatten the dashboard introduction while retaining every existing data expression and action.
- [x] Verify desktop/mobile forms, menu/dropdown motion, Perjadin table and LRFK sticky columns.
- [x] Run PHP/JS suites and production build; keep local preview available.

## Boundaries
Only CSS, shared Blade components, dashboard markup and visual tests change. No controller, route, model, migration, export service or business JavaScript changes. Do not modify the pre-existing untracked `~/` folder. No database mutation is needed for this work.

## Verification
- 119 PHP tests, 4678 assertions passed on isolated SQLite; 39 JS tests passed; production build passed.
- Compared all 29 Dashboard number-formatting expressions against HEAD: unchanged.
- Desktop 1440px and mobile 390px visual checks: Dashboard, populated Perjadin, Add Perjadin, LRFK and user-help panel. No page-level horizontal overflow; large LRFK amounts fit their panels.
- Native browser checks confirmed PPPK grade letter hidden, Disetarakan grade group hidden, new funding mode hides existing funding select. No form submitted.
- LRFK retains 582 rows, original five category colors, sticky header and cumulative frozen-column offsets after scrolling.
- Review identified hidden-select specificity and dark-panel contrast risks; fixed and verified computed styles in browser.
- Local preview server remains on http://127.0.0.1:8123; browser viewport override reset and populated Perjadin page left open.
