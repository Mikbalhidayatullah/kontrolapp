# Payment Bank Template Implementation Plan

**Goal:** Replace the visible payment download with the approved BG bank-transfer layout while retaining the legacy exporter.

**Architecture:** Preserve sanitized template XML styles, dimensions and drawing from the supplied BG sheet. A new PHP exporter fills dynamic ordinary/clearing rows and live subtotal formulas. Existing bank confirmation security remains authoritative; export-only options never change Perjadin totals or employee bank identities.

**Tech Stack:** Laravel 13, PHP DOM/ZipArchive, Blade, existing form-data JSON transport.

**Spec:** User-approved design in this chat: nine BG columns; bank owner name; editable LRFK account code; per-row clearing; manual bank deduction default 0; net = gross - deduction; ordinary subtotal, clearing subtotal and grand total; old template retained off UI.

## Constraints
- Do not change data or financial calculations in Perjadin/LRFK.
- Do not embed sample recipients or their account numbers in template assets.
- Existing identity, expiration, fingerprint and optimistic bank-version checks stay intact.
- Preserve the existing legacy exporter unchanged. No database migration required.
- Follow reference widths, fonts, logo, borders and signature layout; row count adapts to selected recipients.

## Tasks
- [x] Add failing exporter and HTTP tests for nine columns, zero/default fee, manual override, clearing, sums, leading zeros, formula injection and invalid fees.
- [x] Extract sanitized reusable BG styles, worksheet geometry and drawing assets; retain only authorized header/signature literals, no sample recipient data.
- [x] Implement `PerjadinBankTransferExcelExporter::export(Collection $groups, array $options = []): string` with cached live formulas, dynamic print area and one-page-wide portrait printing.
- [x] Extend confirmation inputs and validation; preload linked LRFK account code and keep export fields separate from bank consistency signatures.
- [x] Switch visible export to new exporter and adjust existing output-specific tests, retaining all security tests.
- [x] Run PHP/JS suites, production build, saved-XLSX structural and visual checks; review changes and document outcomes.

## Review Focus
- Deduction negative, noninteger, or greater than gross: reject before bank saves.
- Same person on different trips may have different clearing/fees/code without identity conflict.
- Missing LRFK stays blank/manual, never guesses a matching account.
- Zero ordinary or zero clearing entries still produces valid noncircular totals.
- Text beginning with `=` stays literal text; account leading zeros survive.

## Execution Notes
- Implement inline in the shared workspace, preserving pre-existing untracked seed files. No commit or deployment requested.
- Follow-up requested by user: autofit the bank column, wrap very long bank names, increase text row height, use normal margins (left/right 0.7 in, top/bottom 0.75 in), retaining A4 portrait.
- Reviewer found the theme content-type override missing; added it and a regression assertion.
- Verified a synthetic generated workbook via Excel COM read-only open and native PDF print export. Artifact renderer was unavailable in this runtime; native Excel was used instead.
- Final verification: 119 PHP tests / 4678 assertions; 34 JS tests; Vite production build and Blade compilation passed. Native Excel opened the file, confirmed BPD MALUKU text, correct total 6497100, portrait orientation, 50.4-point left/right margins. Inspected rendered PDF page; bank text and normal margins are visible. Legacy exporter has no changes.
