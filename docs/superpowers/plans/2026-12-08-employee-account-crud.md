# Employee Account CRUD Completion

Complete existing create/read/update with recoverable deletion, admin/bendahara only. Preserve existing identity-search permission for Perjadin operators/verifikator. Archive instead of physically deleting, keep audit history and unique NIP, expose an archive filter and restore action. Accounts referenced by Perjadin ID or NIP cannot be deleted. Version-check delete/restore against concurrent account edits. Reject archived identities in linking/export and do not re-import them.

- [x] Failing tests for role restrictions, archive/restore, referenced accounts, stale mutations and archived-identity guards.
- [x] Add soft-deletion migration, services, controllers/routes, importer guard and UI confirmation/actions.
- [x] Full PHP/JS tests, build, template compilation, local targeted migration and review.

## Verification
- Independent review found a race between identity selection and Perjadin persistence; create/update now lock and recheck the identity inside the same transaction that saves the entry. Both regression tests failed before the fix and passed afterward.
- PHP: 89 tests, 4380 assertions passed. JavaScript: 32 tests passed. Production build, Blade compilation and diff whitespace checks passed.
- Additive migration applied to local MySQL only. No real accounts were archived or deleted during verification. Authenticated browser visual inspection remains unverified.
- Hosting deployment must include the new migration and run `php artisan migrate --force` from the directory containing artisan, plus upload updated code and public/build.
