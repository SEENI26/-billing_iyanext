# Modern look for the business app and the console

**Approved:** 2026-12-25 (the owner said yes to the design as described in chat).

## Why
The new sign-in and registration pages look modern; everything behind them still wears the older look. The pages should feel like one product, and the daily ones should show what matters first.

## Goals
- One look: the sign-in page's royal blue, rounded cards and soft shadows on every screen, in English and Tamil.
- Home answers "how is my shop today" with real figures: stock value, low and out-of-stock items, corrections to approve, quick actions.
- The menu fits a small laptop: Settings is one item, the account is always in view. Phones get a bottom bar.
- Lists reach the first record without scrolling on a phone. Forms are grouped and Save is always in view. Record pages lead with key facts.

## Not goals
- No sales figures until billing exists, and never made-up numbers.
- No change to features, permissions, addresses or the server. No new libraries.
- No dark mode.

## What would make this a failure
Tamil harder to read than before; anything reachable today that no longer is; contrast below WCAG AA; a page wider than a phone.

## Approaches
1. **Extend the sign-in look through the shared colours and components (chosen).** Every screen follows at once, and later screens get it free.
2. Restyle screen by screen. Rejected: the two looks would live side by side for weeks.
3. Bring in a component library. Rejected: a new dependency, and Tamil and accessibility would need checking again.

## Decisions
- Pink and yellow stay only on the bill preview, where they mean the bill book's copies.
- Grey text is #55657e, darker than the sign-in page's, because that one is just under AA on the page background.
- "Your setup" (bill preview, product fields, features) stays on Home, below the figures.
- Settings pages list each other in the side menu on a computer, and in a strip at the top on a phone.
- The console follows once the super-admin work has finished its console screens. Shared colours reach it before that.
- The console had its own dark menu and bill-book Overview. Asked which look to keep, the user pointed to the `seenivasan-gst-billing` app as the reference, so the console takes the light look too: white menu with a solid blue marker, figure cards, a card for search and filters. Only the look is followed; no code is copied.
