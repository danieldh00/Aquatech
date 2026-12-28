---
titel: Excel-import, artikelprijzen en vracht betrouwbaarder
---

## Nieuws
- [artikelen.inzien, beheer] Een Excel-bestand dat je in Excel hebt opgeslagen, wordt weer goed ingelezen. Prijzen worden niet meer geweigerd en lange teksten niet meer afgekapt.
- [artikelen.inzien, beheer] Wijzigt iemand anders of een ontvangst een prijs terwijl jij het artikel open hebt? Dan zie je de nieuwe prijs, blijft staan wat je typte, en wordt er niets ongemerkt teruggezet. Dit werkt ook zo bij Prijsfactor en Prijsafspraken.
- [artikelen.inzien, beheer] Het gewicht uit Verzendgegevens blijft staan als je daarna het artikel opslaat.
- [artikelen.inzien, beheer] Prijzen na te kijken werkt ook met meer dan 1.000 voorstellen.
- [voorraad.inzien, beheer] De tellijst uit Excel waarschuwt als er na het maken van de lijst voorraad is geboekt.
- [voorraad.inzien, beheer] Vrachtregels voor containers werken weer nadat je bij Vracht de instellingen hebt opgeslagen.

## Changelog
Excel import and export (Melding: TAK-0522): `XlsxReader` reads numbers in 15 significant digits and texts up to 32,767 characters; count import checks headings and
moved stock; price list up to 5000 rows and ambiguous text prices refused; cost price history and planned prices follow an import; `has_errors` and `useImportFile`.
Articles and prices (Melding: TAK-0525): optimistic checks (409 `changed`) on the article, the price settings and the price groups; `keep-typed.ts` keeps typed fields;
weight, options and specifications are no longer emptied; EAN of 12 and 13 digits match; article codes match without capitals; supplier filter finds groups;
margin on the Kostprijs; freight units keep their key (migration 0670 repairs the rules for containers).
