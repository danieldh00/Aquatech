---
titel: Terugzetten uit een back-up en offertes: niets raakt stil kwijt
---

## Nieuws
- [beheer] Zet je één artikel terug uit een back-up, dan krijgt het de kostprijs, transportkosten en onderdelen van die back-up. Kan de samenstelling niet meer, dan zegt het scherm waarom.
- [beheer] Een offerte die je uit een back-up terugzet, krijgt ook haar betaalmomenten terug.
- [offertes.inzien] Een offerte kopiëren lukt nu ook als een eigen betaalmoment intussen uit de instellingen is gehaald.
- [offertes.inzien] Wissel je op de pc tussen Handel en Installatie, dan gaan ook de artikelprijzen van een offerte uit de mobiele app mee.
- [klanten.inzien] Bij het wissen van een klant verdwijnt nu ook de vrije tekst in de posten van een Installatie-offerte. Die tekst staat ook in de inzage-export.

## Changelog
`RecordRestore` removes the live lines before it writes the main row, so the price trigger of composed products no longer replaces
the restored cost price; it checks the composition afterwards and brings `quote_instalments` back. Melding: TAK-0445.
`QuotePersonData` erases and exports the free text of posts and unplaced parts, `InstalmentPlans::store` knows the moments of the
quote a copy was made of, the mobile quote sends `price_manual`, and `DocumentKind::find` filters on the tenant. Melding: TAK-0447.
