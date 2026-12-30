# ADR 0185: Test stand for a copy of production

Status: accepted (2026-12-30), builds on ADR 0059, 0164 and 0166 (Melding: TAK-0580). Chosen by the owner: everything must work on develop,
but the system may not send mail by itself.

## Context
The develop stack on the VPS holds a copy of production with its keys, so its way out was closed (`EGRESS=dicht`). Then Microsoft,
payments, shipping and mail cannot be tested. `EGRESS=open` would also mail real customers and act on real payments, shipments and books.

## Decision
1. A third value, `EGRESS=test` (servertaak 0027 `--test`). `egress.test.conf` has every host of the normal list except the real hosts of
   DPD, GO! and Visma, Google Drive, and Slack and Healthchecks, where the copied addresses belong to the other server. A test compares both lists, so
   a new host is always a choice.
2. `TESTSTAND=aan` (set only by `compose.uitgang-test.yaml`) switches on `App\Support\TestStand`. A mail leaves when it was made in a
   request to one of the send buttons in `SEND_BUTTONS`; Laravel's hidden Context carries that along with the queued mail. All other
   mail stays in the log: scheduler, webhooks, events, customers in the shop, and any new mail nobody thought of.
3. `TESTSTAND_MAIL_TO` (optional): automatic mail to only this address leaves too, for testing order confirmations and password links.
4. Mollie has one host for test and real, so TestStand refuses every key that is not a `test_` key before the request leaves.
5. `MAIL_SETTINGS_WIN` stays `false`: an older image that does not know `TESTSTAND` holds all mail instead of sending it all.
6. 0027 is not in the list of open tasks and refuses `open`: that belongs to go-live.

## Scheduled jobs that act outside, besides mail
| Job | On a test stand |
|---|---|
| Visma sync and sending final invoices | real Visma unreachable, sandbox works |
| Expiring unpaid orders, refunds and payment checks (Mollie) | only with a test key |
| Bewaking to Slack and Healthchecks | unreachable |
| Google Drive back-ups | unreachable: a copy with production's keys has its Drive token and folder, and would upload and prune there |
| GO! status and ship positions | read only, GO! only from its test host |

## Not chosen
- Only Microsoft open: signing in works, the rest still cannot be tested.
- Everything to one address (`MAIL_ALWAYS_TO`): a button then does not do what it does live.
- A list of automatic mails to hold: a new automatic mail would go out until somebody adds it.

## Consequences
- Mail sent with a button reaches the real address on the document, also when that is a customer from the copy.
- A held mail counts as sent in the app (as with the log mailer before), so screens may say "verstuurd".
- Remaining risk: whoever takes over this stack can use the copied mail key against Graph. `--dicht` closes it with one command.
- Visma refuses going back to its sandbox when the copy already has invoices or customers in the real books.
- Back-ups to Google Drive cannot be tested or made from a test stand, as with `EGRESS=dicht` before.
- A new copy of production (0017) closes everything again.
