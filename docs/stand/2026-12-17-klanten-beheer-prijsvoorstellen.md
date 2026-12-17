# Klanten uit het beheer, nieuw artikel compleet, prijsvoorstellen (TAK-0170, TAK-0166, TAK-0165)

## Wat er staat
- TAK-0170: klantrollen kunnen niet inloggen op /app en krijgen 403 `customer_account` op de API van het beheer; de webshop-API blijft open. Tests per soort klant, medewerker, beheerder en gast.
- TAK-0166: nieuw artikel en nieuw subartikel tonen alle blokken meteen.
- TAK-0165: kostprijs (inkoop + transport) als basis voor factor en marge, prijsvoorstellen met Overnemen/Negeren op het artikel en in de lijst Prijzen na te kijken.

## Wat nog niet
- De Beheer-knop en de links naar /app in de oude webshop zitten bij de webshopthreads (navbar, Mijn account); deze PR wijzigt geen shopbestanden.
- Klantportaal, planner en portaalbetalingen in /app zijn voor klanten dicht; de vervanging in het webshopaccount volgt in de accountthread.
- Transportkosten blijven een invulbaar veld (volgt de laatste levering); het veld toont nu de herkomst (geschat/werkelijk + datum).
- Geen FIFO-gemiddelde-infolijn en geen filter op de lijst (nice to have).

## Keuzes van de bouwer
- Daniël koos op de beslissingskaarten: "Alles dicht voor klanten" (TAK-0170) en "Voorstel met Overnemen/Negeren" (TAK-0165, vervangt de regel van 2026-11-19).
- Voorstellen worden afgeleid, niet opgeslagen; alleen een genegeerde prijs wordt bewaard.

## Handwerk voor de eigenaar
- Geen.
