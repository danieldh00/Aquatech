---
titel: Koppelingen naar werkorders en webbestellingen beveiligd in de database
---

## Changelog
Databasesleutels op de koppelingen naar werkorders en webbestellingen (TAK-0199, vervolg op TAK-0193):
- Migratie 0646: foreign keys van facturen (werkorder, webbestelling, levering, retour, wijziging), voorraadreserveringen, voorraadmutaties, inkooporders (klantorder) en werkorders (offerte, plan). Verwijzingen naar een rij die niet meer bestaat worden eerst opgeruimd (reservering weg, andere koppeling leeg). Elke opgeruimde rij wordt eerst met de oude waarden bewaard in de tabel `fk_orphans` en Beheer > Systeem > Bewaking toont het aantal (controle *Opgeruimde koppelingen*). Daarna komt de sleutel er `NOT VALID` en wordt hij gevalideerd.
- Overnemen uit de oude app: een koppeling naar een werkorder, webbestelling, offerte of plan die nog niet is overgenomen blijft eerst leeg; de import van die werkorders, bestellingen, offertes of plannen vult hem daarna aan (`LegacyLinks`). Reserveringen komen mee met hun order.
