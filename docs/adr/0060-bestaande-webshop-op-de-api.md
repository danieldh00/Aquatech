# 0060 De bestaande webshop op de webshop-API

Datum: 2026-12-12 · Status: aangenomen · Vult aan: ADR 0015, 0045, 0046, 0048

## Context
De server-rendered shop in `hub/` blijft (ADR 0015) en moet zijn catalogus, prijzen, bestellingen en accounts uit de nieuwe API halen in plaats van uit de oude database. De API voor shop en accounts staat er (ADR 0045, 0046, 0048). Wat de shop daarnaast nodig heeft: de foto van een artikel en de openbare PDF's op de productpagina; die zaten nog niet in de shop-API. Twee kleine punten uit de review van de shopaccounts stonden nog open: een mailfout mag een bestelling niet laten mislukken, en verlopen shopsessies moeten ook verdwijnen als het account nooit meer inlogt.

## Besluit
- **Schakelaar in de Node-shop.** Met `SHOP_API_URL` en een shopsleutel (`SHOP_API_KEY_FILE`, of `SHOP_API_KEY`) praat de shop met de API; zonder die twee blijft alles zoals het was. Geen tussenstand per bezoeker: de schakelaar geldt voor de hele shop.
- **Foto en PDF's via de shop-API.** De catalogus (`GET /api/shop/catalogue`) geeft per artikel en per artikelgroep `image` (de hash van de foto, of `null`) en `documents` (alleen de PDF's met `public`: id, naam en grootte). De bytes halen met de shopsleutel: `GET /api/shop/articles/{id}/image` (met `ETag`, de shop bewaart de foto per hash) en `GET /api/shop/articles/{id}/documents/{document}` (bijlage, `Content-Security-Policy: default-src 'none'; sandbox`). Alleen voor artikelen in de catalogus: gepubliceerd, of een artikelgroep met minstens één gepubliceerd subartikel; anders 404, ook als er wel een foto is.
- **Prijs per verpakking in de catalogus.** Elke verpakking krijgt `price` (gast) en `business` (zakelijke klant zonder groothandelsvoorwaarden) in centen, uitgerekend door `ShopPricer` met dezelfde regels als een wagenregel van 1 stuk; `null` als die koper de verpakking niet mag zien. Zo toont de shop verpakkingen op product- en lijstpagina's zonder zelf te rekenen en zonder extra aanroep per pagina. Een groothandelsklant ziet daar de zakelijke prijs; zijn eigen korting komt in de wagen (`/api/shop/prices`).
- **Mailfout laat de bestelling staan.** `OrderConfirmations::send` vangt elke fout af en logt hem (al zo gebouwd); een test bewaakt nu dat de bestelling en haar regels blijven bestaan als het versturen faalt.
- **Opruimen van shopsessies** elke nacht om 03:40 (Europe/Amsterdam) via de scheduler (`routes/console.php`, taak `webshop:sessies-opruimen`): verlopen sessies en sessies die langer dan 30 dagen niet zijn gebruikt. Inloggen ruimt daarnaast nog steeds de sessies van het eigen account op.

## Gevolg
- De scheduler-container (`schedule:work`) heeft nu zijn eerste taak.
- De Node-shop kan zijn foto's en PDF's uit de nieuwe database halen; de oude afbeeldingen komen niet mee (ADR 0041), dus wat niet opnieuw is geüpload toont de shop op de API zonder foto.
