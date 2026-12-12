# ADR 0041: Afbeelding en PDF's bij artikelen

**Status:** geldig · **Besluit van:** de bouwer (adviesoptie, ADR 0018), 2026-12-12 · **Vult aan:** ADR 0023

## Besluit
- **Eén afbeelding per artikel** (`article_images`) en **hoogstens vijf PDF's** (`article_documents`, migratie 0163). Opslag in de database, versleuteld met `Crypt` (de app-sleutel), zodat een back-up van de database alles bevat en er geen losse bestandsmap is om apart te beveiligen of terug te zetten.
- **Afbeelding:** JPEG, PNG of WebP, hoogstens 3 MB en 4000 pixels. De server leest het type uit de inhoud (nooit uit naam of MIME-type van de browser) en haalt metadata weg zonder GD (het image heeft die extensie niet): EXIF, XMP, IPTC en commentaar uit JPEG, niet-beeldblokken uit PNG, EXIF en XMP uit WebP. De browser verkleint een grote foto vooraf tot 1200 px, zodat een telefoonfoto niet de volle 3 MB nodig heeft.
- **PDF:** hoogstens 10 MB, kop `%PDF-` en `%%EOF` aan het eind, en geen actieve onderdelen (`/JavaScript`, `/JS`, `/Launch`, `/EmbeddedFile`, `/RichMedia`, `/SubmitForm`, `/ImportData`) buiten de datastromen. Een gelijke PDF (zelfde hash) bij hetzelfde artikel wordt geweigerd. Het oude `inspectSlip` (de PDF opnieuw opbouwen in een werkthread) is niet meegenomen: de controle is strenger op wat geweigerd wordt en doet niets aan de inhoud.
- **Download:** een PDF gaat als bijlage uit met `Content-Security-Policy: default-src 'none'; sandbox` en `nosniff`. De afbeelding krijgt `ETag` (de hash), `nosniff` en `Cache-Control: private, no-cache`. Alle routes vragen het recht `voorraad`; een artikel van een andere organisatie is 404, ook via een document-id.
- **Op de productpagina** van de webshop (vlag `public` per PDF) komt met de webshop-API (golf 3); de vlag en het scherm staan er al.

## Reden
De oude app sloeg beide versleuteld in de database op; dat blijft het eenvoudigst te back-uppen en te herstellen. Zonder GD en zonder extra bibliotheek houdt het image zijn kleine omvang (beslisladder).

## Gevolg
- Een PDF met een van de actieve namen als gewone tekst in de pagina-inhoud wordt geweigerd; de gebruiker slaat hem dan opnieuw op als gewone PDF. Dat is bewust streng.
- **Oude afbeeldingen en PDF's komen niet mee uit de oude database:** ze zijn daar versleuteld met de sleutel van de oude app. De import (ADR 0042) telt ze en meldt dat ze opnieuw geüpload worden. Wie ze toch wil meenemen, geeft de oude hoofdsleutel aan een aparte stap; die is niet gebouwd.
- Specificaties uit een PDF lezen met AI blijft `open` (AI-rondes, laat, ADR 0017).
