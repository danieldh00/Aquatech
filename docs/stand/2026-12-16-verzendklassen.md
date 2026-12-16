# Verzendklassen, deel 1 (Melding: TAK-0080)

- **Wat er staat:** tabel en beheer van verzendklassen op Beheer > Webshop > Verzenden (tarief, drempel per klanttype, alleen afhalen, Waddeneilanden, volgorde), eilandpostcodes, standaardklasse per categorie, blok Verzending (webshop) op het artikel (klasse, aantalgrens, klasse per verpakking), rekenkern `ClassResolver` + `ClassShipping` met tests.
- **Wat nog niet:** winkelwagen/afrekenen in de shop, verzendregel op offertes en handmatige bestellingen, bulk bewerken en Excel, filter/kolom in de artikellijst.
- **Keuzes van de bouwer:** klassen op het bestaande Verzenden-scherm in plaats van een nieuw scherm Verkoop > Verzending (één systeem, hoofdbundel); klasse per verpakking in het artikelblok in plaats van een kolom in Verpakkingen (de verpakkingenlijst wordt bij opslaan vervangen); alleen Nederland; wagen zonder klasse rekent zoals nu (ADR 0152).
- **Handwerk voor de eigenaar:** de voorbeeldbedragen van de startset nalopen en klassen aan categorieën koppelen.
