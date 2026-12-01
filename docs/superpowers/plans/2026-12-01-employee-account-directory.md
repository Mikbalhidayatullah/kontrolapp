# Employee Account Directory

**Goal:** Search and edit existing employee bank details without exporting Excel.

**Scope:** Admin and bendahara only. Paginated directory with keyword search, dedicated edit form for bank owner, textual account number and bank. Name/NIP remain read-only. Reuse bank change audit and optimistic bank_version across directory and payment export. No schema/data import/financial changes.

- [x] Add failing tests: search/pagination, access, audited edits, stale edits, validation, unchanged identity, payment reuse.
- [x] Extract shared audited bank persistence, implement directory/edit/update controller and routes.
- [x] Add responsive directory/edit views and navigation/payment link.
- [x] Run focused/full PHP tests, JS tests, build and template compilation.

## Verification
- PHP: 77 tests, 4248 assertions passed; JavaScript: 32 tests passed.
- Production build, Blade compilation and git diff whitespace checks passed.
- No migration or changes to actual employee bank data were performed.
- Authenticated browser/mobile visual inspection remains unverified.
