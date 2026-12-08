# NIP Whitespace Normalization

Accept grouped NIP input in employee create/edit, Perjadin identity fields and payment confirmation (including JSON form payload). Remove only whitespace/pasted spacing characters before server validation, uniqueness checks and persistence. Preserve rejection of letters, punctuation, malformed arrays and non-18-digit results. Do not change bank-account parsing or source-workbook import rules.

Native NIP fields must not use an 18-character limit or digit-only pattern that rejects spaces before submit; use a 64-character input limit and authoritative server validation. Formatting-only changes must not reset selected employee/bank data; changes to actual digits must still clear it.

- [x] Reproduced rejection in four PHP paths/native input HTML and JavaScript formatting reset.
- [x] Shared normalization, pre-validation handling, updated NIP fields and semantic frontend identity comparison.
- [x] Full PHP/JS suites, production build, template compilation and final review.

## Verification
- PHP: 104 tests / 4480 assertions passed; JavaScript: 34 tests passed.
- Production build and Blade compilation passed. HTML tests verify all four NIP input locations no longer have the restrictive native pattern and allow 64 characters.
- Tested ordinary/NBSP/zero-width pasted spaces, duplicate normalized NIP, invalid arrays/punctuation, JSON payment grouping, and Perjadin length validation. No real database values were changed; no new migration is required for this change.
- Browser interaction on an authenticated account remains unverified.
- Independent review identified the U+0085 spacing difference between PHP and JavaScript; added a failing UI-state regression, aligned the frontend normalizer and reran both full suites/build successfully.
