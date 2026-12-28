# Debiteuren
Overview of customers who owe money, with payment status, notes and an Excel export.
Where: frontend/src/views/klanten/DebiteurenView.vue, backend/app/Domains/Klanten/Debtor.php, backend/app/Domains/Klanten/DebtorRegistry.php
ADR: 0022
An invoice without a customer card and without e-mail never lands on the debtor of a customer because the name is the same: it gets, or finds, a debtor of its own (Melding: TAK-0531).
