# Vracht in de kostprijs
Freight cost is added to the cost price per receipt through rules, manual amounts or a freight invoice.
Where: frontend/src/views/voorraad/VrachtView.vue, backend/app/Domains/Stock/Freight/
ADR: 0120
Units (TAK-0525): a unit keeps its key when it is saved or renamed (`FreightSetup::cleanUnits`), because the rules of suppliers and articles point to that key. Migration 0670 restores the rules for the standard containers; a rule that points to another missing unit shows a warning and has to be chosen again.
Freight per unit from the Excel file of "Voorraad boeken", also for booked receipts: see stock-booking.md (Melding: TAK-0679).
The files of a freight invoice are kept with it: see stock-files.md (Melding: TAK-0677).
