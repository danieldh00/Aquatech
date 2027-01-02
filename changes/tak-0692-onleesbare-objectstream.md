---
titel: PDF's die niet volledig te lezen zijn
---

## Nieuws

## Changelog
`PdfReader` weigert een PDF met een objectstream die niet uit te pakken is (ASCII85Decode, ASCIIHexDecode of DecodeParms) in plaats van de objecten daarin stil weg te laten. Zo'n PDF krijgt de bestaande melding dat hij niet kan worden gelezen en het origineel blijft bewaard. Melding: TAK-0692.
