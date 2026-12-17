---
titel: Prijzen incl. of excl. btw wisselen in de webshop zonder de pagina te herladen
---

## Nieuws
- Webshop (nieuwe techniek): klik je op Incl. of Excl. btw, dan veranderen de prijzen meteen en laadt de pagina niet meer opnieuw. Je keuze wordt nog steeds onthouden voor de volgende pagina.

## Changelog
- New shop script `btw-wissel.js` (Melding: TAK-0173): a click on the VAT switch stores the choice through the same `btw/incl|excl/` link (cookie stays the only source, `redirect: manual`), fetches the current page again and morphs only the differences into the page (new parts are added, vanished VAT parts removed, nodes added by other scripts stay), so scroll, typed input and the other scripts stay. The sub-article and packaging selects get a `change` event to recompute. Without script, with a modified click or on any error the link works as before. Only the new shop head loads it; the DOM comparison tests ignore this one script tag. Test `vat-switch.test.ts`.
