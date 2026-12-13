# Stand 2026-12-13: Artikelen en Inkoop 1-op-1, deel 2

## Wat er staat
- Artikelscherm: kaarten in de volgorde van de oude app (Basis, Prijzen, Afbeelding, Voorraad en locatie, Verpakkingen, Webshop incl. tijdelijke prijsaanpassing, Leveranciers). Nieuw: kaart *Voorraad en locatie* (`ArticleStockSettings.vue`, `PUT /api/stock/articles/{id}/settings`, recht voorraad).
- Voorkeur *mail_copy*: `QuoteSender` en `AppointmentMailer` zetten de verzender in bcc (`ProfileData::wantsCopy`).
- **Artikelen samenvoegen** (`/artikelen/samenvoegen`, `GET /api/articles/merge-suggestions`, `POST /api/articles/merge`, `Merge/MergeSuggestions.php`): voorstellen uit de naam (maat of kleur), zelfde eenheid, btw en omzetgroep; samenvoegen maakt een artikelgroep, de artikelen worden subartikelen met behoud van id, code, voorraad en prijzen. Geen automatisch ongedaan maken (zoals in de oude app).

## Wat nog niet
Zie /design-pariteit-artikelen-inkoop in het projectgeheugen.
