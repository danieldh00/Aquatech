---
titel: Klantgegevens, privacy en toegang nagelopen
---

## Nieuws
- [klanten.inzien] Klant wissen ruimt nu ook vrije teksten op in betaalmomenten, meldingen, gewijzigde bestellingen, inkooporders, transportopdrachten en conceptfacturen, en vindt het beregeningsplan achter een offerte of werkorder. Staat er nog een factuur open, dan zie je dat vooraf.
- [klanten.bewerken] Sla je een klant op die een zakelijk account heeft aangevraagd, dan blijven de bedrijfsnaam en nummers van de aanvraag staan.
- [facturen.inzien] Een factuur zonder klantkaart en zonder e-mailadres komt niet meer terecht bij een debiteur die toevallig dezelfde naam heeft.
- [beheer] Een tekening die iemand zonder account instuurt, valt nu ook onder Gastgegevens en onder de bewaartermijn.
- [beheer] Losse records terugzetten: iets uit de prullenbak komt weer terug, een geaccepteerde offerte houdt haar akkoord, en een gewiste klant komt nooit meer terug.
- [beheer] De mail met een seizoensherinnering heeft een werkende knop naar de contactpagina en een link om de mails te stoppen.
- [beheer] Een beheerder die de uitnodiging nog niet heeft gebruikt, telt niet mee als tweede beheerder.
- Overal uitloggen stopt nu ook de meldingen van de mobiele app op je andere telefoons. Uitloggen via het menu stopt ze op deze telefoon.
- Na vijf foute inlogcodes achter elkaar moet je even wachten en krijg je een mail.
- Een AI-app die dezelfde offerte of werkorder kort na elkaar nog eens wil maken, vraagt eerst of dat klopt. Het koppelscherm zegt nu ook dat een app direct kan boeken.

## Changelog
- Persoonsgegevens: extra velden in `QuotePersonData`, `ServiceRequestPersonData`, `WebshopPersonData`, `InvoicePersonData`, `GuestInvoiceData` en `PlanPersonData`; nieuw `GuestDrawingData` en `PersonDataWarnings`.
- `DebtorRegistry` koppelt op naam alleen nooit aan een debiteur met klantkaart; `UpdateCustomerController` bewaart de gegevens van een open zakelijke aanvraag.
- `RecordRestore`: `never_new`, `undelete` en `customer` per soort record.
- Inloggen: vertraging per account op de tweede stap (`LoginDelay`), mail `WrongCodesMail`, `GuardTwoFactorRoutes` op de Fortify-routes, `AdminGuard::workingAdmins`, `PushDevices::forgetAll`.
- Seizoensherinneringen: getekende afmeldlink `/account/seizoensherinneringen/`.
- MCP: `DuplicateDraft` voor offerte, werkorder en plan omzetten (`ookAlsHetDubbelLijkt`).
- `AppLog`: een databasefout komt zonder query, waarden en argumenten in het serverlog.
- Melding: TAK-0531
