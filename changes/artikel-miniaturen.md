---
titel: Artikelafbeeldingen uploaden en miniaturen
---

## Nieuws
- [voorraad] Een afbeelding of PDF bij een artikel uploaden werkt weer: het bestand ging onder de verkeerde naam naar de server.
- [voorraad] De webshopkaartjes krijgen kleine afbeeldingen. Nieuwe afbeeldingen krijgen er automatisch een; voor bestaande staat onder Artikelen > Import en export de knop Miniaturen aanmaken.

## Changelog
Fix: de frontend stuurde het bestand in het veld `file`, de server leest `image` of `document`. Nieuw: kolom `article_images.thumb` (migratie 0605, versleuteld), optionele `thumb` bij `POST /api/articles/{article}/image`, `PUT /api/articles/{article}/image/thumb`, `GET /api/articles/image-thumbs`; de shopafbeelding geeft met `?size=klein` de miniatuur. De miniatuur wordt in de browser gemaakt (WebP of JPEG, hoogstens 480 px en 100 kB; de server heeft geen beeldbibliotheek).
