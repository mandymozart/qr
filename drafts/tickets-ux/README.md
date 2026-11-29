# Tickets flow: proposal for issue #2

Open `index.html` (works from disk, or `http://localhost:8088/drafts/tickets-ux/` with the dev server). The dark bar on top switches between six screens. Dashed boxes are notes, everything else is proposed UI built on the real `app.css` / `street.css` / `street-app.css`. Nothing outside this folder was changed.

## One thing first: the code is ahead of the issue text

The issue describes tickets as "an info page with a Buy button". Since issue #1 that is no longer true:

- The **Tickets preset** creates a real `ticket` step: price, PayPal checkout to the organiser's own account, QR ticket by email, PDF / wallet, Orders page, door scanner (`app/ticket-scan.php`).
- Linking an **external shop** is still possible, but only as a blank "Info + button" mini-app. No preset points to it any more.
- `docs/TICKETS.md` (Stripe Connect) is the "later" part. Check-in and the sales list from that plan already exist on PayPal.

So the proposal covers three stages, not two: shop link, selling here with PayPal (today), selling here with Stripe (later).

## Ground rule from the owner

Tickets are optional: an opt-in mini-app like the others, never part of the basic flow. But selling tickets is the crucial new mini-app, so it has to stand out among them. Discoverable, not pushy. In this proposal that means:

- Name, link, create stay exactly as they are. No ticket question is asked unless someone opens the card.
- Tickets stays a mini-app (same slot, same editor, same public page). It is promoted, not split off: its own closed card, and the wide first tile inside the mini-app card.
- No banner, no step in a wizard, no landing-page section. The one nudge idea (screen 6d) is marked "not recommended".

## The problem

1. Tickets is tile 7 of 7 inside the "Show a mini-app first" card. You have to open a card about something else to find it.
2. Selling needs a PayPal email and seller details. Both live on the Account page, and the editor only tells you on save, with an error.
3. Once tickets are on, the code page just says "Mini-app · Sell ticket". Sales and the door scanner hide under "Orders" in the menu.
4. The Orders page, the one place a curious organiser might land, only says "No paid ticket orders yet."

## The flow

1. **Notice** (screens 1, 2). "Sell tickets" is its own extra card next to "Style it" and the mini-app card, on the new-code page and on the code page. Same card component, closed by default, picture + title + one line + ⊕. Inside the mini-app card it is also the wide first tile above the six other presets; tapping it opens the tickets card.
2. **One question** (card opened). "Where do people pay?" with two picture choices:
   - **My ticket shop**: a button to any shop or payment link. Works right away.
   - **Sell right here**: people pay the organiser directly, QR ticket by email, scan at the door.
   On a new code the choice reveals one field (shop link or price). The create button turns into "Create code and set up tickets →".
3. **Set up** (screen 3). The mini-app editor in ticket mode: the two choices on the left instead of seven presets, form in the middle, live phone on the right.
   - Box 1 "Your ticket page": title, text, price / button.
   - Box 2 "Getting paid": PayPal email and "Who is selling" are filled in **right here**, once, for all codes.
   - Everything else is a closed extra: send people on afterwards, event date & invoices. "More ticket types" and "Limit & sale end" are shown greyed as "later".
   - Saving always works. Without a payout the status reads "Not on sale yet" and the button says "Save for later".
4. **Run it** (screen 4). On the code page the same card becomes the ticket desk: status, sold / paid / checked in, and the buttons Door scanner, Orders, Edit. Three states: on sale, shop link, not on sale yet.
5. **On the phone** (screen 5). Date, title, text, one button with the price on it, "Pay with PayPal. Sold by …" under it. Name on the ticket and invoice are folded away. Then the ticket with its QR code, then the door scanner in green or red.
6. **Elsewhere** (screen 6). Menu item "Tickets · Sales & check-in" instead of "Orders · Ticket sales"; an empty state that explains the three steps; the landing page stays as it is.

## Why

