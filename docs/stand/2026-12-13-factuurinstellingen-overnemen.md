# Factuurinstellingen: drie ontbrekende opties (13-12)

Gelijk aan de oude app, in `invoicing`:
- `debtor_start` (standaard 1000): `DebtorRegistry::nextNumber` = hoogste nummer plus één, minstens dit startnummer.
- `draft_on_done` (standaard aan): `WorkOrderInvoicer::draftOnDone` maakt bij Gereed alleen een concept als er regels zijn (geboekt of uit offerte/stappen); anders niets (409 `nothing_to_invoice` intern, geen melding).
- `web_credit_on_approval` (standaard uit): event `WebReturnApproved` na goedkeuren; listener `CreditApprovedWebReturn` maakt de creditfactuur; bij Afronden wordt dezelfde creditfactuur teruggevonden (één per retour).
- Overname uit de oude instellingen: `debtorStart`, `draftOnDone`, `webOrders.creditOnApproval` in `LegacySettingsImport`.
- Tests: debiteurnummer, instelling uit bij Gereed, credit bij goedkeuren (aan/uit, geen dubbele nota).
