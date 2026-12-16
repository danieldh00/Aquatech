---
titel: Subartikel toevoegen werkt weer en noemt het veld bij een fout
---

## Nieuws
- [voorraad] Een subartikel toevoegen werkt ook met een nieuwe waarde (bijvoorbeeld een nieuwe maat); de lijst met bestaande waarden is alleen een suggestie.
- [voorraad] Een fout bij Subartikel toevoegen noemt het veld en de reden, en het veld krijgt een rode rand.
- [voorraad] Diameter en Draadmaat staan alleen nog in het formulier bij artikelgroepen met een soort.

## Changelog
Melding: TAK-0136. `StoreSubItemRequest` accepteert een waarde die niet in de lijst van de optie staat en vult de opties van de groep aan (`grownOptions`); fouten staan onder `values.<optie>`. Het formulier toont per veld de reden (`fieldErrorText`).