- **Own card, still a mini-app** (question 2: yes). Tickets is a job with money, a door and a sales list attached. A flyer or a poll is a page. Organisers look for "tickets", not for "mini-app". Technically nothing splits: it stays a step type in the one mini-app slot.
- **Where it is first noticed** (question 1): where a code is made and where a code lives. Not on the landing page, which stays about the link that can change. The word "Tickets" in the existing use-case row can link to a content page for search.
- **No redesign for Stripe** (question 3). The card, the question and the setup page stay. "Getting paid" is a slot: PayPal today, Stripe as a second option in the same box later (toggle in screen 3). Ticket types, limits and sale end already have their place as extras.
- **Progressive disclosure** holds on every screen: closed cards, one question, one field. The only thing open without asking is "Who is selling", and only while it is missing, because the sale cannot start without it.
- **No dead ends.** Payout setup is inline, saving never fails on it, and the card says what is missing.
- **No public contact data.** The ticket page shows only the seller's name. Address and email go on the buyer's receipt, as today.

## What changes where (when it gets built)

| File | Change |
|---|---|
| `lib/preset-art.php` | New art: `ticket-shop`, `ticket-here`, `door` (drawn as `<symbol>`s in `index.html`, same 160×110 recipe). |
| `lib/steps.php` | Show `tickets` as the wide first tile of the preset grid (in `step_preset_cards()`), no longer as tile 7. Mark the shop variant as an `info` step with `config.preset = 'tickets-shop'`. Add a helper for the ticket state of a code: none / shop / draft / on sale. |
| `app/edit.php` | Third `feature_card()` with `ticket_way` and one field. Redirect to `/app/step.php?id=…&tickets=shop|here`. Target hint text changes while the card is open. |
| `app/code.php` | Tickets card in its three states, mini-app card hidden while tickets are on, "After scanning / Then" rows, "Tickets" tile in Scans. |
| `app/step.php` | Ticket mode: the two choices instead of presets and type pills; inline PayPal email and seller details (reuse the `paypal` / `billing` handlers from `app/account.php`, moved into a lib function); extras as feature cards; remove the three blocking errors on save. |
| `step.php` | Ticket page: date chip, button first, "Sold by", name and invoice folded. Without a payout: go straight to the target instead of "currently unavailable". |
| `lib/layout.php`, `app/orders.php` | Menu label; empty state with the three steps and "Pick a code". |
| `app/assets/street.css`, `app/assets/app.js` | The `.tk-*` rules from the draft; card logic and preview. `<details name="…">` makes tickets and mini-app close each other without JS. `.edit-form .form-actions` needs `flex-wrap` (the longer button overflowed at 375 px). |
| `lib/lang/*` | DE strings: "Tickets verkaufen", "Wo wird bezahlt?", "Mein Ticketshop", "Direkt hier verkaufen", "So kommst du an dein Geld", "Wer verkauft", "Einlass-Scanner", "Noch nicht im Verkauf", "Tickets · Verkauf & Einlass". |
| Later, Stripe | Second option in the payout box, Connect onboarding behind "Connect Stripe ↗", `step.php` buy action branches by provider. No UI moves. |

## Open questions

1. **One slot per code.** Tickets and a mini-app exclude each other today. Is that fine, or should a flyer page be able to carry the buy button (flyer image + tickets on one page)?
2. **Shop variant numbers.** "Tapped buy" needs the button to go through a counted redirect. Worth it, or just show scans?
3. **Draft behaviour.** Without a payout the proposal sends scans straight to the target. Today the page says "Ticket sales are currently unavailable." Which do you want?
4. **Seller identity.** Is name-only on the ticket page enough, with address and email on the receipt? That one needs the legal glance mentioned in `docs/TICKETS.md`.
5. **PayPal and Stripe.** Do both stay as options, or does Stripe replace PayPal? And where does the platform fee from the plan (0 % Pro, 2 % free) get shown: in the payout box?
6. **Menu rename** from "Orders" to "Tickets": yes or no?
7. **Nudge after the first scans** (screen 6d): left out by default because it is pushy. Agree?
8. **Guest codes** cannot have mini-apps. Show the tickets card there as "needs a free account", or not at all?
9. **Content page** `/en/tickets` and `/de/tickets` for search: wanted?
