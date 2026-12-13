---
titel: Specificaties van een artikel uit de PDF's lezen
---

## Nieuws
- Bij een artikel met PDF's staat de knop "Specificaties uit PDF lezen". De AI van je organisatie leest de technische kenmerken (werkdruk, aansluiting, materiaal) uit de PDF's. Alleen wat letterlijk in het document staat en nog niet bij het artikel staat wordt toegevoegd; eigen specificaties blijven altijd staan.

## Changelog
Artikelen: POST /api/articles/{article}/documents/specs (recht voorraad), eigen API-sleutel van de organisatie, deelt het dagelijkse AI-maximum, verbruik als "Specificaties uit PDF lezen" in AI-kosten. Een kenmerk telt alleen met bronbestand, bronzin en de getallen uit die zin.
