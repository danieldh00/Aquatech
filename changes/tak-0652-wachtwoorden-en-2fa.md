---
titel: Veiliger inloggen
bump: minor
---

## Nieuws
- [klanten.inzien, offertes.inzien, verkooporders.inzien, facturen.inzien, beheer] Werk je met klanten, offertes, verkooporders of facturen? Dan stel je eenmalig tweestapsverificatie in. De app brengt je er vanzelf heen: scan de code met een app zoals Microsoft Authenticator en vul de code in. Daarna log je in met je wachtwoord en een code.
- Monteurs en magazijnmedewerkers loggen in met alleen hun wachtwoord.
- Een nieuw wachtwoord dat bekend is uit een datalek, wordt geweigerd.

## Changelog
- Tweestapsverificatie is verplicht met elk recht op klanten, offertes, verkooporders of facturen, ook als alleen die persoon het heeft; wie werkorders uitvoert mag klanten bekijken zonder (ADR 0198). Instellen beëindigt de andere aanmeldingen van het account. (Melding: TAK-0653)
- De controle op gelekte wachtwoorden bereikt haar dienst nu ook op de servers, en de rooktest bewaakt dat. Een e-mailadres van een winkelaccount geldt pas als bevestigd na bewijs. Een test bewaakt de lijst van routes zonder inloggen. (Melding: TAK-0652)
- De link in de mail van een gastbestelling werkt tot 2 jaar na de bestelling. Overgenomen teksten van de website worden na de controle opgeschoond. De controle op geheimen kijkt ook in de tests. Dependabot houdt Docker-images en GitHub Actions bij. (Melding: TAK-0654)
