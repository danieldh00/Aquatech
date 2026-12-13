# Verpakkingen afmaken en voorraadweergave (TAK-0010, TAK-0011)

- TAK-0010: verpakking van verpakkingen (tot 3 niveaus) bestond al. Nu erbij: code tot 40 tekens (migratie 0168), afgeleide voorraad en kostprijs per verpakking en de uitsplitsing in verpakkingen op het artikel (alleen weergave, geen eigen voorraad of waarde).
- TAK-0011: migratie 0169, per artikel of artikelgroep een vaste status (auto, op_voorraad, met_aantal, nalevering + dagen, niet_leverbaar, samengesteld). Een subartikel op `auto` neemt de status van zijn groep over. De catalogusfeed draagt `stock.display` en `stock.display_days`; de Node-shop (`api-storefront-data.js`) gebruikt ze.
- Open: de keuzelijst Verpakking op de productkaart in lijsten en de prijs-per-stuk-regel zitten in de Node-shop (oude code); die bestonden al sinds versie 1.56.x. Bulk bewerken en Excel-import van de status zijn aparte meldingen.
