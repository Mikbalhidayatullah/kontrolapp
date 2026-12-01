# Employee Bank Accounts Implementation Plan

**Goal:** Reuse employee identity and a single bank account, confirm payment recipients before export, and safely import the supplied workbook.

**Approved scope:** NIP beside executor name in Add/Edit Perjadin; searchable saved employees; separate bank owner name; confirmation before payment Excel; three bank columns before signature. Skip all 32 imprecise NIP rows entirely. Never automatically link spelling variants. Existing financial calculations and paid/printed workflow stay unchanged.

**Architecture:** Additive employee master with unique textual NIP and textual account, bank change audit, nullable employee linkage and textual NIP on Perjadin. Role-limited identity search excludes bank data. Payment confirmation uses expiring session snapshot and optimistic account versions. Import runs explicitly, skips numeric NIPs, does not overwrite existing records or auto-link entries.

## Tasks
- [x] Tests first: safe import, identity matching, confirmation requirements, permissions, stale exports/accounts, text account export.
- [x] Employee schema/model/service/import command and identity search.
- [x] Integrate NIP and explicit employee selection into Add/Edit, detail and receipt defaults.
- [x] Payment confirmation with complete server validation, audit and Excel bank columns.
- [x] Run focused/full PHP and JS tests, build, template compilation; migrate/import local MySQL only.

## Review Focus
- Different spellings and duplicate names must never silently identify a person.
- Leading account zeros must survive XLSX import, database, validation and export.
- A concurrent payment/account edit must invalidate confirmation rather than export stale data.
- Validation failures must not save partial accounts, links or financial changes.
- Verifikator can select identity but cannot read/write bank details or export payments.

## Decisions
- NIP remains optional for old/non-ASN Perjadin; bank export requires a valid NIP to establish identity.
- Imported names are initial bank owner suggestions, still explicitly confirmed on export.
- No personal workbook data is committed to git; the source remains outside the repository.
- Execute in the current shared workspace; no commits or deployment requested.

## Review And Local Verification
- Independent review found unsafe numeric account formatting, retained bank fields on NIP changes, malformed old-input rendering, noncanonical recipient keys and dotted token lookup. Covered with regression tests and fixed.
- Fixed date-only payment-group lookup encountered during the add/edit integration test; no calculations changed.
- Local MySQL migration applied; source import: 859 new, 32 skipped. Read-back comparison: 859 checked, zero mismatches, all seven existing Perjadin entries still unlinked.
- Repeated import dry-run: zero new, 859 already present, 32 skipped.
- Browser access reached login only; authenticated desktop/mobile visual verification is not complete.
- Final suite: 72 PHP tests / 4190 assertions and 32 JavaScript tests passed. Production build and Blade compilation passed.
- Independent openpyxl read-back of synthetic exported XLSX: 20 columns, bank owner/account/bank in Q/R/S before signature T, account remains textual with leading zeros, no overlapping merged ranges.

## Hosting
Back up the database, upload code and the complete newly-built public/build folder, then run `php artisan migrate --force`.
Place the source XLSX in a private location outside the public web root, then run `php artisan perjadin:import-rekening /private/path/daftar-rekening.xlsx --dry-run` and the same command without `--dry-run` after checking counts. Never commit the workbook or put it in public/build. Existing records are not overwritten; Perjadin links require operator confirmation.
