---
titel: Pakbon niet per ongeluk dubbel inboeken
---

## Nieuws

- Bij direct inboeken van een pakbon of factuur waarschuwt de app nu als hetzelfde documentnummer van dezelfde leverancier al is ingeboekt, en een herhaalde klik boekt nooit dubbel. [voorraad]

## Changelog

- TE-09: `createReceived` weigert een gelijk documentnummer van dezelfde leverancier met 409 `duplicate_document` (`allowDuplicate: true` bevestigt); het scherm stuurt een `Idempotency-Key` per inboekpoging mee.
