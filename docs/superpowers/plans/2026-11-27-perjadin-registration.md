# Registrasi SPJ Perjadin Implementation Plan

**Goal:** Record independent original-document submissions, returned incomplete files, revisions, and handover to treasurer, with printable evidence for each inspection.

**Architecture:** Separate registrations, annual locked counters, and immutable JSON revision snapshots. Authenticated access for every role. Completeness and handover rules enforced on the server. No dependency on Perjadin entries or financial calculations.

**Tech Stack:** Existing Laravel, MySQL, Blade and Tailwind. PHPUnit uses isolated SQLite only for tests.

**Approved Design:** Annual number NNN/YYYY persists through corrections. Checklist states present/missing/not applicable. Missing documents require notes and generate return evidence. Complete submissions generate receipt evidence. Receiver chosen from active accounts; input actor always authenticated. Print each saved revision with historical names. No deletion. Handed-over registrations cannot be edited silently.

## Tasks
- [x] Add tests for access, numbering, completeness, revision history, print snapshots and handover guards.
- [x] Implement additive schema, model, transactional service and controller.
- [x] Implement list/search/status filter, form, detail/history, print, navbar link.
- [x] Run focused/full tests, frontend tests, build and template compilation; migrate local database only.

## Verification
- PHP: 57 tests, 4096 assertions passed; JavaScript: 29 tests passed.
- Production assets built and Blade templates compiled successfully.
- Additive migration applied to local MySQL only.
- Browser inspection reached login; authenticated visual inspection and physical printing remain unverified.
