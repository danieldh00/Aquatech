# Visma eAccounting
Final invoices and debtors are sent to Visma eAccounting automatically or by hand, with a log and pause switch.
Where: frontend/src/views/koppelingen/VismaKoppelingView.vue, backend/app/Domains/Invoices/Visma/, backend/routes/console.php
ADR: 0051
A stuck round of `visma:sync` blocks the next ones for at most 30 minutes. An action on the settings screen fills only its own block again, so typed fields in the others stay (Melding: TAK-0394).
From sandbox to production (Melding: TAK-0523): saving the app settings with Sandbox switched off forgets the Visma numbers of invoices and debtors that came from the sandbox, with a line in the log, so they are sent again to the real administration. Once the real administration has an invoice or debtor, going back to sandbox is refused (409 `production_in_use`): the way back to production would otherwise send everything a second time.
