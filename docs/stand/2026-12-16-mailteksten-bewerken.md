# Mailteksten bewerken en voorbeeld (Melding: TAK-0103)

1. **Wat er staat:** Beheer > Mail-opmaak toont onder de opmaak een lijst "Mailteksten", per mail dichtgevouwen (`<details>`). Per mail: onderwerp, tekst, klikbare velden, voorbeeld met voorbeeldgegevens in de opmaak van de organisatie (ook van niet-opgeslagen tekst), opslaan, standaardtekst herstellen. 18 teksten: account (3), orderbevestiging (2), betalingsherinnering (2), verzending (6), retour (4), weer op voorraad. Opslag in setting `mailTemplates` (alleen gewijzigde); de tekstklassen vragen `MailTexts::resolve`.
2. **Wat nog niet:** teksten die in code worden opgebouwd (late betaling, meldingen aan het bedrijf, nieuwsmail, werkorder-, monitoring- en inkoopmails) en de offerte-/factuurmails (eigen tekst in Offertes/Facturen-instellingen).
3. **Keuzes van de bouwer:** velden die de mail niet kent worden geweigerd; bij accountmails en herinneringen is `{link}` verplicht. Preview hergebruikt de bestaande preview-pagina van de opmaak.
4. **Handwerk voor de eigenaar:** geen.
