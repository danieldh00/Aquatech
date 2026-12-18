# Status: variantvolgorde en Past bij bij hoofdartikelen (TAK-0167, TAK-0169)

- Oorzaak 0167: de shop sorteerde subartikelen op waardetekst; de ingestelde volgorde (`sub_sort`) zat niet in de feed.
- Oorzaak 0169: de feed beschouwde alleen subartikelen en losse artikelen als gepubliceerd, dus een link naar een hoofdartikel viel weg en het hoofdartikel kreeg zelf geen lijst.
- Fix: feed `sub_sort`, groepen in `published`, groepsrijen met `related`/`fitted_by`; shop (API-modus en Vue-modellen delen dezelfde catalogus) sorteert en koppelt erop. Tests: Laravel `ShopRelatedArticlesTest`, hub `shop-subitem-order.test.js`, `api-storefront-related.test.js`.
- Bekend: wijziging in volgorde is zichtbaar zodra de catalogus-cache van de shop ververst (bestaande bewaartijd).
