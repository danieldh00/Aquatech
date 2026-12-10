---
titel: Leveranciers met adres, financiële gegevens en contactpersonen
---

## Nieuws
- [voorraad] Leveranciers hebben nu een eigen leverancierscode, een volledig adres, aparte e-mailadressen (algemeen en voor bestellingen), financiële gegevens, leveringscondities (productie- en transporttijd, Incoterm, franco-grens) en meerdere contactpersonen met functie.
- [voorraad] Een leverancier opslaan kan alleen met naam, land, valuta en het e-mailadres voor bestellingen. Inkooporders gaan naar dat bestel-e-mailadres.

## Changelog
Melding: TAK-0012. Migratie 115: kolommen op `suppliers` (code, website, postcode, plaats, land, ophaaladres, bestel-e-mail, taal, KvK, btw, bank, IBAN, BIC, crediteurnummer, valuta, betaaltermijn, vooruitbetaling, aanbetaling, minimaal bestelbedrag, productie- en transporttijd, Incoterm, franco-grens, klantnummer) en de tabel `supplier_contacts`. Het bestaande veld `address` blijft het veld straat; bestaande leveranciers krijgen een code, land Nederland, valuta EUR, het algemene e-mailadres als bestel-e-mailadres en hun contactpersoon als eerste regel. `sanitizeSupplier` controleert de velden; zonder die velden in de aanroep (MCP, import, testdata) gelden de standaarden. Inkooporder-mail gebruikt `orderEmail` vóór `email`. Frontend: formulier in blokken met een tabel voor contactpersonen.
