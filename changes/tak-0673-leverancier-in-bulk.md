---
titel: Leverancier instellen bij veel artikelen tegelijk
---

## Nieuws
- [gegevens.inkoopprijzen] In "Bulk bewerken" kun je nu ook een leverancier kiezen. Dat geldt ook voor de subartikelen van een gekozen hoofdartikel. Je kiest zelf of hij erbij komt of de huidige voorkeursleverancier vervangt, en je ziet eerst een controle.

## Changelog
"Bulk bewerken" heeft het veld "Leverancier" met "Toevoegen" of "Vervangen" (`POST /api/articles/bulk-supplier`, met `preview` voor de controle). De verkoopprijs verandert niet; een andere factor geeft een voorstel bij Prijzen na te kijken. Geen migratie. (Melding: TAK-0673)
