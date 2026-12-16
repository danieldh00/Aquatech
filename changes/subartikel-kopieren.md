---
titel: Subartikel kopiëren
---

## Nieuws
- [voorraad] Bij een subartikel staat nu de knop Kopiëren: kies de nieuwe waarde (bijvoorbeeld een andere maat), controleer naam, code en prijzen en sla op. Leverancier, categorie, verpakkingen, tekst en webshopinstellingen gaan mee; voorraad, EAN en historie niet.
- [voorraad] De kopie komt direct onder het origineel; met "Opslaan en nog een kopie" maak je meteen de volgende maat.

## Changelog
Melding: TAK-0137 (deel A). `POST /api/articles/{id}/copy` (`CopySubItemController`, `CopySubItemRequest` op basis van `StoreSubItemRequest`), `SubItemLinks::placeAfter`, dialoog `ArticleSubItemCopy.vue`, `nameForValue` voor de naam.
