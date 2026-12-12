# ADR 0031: PDF-documenten met een eigen kleine schrijver

**Status:** geldig · **Besluit van:** de bouwer (adviesoptie, ADR 0018), 2026-12-12 · **Vult aan:** ADR 0016 en 0030

## Besluit
- **Geen PDF-bibliotheek.** `App\Support\Pdf\PdfDocument` schrijft A4-pagina's met tekst in de standaardletters (Helvetica of Times, gewoon en vet), vlakken, lijnen en een PNG-logo. Het is een overname van `hub/backend/src/verkoop/pdf.js` (zelfde tekenbreedtes, zelfde coördinaten: punten, (0, 0) linksboven).
- **Kop en voet uit de organisatie.** `Settings\DocumentFrames::make($titel)` geeft een `FramedDocument` met de opmaak uit Beheer > Documentopmaak, de themakleuren en het bedrijfsprofiel (instelling `quoteProfile`). Een domein tekent alleen zijn inhoud op `$document->pdf` en roept `newPage()` en `output()` aan. Facturen, offertes en pakbonnen gebruiken dezelfde ingang.
- **Standaardlogo** staat in `backend/resources/pdf/logo-white.png` (wit, voor op een balk), zodat de backend niet van de frontendmap afhangt.
- **Telstaat, telformulier en telrapport** staan onder `/api/stock-counts/{telling}/` als `statement.pdf`, `form.pdf` (blind: nooit een verwacht aantal of prijs), `report` (JSON) en `report.xlsx` (Excel met Samenvatting, Regels en Ingaven; gemaakt met de bestaande `XlsxWriter`, dus geen Excel-bibliotheek in de browser). Recht `voorraad`, audit per download.
- **Telling uit Excel** (`POST /api/stock/count-import`) neemt nu ook het bestand zelf (multipart `file`, xlsx). Kolommen worden op kopnaam gevonden (*Artikelcode*, *Geteld aantal*, *Inkoopprijs*, *Inkoopdatum*, *Opmerking telling*); een Excel-datum komt als datum binnen. Het blok staat op de pagina Import en export.

## Reden
De beslisladder: een PDF-bibliotheek is een nieuwe dependency voor een paar eenvoudige documenten, de oude schrijver is getest en klein, en de documenten zijn al ontworpen rond de standaardletters. Een bibliotheek kan later alsnog als de opmaak (tabellen over meerdere kolommen, ingesloten lettertypes) daarom vraagt; de aanroepers raken `PdfDocument` niet anders dan via `FramedDocument`.

## Gevolg
- Een volgend document (factuur, offerte, pakbon, inkooporder) gebruikt `DocumentFrames`; een voorbeeld-PDF in Documentopmaak kan nu ook, dat volgt met de documentdomeinen.
- Alleen PNG-logo's (zoals de opmaakinstelling al eist).
- Het bedrijfsprofiel heeft nog geen scherm; zonder profiel staat de naam *AquaTech Service* op de documenten.
