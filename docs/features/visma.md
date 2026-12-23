# Visma eAccounting
Final invoices and debtors are sent to Visma eAccounting automatically or by hand, with a log and pause switch.
Where: frontend/src/views/koppelingen/VismaKoppelingView.vue, backend/app/Domains/Invoices/Visma/, backend/routes/console.php
ADR: 0051
A stuck round of `visma:sync` blocks the next ones for at most 30 minutes. An action on the settings screen fills only its own block again, so typed fields in the others stay (Melding: TAK-0394).
