# Table Visual Hierarchy

**Request:** Tables looked too flat and gray. Add consistent colored headers, subtle row striping, clear boundaries and total emphasis without changing data or printing.

- [x] Added failing screen-table presentation checks, then implemented shared CSS only.
- [x] Blue header/ink, blue bottom rule, light blue even rows, subtle cell separators, keyboard/pointer row highlight and distinct total rows.
- [x] Excluded LRFK body category rows and native-dialog document previews from striping. Frozen LRFK headers use the same blue header tokens.
- [x] Browser verified dashboard header/total colors, populated Pajak zebra rows and hover, tax print-preview header remaining uncolored, LRFK category background/text unchanged and sticky offsets 0/100/290px intact, 390px mobile with no page overflow.
- [x] 61 JS tests and 121 PHP tests / 4704 assertions passed. Build passed; business JS unchanged.

Screen-only CSS. No templates, controllers, models, routes, calculations or print/export files edited in this task. No table-row motion or new scroll handlers.
