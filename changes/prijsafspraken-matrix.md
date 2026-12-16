---
titel: Prijsafspraken: prijsgroepen per categorie
---

## Nieuws
- [beheer] Nieuw scherm Beheer > Prijsafspraken: prijsgroepen (Basis, Installateur S, M, L, Groothandel) toevoegen, hernoemen en verwijderen, en per groep en productcategorie een korting (15) of opslag (+10) in % op de brutoprijs. Een subcategorie erft de waarde van haar hoofdcategorie. De prijzen gelden nog niet in de webshop en offertes; dat volgt.

## Changelog
Prijsafspraken deel 2 (Melding: TAK-0043, ADR 0150): migratie 0550 maakt de standaardgroepen; API `GET /api/price-agreements`, `PUT /api/price-agreements/rules`, `POST|PATCH|DELETE /api/price-agreements/groups` (recht `beheer`, verwijderen met `move_to` als de groep klanten heeft); scherm `PrijsafsprakenView` met matrix, overerving grijs, korting en opslag in een eigen kleur.
