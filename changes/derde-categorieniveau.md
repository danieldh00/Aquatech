---
titel: Derde categorie onder een tweede categorie
---

## Nieuws
- [voorraad] Categorieën hebben nu een optioneel derde niveau: onder een tweede categorie maak je een derde categorie aan (Artikelen > Categorieën), en bij een artikel kies je optioneel een derde categorie. Meer dan drie niveaus kan niet.

## Changelog
Melding: TAK-0017. `item_categories` kent hoogstens drie niveaus (geen migratie: `parent_id` volgt het niveau erboven). Een artikel bewaart in `stock_items.category_id` de diepste categorie; subartikelen erven die van de artikelgroep. Beheer: een categorie verhuist alleen binnen zijn niveau, tellingen lopen omhoog door de boom. Artikelformulier en bulk indelen krijgen een optionele derde keuzelijst, het artikelfilter, de Excel-export (kolom Derde categorie) en de import kennen het derde niveau. Webshop en prijsfactor nemen de namen van alle drie de niveaus mee (de diepste in de menuboom wint; staat de derde categorie niet in het menu, dan blijft het artikel onder de tweede staan en wordt de menu-indeling niet aangeraakt); vrachtregels erven van tweede en hoofdcategorie.
