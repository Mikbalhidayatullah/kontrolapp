# Excel Actions and Summary Tones

**Request:** Excel downloads have a green outline before hover and solid green/white text on hover. Existing summary panels receive distinct soft colors to make scanning easier. Preserve data, functions, calculations, dark navbar, LRFK row categories and print/export format.

- [x] Add failing tests for green Excel action tokens, four explicit Perjadin tones, and shared list summary opt-in.
- [x] Apply screen-only tones by data-summary-tone attributes; preserve every original text/data expression, field and handler.
- [x] Separate PDF/duplicate actions from Excel styling; keep table headings neutral after changing download ink.
- [x] Verify desktop/mobile, hover contrast, dashboard/list summary colors and unchanged LRFK categories. Build and test.

## Evidence
- 54 JavaScript tests passed; 121 PHP tests / 4704 assertions passed on isolated SQLite test database.
- Build passed; business JS asset unchanged (app-DTzdF52A.js).
- Normalized hash of all Blade templates, excluding only the added data-summary-tone attributes, is identical before/after. No business expressions or scripts changed.
- Browser: Perjadin count/nominal/complete/history use four distinct tones; neutral Excel button has green border/text, hovered button is #166534 with white text. Pajak, Dashboard, LRFK and Bayar checked; mobile 390px has no page overflow.
- LRFK category row colors matched prior values exactly. Summary color rules never target table rows.
- The requested green Excel action styling supersedes the earlier neutral-download mapping. New colors identify summary data types; status labels remain unchanged.

## Add/Edit Form Follow-Up
- Added the same tone markers to the five section heading bands in the shared add/edit Perjadin template. Teal category, blue identity, amber assignment dates, green cost components, purple documentation. Inputs remain unchanged and active cost panels retain blue selection.
- Form markup differs only by the five data-summary-tone attributes, verified by normalized SHA256 before/after. All inline scripts, inputs, handlers and Blade expressions identical.
- RED/GREEN presentation regression added. 55 JS tests and 121 PHP tests / 4704 assertions passed; build passed.
- Browser checked add desktop and edit at 390px: all five heading tones, existing edit values present, no horizontal page overflow, active cost body still toggles and remains blue. No data submitted.

## Shared Form Styling
- Generalized form heading CSS to data-form-heading rather than the Perjadin form ID. Opted in tax GU/LS/TU create/edit, LRFK, saving/add/reduction, control, SBU, registration, employee account and user templates.
- All template changes are only data-summary-tone/data-form-heading attributes, verified against normalized before/after hash. No fields, scripts, directives, routes, validations or calculations changed.
- 57 JS tests and 121 PHP tests / 4704 assertions passed. Production build and Blade compilation passed. Business JavaScript asset unchanged.
- Independent static review: no findings in this task's scope.
- Browser: desktop tax/LRFK headings; 390px tax TU, tax edit, LRFK, saving/add/reduction, control, accounts, registration, users and SBU; no page overflow. GU/LS/TU and SBU type switching still show only their selected panels. No data submitted.
- Print/export templates not edited; all shared visual rules remain screen-only.
