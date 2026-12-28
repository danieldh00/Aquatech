# ADR 0102: Season reminders

Date: 2026-12-12 · Status: accepted, addendum 2026-12-28

## Context
The old app mails customers with an installation in spring (starting the irrigation) and autumn (making it winterproof) and shows the reminder in the portal with a button to ask for maintenance (`uitvoering/season-reminders.js`, table `season_reminders_sent`, setting `seasonReminders`). A customer turns the mails off with a preference.

## Decision
- **Setting `seasonReminders`** (`items`: key, title, month, day, text; at most 6, the two defaults without a valid one), changed through `GET|PUT /api/admin/season-reminders` (right `beheer`). On/off is the module `seizoensherinneringen` (part of `portaal`, off by default; the state comes along with ADR 0085).
- **Table `season_reminders_sent`** (migration 0392): one row per customer card, key and year (unique), `skipped` when the customer turned the mails off or has no valid address. A row is claimed first (`insertOrIgnore`) and then mailed through the queue; a failed mail gives the claim back.
- **Round every hour** (`routes/console.php`): only with the module and a mail account, until 21 days after the date, at most 100 mails per round. Recipients: a customer card with an account that is not disabled, not anonymised, and at least one work order that is not cancelled or removed.
- **Portal**: `GET /api/portal/season` gives the reminders until 60 days after the date and whether the account gets the mails; `PUT` with `subscribed` sets the preference `seasonReminders` of the account.
- **Takeover** in the step `meldingen`: the reminders from the archive of the old settings (only when nothing is stored yet) and which customer already got which reminder (old `user_id` = id of the customer card).

## Addendum 2026-12-28 (Melding: TAK-0531)
Customers are kept out of /app (TAK-0170), so the portal page behind the button in the mail and the preference there cannot be reached.
- The button opens the contact page of the shop.
- The mail has a signed link that turns the mails off without signing in: `/account/seizoensherinneringen/`. Opening it changes nothing; the button on the page does. The link does not expire, only works for that account and for this one preference.
- Whether customers can file a melding again somewhere is an open choice of the owner; this addendum does not decide it.

## Consequences
- While the old app runs, the module must be off there, or a customer gets two mails.
