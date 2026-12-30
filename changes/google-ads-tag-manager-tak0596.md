---
titel: Google Ads en Tag Manager in de webshop
---

## Nieuws
- [instellingen.inzien] Bij Beheer > Koppelingen > Google en meten vul je de ID's in van Google Analytics, Clarity, Google Ads en Google Tag Manager. Aanzetten doe je bij Beheer > Modules.
- [instellingen.inzien] Bezoekers van de webshop kiezen apart of ze Marketing toestaan. Zonder toestemming laadt er niets. Een bestelling telt één keer als aankoop, zonder klantgegevens.

## Changelog
Google Ads (conversion with label) and Google Tag Manager in the shop behind a new consent category Marketing in `analytiek.js`; with Tag Manager on, the direct Google Ads tag is left out. Automatic user data detection of Google is switched off in the page. New modules `webshop-ads` and `webshop-tagmanager` (off by default). The IDs moved from Beheer > Webshop > Zoekmachines to Beheer > Koppelingen > Google en meten. Cookie and privacy statement and the Content-Security-Policy follow what is on (ADR 0188). Melding: TAK-0596
