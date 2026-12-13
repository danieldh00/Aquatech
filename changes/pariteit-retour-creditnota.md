---
titel: Retourmail noemt weer het nummer van de creditnota
---

## Nieuws
- [beheer] Als een retour is afgehandeld, noemt de mail aan de klant weer het nummer van de creditnota ("Je creditnota … is aangemaakt"), net als in de oude webshop.

## Changelog
- De afhandelmail van een retour gaat niet meer direct na het afronden, maar uit `CreditCompletedWebReturn` nadat de creditnota is gemaakt (of niet nodig is); zo staat het nummer erin. Lukt crediteren na alle pogingen niet, dan gaat de mail toch (`failed`), zonder nummer.
- Test: `WebReturnCreditTest` (mail met creditnotanummer; zonder definitieve factuur "Je ontvangt de creditnota van ons").
