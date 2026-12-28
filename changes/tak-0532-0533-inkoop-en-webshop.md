---
titel: Inkoopprijzen kloppen en de webshop is sneller en vollediger
---

## Nieuws
- [inkoop.inzien] De prijs van een leverancier bij het artikel volgt nu wat je bij ontvangst of factuur echt betaalde. Een regel zonder prijs verandert niets.
- [inkoop.inzien] Levert een leverancier rechtstreeks bij de klant, dan rond je de inkooporder af met "Geleverd bij klant". De voorraad verandert dan niet.
- [inkoop.inzien] Kies je op een inkooporder een andere leverancier, dan krijgen de regels zijn prijzen en artikelnummers. Wat je zelf typte, blijft staan.
- [inkoop.inzien] Leest AquaTech een document dat in verpakkingen telt, dan rekent het aantal en prijs om naar stuks.
- [inkoop.inzien] De verwachte aankomst van een schip telt alleen nog mee als het schip echt naar de loshaven vaart.
- [webshop.inzien] Zoeken in de webshop telt alle treffers mee in de filters en heeft pagina's. De groothandellijst zoekt en bladert ook door duizenden artikelen.
- [webshop.inzien] Verandert de naam of de code van een artikel, dan stuurt het oude adres in de webshop door naar het nieuwe.
- [webshop.inzien] Een concept in de pagina-editor bewaart ook blokken en vragen die nog niet af zijn. "Vorige versie terugzetten" vraagt eerst om een bevestiging.
- [klanten.inzien] Wijzigt een klant zijn e-mailadres, naam of telefoonnummer in Mijn profiel, dan verandert de klantkaart mee.
- De webshop werkt beter op de telefoon en met het toetsenbord: tabellen noemen hun kolommen, en het menu opent en sluit met Enter en Escape.

## Changelog
Melding: TAK-0532 en TAK-0533 (auditbevindingen).
- Inkoop: `ReceivedPrices` zet de prijs van de leverancier (los of per verpakking) na ontvangst en toegepaste factuur; een nieuwere prijslijst gaat voor. Verpakkingsnamen tot 60 tekens (migratie). `POST /api/purchasing/orders/{order}/delivered` rondt een rechtstreekse levering af. Documentregels in verpakkingen worden omgerekend naar stuks. AIS-ETA telt alleen bij een herkende loshaven. Leveranciers: kortingen gaan mee met Opslaan, een laat VIES-antwoord wordt genegeerd.
- Winkelwagen en afrekenen: artikelcodes in kleine letters en oude nummers vinden het artikel; "Niet leverbaar" geldt ook voor de verpakking, projectlijsten, opnieuw bestellen en een bestelling wijzigen; wat niet mee kan, staat op de winkelwagen; dubbel klikken op bestellen geeft één order.
- Adressen: 301 van een oud productadres en van een kennisbankartikel met een andere rubriek.
- Snelheid: de cache van de catalogus staat in delen, productkaarten gebruiken de kleine foto (`/artikelfoto/<id>/miniatuur`), groothandel zoekt en bladert op de server boven 200 artikelen.
- Pagina-editor: concepten houden onaffe blokken en lange teksten; de winkel en het voorbeeld laten ze weg.
- Mijn profiel: naam, telefoon en e-mailadres gaan ook naar de klantkaart; een adres dat bij een andere klant hoort, wordt geweigerd.
- Toegankelijkheid: link "Naar de inhoud", menu met toetsenbord, kolomnamen in tabellen op de telefoon.
- Beveiligingsupdate van `league/commonmark` naar 2.12.0.
