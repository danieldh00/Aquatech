# ADR 0198: two-step verification for everyone who works with customers, quotes, orders or invoices

**Status:** valid · **Decision of:** the owner (who it is for), the builder (how), 2027-01-01 · Melding: TAK-0653 · Replaces the line "2FA" of ADR 0020

## Decision
- Two-step verification (2FA) is mandatory for `beheer`, `instellingen.*` and `systeem.*` as before, and now also for every right on customers,
  quotes, sales orders and invoices (`klanten`, `offertes`, `verkooporders`, `facturen`). `Rights::requireTwoFactor()` decides, from the rights the person
  really has: the role plus the changes for that person (ADR 0171).
- **Fitters and pickers keep signing in with a password.** Whoever can carry out work orders (`werkorders.uitvoerder`) may view customers without 2FA. One step more, such
  as changing a customer or seeing a quote, and it is mandatory for them too.
- With the rights as delivered: beheerder must, and a role made from the template Verkoop, Planner or Boekhouding; installateur, picker, magazijn and the standard role
  planner (only work orders and planning) need not. A changed role follows its own rights.
- The API refuses everything (403 `two_factor_required`) until it is set up, also in a session that was already open. The app, the mobile app and the planner then open
  Mijn profiel, where it is set up with the own password. So nobody is locked out and no date is needed.
- `/api/me` says it with `two_factor_missing`. The app follows that and no longer asks every employee to set it up.
- Confirming 2FA ends the other sign-ins of the account, "Ingelogd blijven", connected AI apps and phones with
  notifications included: those only needed the password. While it is missing no notification goes to the phone either.
- Signing in with Microsoft is no way around it (ADR 0186): linking needs 2FA of our own first, and the API checks the same rule after that sign-in.

## Reason
These rights show names, addresses and amounts of every customer. A password that leaked elsewhere was enough to read them. A fitter sees the customer of a job and signs in many times a
day on a phone with dirty hands; a code each time costs more there than it protects.

## Consequences
- Giving somebody such a right makes 2FA mandatory from the next request.
- A new domain with customer data or amounts is added to `TWO_FACTOR_DOMAINS`.
- A work order still shows the contact details of its customer to a fitter without 2FA. That is the job.
- Tests: `User::factory()->withRights()` gives 2FA when the rights ask for it; `withoutTwoFactor()` takes it away.
