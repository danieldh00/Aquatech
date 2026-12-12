---
titel: Elke verpakking heeft een eigen pagina in de webshop
---

## Nieuws
- [beheer] Een verpakking (bijvoorbeeld Doos 12 st) heeft nu een eigen link in de webshop. Handig om te delen en voor zoekmachines. Kies je een verpakking in de keuzelijst, dan ga je naar die link.

## Changelog
Melding: TAK-0025. Verpakkingspagina `product/<slug>/<verpakking>/` (`router.get(['/product/:slug', '/product/:slug/:pack'])`): dezelfde productpagina met de verpakking gekozen, eigen titel, omschrijving, canonical, breadcrumb en JSON-LD (prijs en voorraad van de verpakking). Onbekende of voor de bezoeker verborgen verpakking = 404. `?p=<verpakking>` blijft werken en krijgt de canonical van het eigen adres. De keuzelijst op de productpagina gaat naar het eigen adres (`data-href`, zonder script blijft Kies met `?p=` werken). Sitemap: verpakkingen voor iedereen (`data.publicPackagingsOf`, alleen met bestellen aan). Webadres: `Seo.packSegmentOf`.
