---
titel: Nieuw artikel met alle velden in één keer
---

## Nieuws
- [voorraad] Bij "+ Artikel" vul je nu alles in één keer in: ook de webshopgegevens (categorie, titel, omschrijving, specificaties, levermethodes en levertijd), de afbeelding en de PDF's. Na het opslaan blijf je in het scherm van het artikel.

## Changelog
Melding: TAK-0004. Het formulier "Nieuw voorraadartikel" (`#new-form`) is vervangen door een nieuw-modus van het artikelscherm (`#edit-form`, klasse `is-new` op `#v-item`, adres `?nieuw=1`): één formulier voor nieuw en bewerken (`itemFields` in artikelen.js). Blokken die een bestaand artikel nodig hebben (leveranciers, verpakkingen doos/pallet, subartikelen, Past bij, mutaties) staan pas na opslaan open. De gekozen afbeelding en PDF's worden vastgehouden en direct na `POST /api/stock/items` geüpload (`ArtikelenNew.create`, `ArtikelenDocuments.uploadPending`). Geen backendwijziging.
