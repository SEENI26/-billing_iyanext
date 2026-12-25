# Modern look: plan

Spec: `docs/superpowers/specs/2026-12-25-modern-look-design.md`. Branch `modern-look`, built in one session.

**Rules for every task:** texts in both `en.json` and `ta.json`; 44px targets; no industry named in the frontend; filters stay native selects labelled as today; one `button[aria-controls=menu]`; the "Your setup" heading stays on Home.

- [x] 1. **Shared look** (`packages/ui`): tokens and `.card`; `Tabs`, `Avatar`, `Stat`, `SaveBar`, skeleton `Loading`; `DataList` `lead`; `DynamicForm` `sections`. Tests: form sections keep unnamed fields under "More"; a list draws its lead outside the link.
- [x] 2. **Frame** (`Shell.tsx`): Settings as one item that opens its pages, account pinned, phone bar. Tests: Settings opens the first settings page and lists the others.
- [x] 3. **Home**: figures gated by permission, what is running low, quick actions, setup below. Tests: figures come from the server; a person who may not see stock is not asked about it.
- [x] 4. **Lists, forms, record pages**: filter button on phones, pictures, grouped fields, key facts.
- [x] 5. **Stock, import, settings, account, outside screens.**
- [x] 6. **Check**: typecheck, unit, build, browser tests in both languages, screenshots at three sizes, contrast and width.
- [ ] 7. **Console**, after the super-admin work is done with it.

**Most likely to bite:** a long Tamil product name in a card; a business with no stock module; a cashier with almost no permissions; a phone with the menu open showing two links of one name; Save covering the last field.

**Open after task 6:** two browser journeys fail because of the super-admin work, not this one: the trade "Solar & Electrical Dealer" is now "Solar Retail", and a business can no longer switch modules itself (its Modules page becomes read-only in task 10 of that plan).
