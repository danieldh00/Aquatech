---
titel: Offline tellen houdt het echte telmoment
---

## Nieuws

- Een telling die zonder verbinding is ingevoerd, bewaart nu het moment waarop er geteld is, niet het moment van synchroniseren. Pickers en ontvangsten tussen tellen en synchroniseren zetten de correctie bij het afsluiten daardoor niet meer scheef. [voorraad]

## Changelog

- FU-35: het scherm stuurt `countedAt` mee; de server begrenst dat tot het bevriezen en nu (`record` in stock-counts.js).
