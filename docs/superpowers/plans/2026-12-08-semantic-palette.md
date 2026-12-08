# Semantic Palette Implementation Plan

**Goal:** Apply the approved neutral/semantic palette to screen UI only.
**Architecture:** Shared scoped CSS color tokens, neutral download actions, existing status classes retained. No JavaScript or business logic changes.
**Tech Stack:** Laravel Blade, Tailwind CSS, Vite, Node test runner.
**Spec:** User-approved mapping: neutral surfaces/text/download; blue primary actions/selection; green completed; amber pending; red errors/delete. Dark navbar and LRFK category colors unchanged.

## Steps
- [x] Add regression checks for screen scope, neutral tokens, action/status colors, and download styling; observe failure.
- [x] Add shared palette and neutralize existing hard-coded workspace colors. Preserve navbar and LRFK row rules.
- [x] Verify computed colors at desktop/mobile, status labels, download menus, forms, and LRFK rows. Run JS/PHP suites and production build.

## Results
- 44 JavaScript tests passed; 121 PHP tests / 4704 assertions passed on isolated SQLite testing database.
- Production build passed. Business JavaScript asset remains app-DTzdF52A.js.
- Browser checks at 1440px and 390px: neutral background/text/download; blue primary and selected cost-group panels; green complete and amber pending labels; no mobile overflow on sampled lists.
- LRFK category row background/text values matched existing colors. Detail-row slate ink retained as well.
- SHA256 aggregate of app/, routes/, and resources/views/ before/after: identical (852AE20299701AE7B31DF303EF29B8A7F29BC964D81FFBACA303D57070EF847E).
- Review fixes: preserve LRFK detail ink; exclude checked cost groups from neutral reference styling and give them an explicit blue selected state. Regression tests observed RED then GREEN.
- Review observations about global font/radius and navbar rail concern pre-existing approved changes, not this palette task; left untouched.

## Guardrails
No changes to data, calculations, routes, permissions, business scripts, print/PDF templates, or Excel exporters. Keep existing worktree changes. No live data submissions.
