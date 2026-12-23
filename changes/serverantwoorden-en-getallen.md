---
titel: Getallen met een punt en meldingen na opslaan
---

## Nieuws
- 1.250 is nu overal twaalfhonderdvijftig en 12,5 of 12.5 is twaalf en een half. Staat er iets dat geen getal is, dan zie je dat bij het veld en wordt er niets opgeslagen.
- [inkoop.inzien] Een inkooporder maken of een levering zonder order ontvangen gaf een foutmelding terwijl alles goed was opgeslagen. Dat is opgelost. Verstuur je dezelfde ontvangst nog een keer, dan wordt hij maar één keer geboekt.

## Changelog
Server answers that the screens refused (schemas aligned, `null` defaults on new purchase orders and counts), recorded API answers
parsed by the frontend schemas in CI, and an idempotency key on creating a purchase order and a direct receipt. One number reader
(`utils/number-input.ts`) for every typed number; unreadable text stops saving with a message at the field. The specification import
keeps the decimals of number cells. Melding: TAK-0380, TAK-0381.
