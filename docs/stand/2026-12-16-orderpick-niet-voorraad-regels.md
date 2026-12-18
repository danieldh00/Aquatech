# Orderpick: regels zonder voorraadartikel (TAK-0097)

1. Regels zonder voorraadartikel (arbeid, korting, vrije code) tellen als leverbaar en boeken geen voorraad.
2. De picker ziet ze niet (niets te scannen); ze gaan mee in de laatste zending zodra geen voorraadregel achterblijft.
3. Daarna wordt de bestelling `verzonden` met de gewone factuur en verzendmail.
4. Bij een deelzending komen ze niet in de backorder-historie; ze wachten op de laatste zending.
