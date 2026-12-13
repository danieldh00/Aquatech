# Offerte-editor: kop en marge (2026-12-13)

- Kop: Status-select (alleen bereikbare statussen, kiezen opent de bestaande bevestiging), Opslaan, PDF / afdrukken, Excel, menu ⋯.
- Excel komt uit `quote-excel.ts` op de server-bedragen (cents / 100), zonder interne notities.
- Opslaan gaat automatisch (1,5 s na de laatste wijziging, bij verlaten van het scherm direct), met "Opgeslagen" in de kop; er is geen Opslaan-knop meer. "Nieuwe offerte" maakt de offerte meteen aan (zoals oud) en opent hem. Werkorder maken en Omzetten naar bestelling volgen met hun threads.
- Marge als drie kaarten + waarschuwing.
- Adres en afleveradres: postcode / huisnr. / toev. zoeken zelf het BAG-adres (component `AddressLookupFields`), het adresveld is alleen-lezen omdat de server alleen BAG-tekst accepteert.
