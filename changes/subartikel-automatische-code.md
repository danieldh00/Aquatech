---
titel: Subartikel van een groep zonder soort krijgt automatisch een code
---

## Nieuws
- [voorraad] Een subartikel toevoegen aan een groep zonder soort hoeft geen code meer: leeg laten geeft groepscode-waarde, bijvoorbeeld GRP-16.

## Changelog
`StoreSubItemRequest::proposedCode` stelt `<groepscode>-<waarden>` voor als er geen code is getypt; een uitgegeven code verandert nooit (Melding: TAK-0119).
