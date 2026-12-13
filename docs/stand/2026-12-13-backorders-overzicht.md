# Backorders-overzicht (TAK-0023, rest)

- Gedaan: `GET /api/orderpick/backorders` + scherm Artikelen > Backorders (besteld, geleverd, backorder, nu leverbaar, laatste reden).
- Al aanwezig: pakbon met kolommen Besteld/Eerder/Nu/Volgt, "Nalevering bij bestelling …" vanaf zending 2 (eigen label en volgcode per zending).
- Bestelvoorstel: een webshopbestelling houdt zijn volledige restant gereserveerd, dus het voorstel (beschikbaar = voorraad min gereserveerd) bestelt backorders vanzelf bij boven "Bestellen tot".
- Open: instelling "Deellevering toestaan" (uit = alles wacht) en ordernummer bij het voorstel.
