# Identity Corrections And Optional Missing Bank Details

Allow admin/bendahara to correct employee master name and unique 18-digit textual NIP, preserving old Perjadin snapshots and stable employee ID. Include identity corrections in existing audit/version checks. Reject duplicate NIP including archived accounts.

Payment export may leave bank owner/account/bank blank only when no bank details are stored and all three bank fields are left blank. Do not create/link employees for skipped recipients. Preserve executor name, totals and all other export cells. Partial manual bank details still require complete valid identity and bank information. Stored bank details remain prefilled and cannot silently be skipped; archived identities remain blocked. Recheck missing-account eligibility under transaction locks before export.

- [x] Failing tests for identity corrections/uniqueness/history and blank/partial/stored-account exports.
- [x] Implement identity form/update/audit and optional-bank validation/export without changing financial calculations.
- [x] Full tests, build, compilation and review. No new schema migration required.

## Verification
- Independent review found three edge cases: archive-only name matches, payload identities suppressing a stored name match, and mixed blank/filled rows with cleared posted NIP. Regression tests failed before fixes; all now pass. All identities are checked before any bank writes, using stored IDs/NIPs plus unique archive-aware name candidates.
- PHP: 99 tests / 4442 assertions passed; JavaScript: 32 tests passed. Production build, Blade compilation, and git diff whitespace checks passed.
- XLSX tests read actual exported worksheet XML: missing bank cells Q/R/S are empty while recipient rows/names/amounts remain, and skipped rows create no employees or audit records.
- No actual employee identities or financial data were modified during verification. Authenticated browser visual inspection remains unverified.
