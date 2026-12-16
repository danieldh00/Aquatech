# Subartikel toevoegen: veldfouten en vrije waarde (Melding: TAK-0136)

1. **Oorzaak:** de server weigerde elke waarde die niet in de lijst van de optie stond met één fout op `values`; het formulier toont alleen fouten onder `values.<optie>`, dus er bleef alleen "Controleer de invoer." over.
2. **Wat nu:** een nieuwe waarde mag (de groep leert hem), een ontbrekende waarde of dubbele waarde geeft een fout op `values.<optie>`, het formulier toont elke fout met veldnaam. Diameter en Draadmaat alleen bij een groep met soort.
3. **Hergebruik:** `fieldErrorText` (utils) is bedoeld voor ook het kopieerformulier van TAK-0137.
4. **Handwerk voor de eigenaar:** geen.
