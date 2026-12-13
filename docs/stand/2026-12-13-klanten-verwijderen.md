# Stand 2026-12-13: Klanten verwijderen

- Bulkactie `delete` op `/api/customers/bulk`: alleen beheerder, wachtwoord opnieuw, per klant beoordeeld.
- Blijft staan (met reden): klant met inlog, gewiste klant, klant waar een document naar verwijst (offerte, werkorder, factuur, bestelling, melding, plan). Verwijst alleen een debiteur-record van de klant naar facturen, dan blijft de klant ook.
- Verwijderd worden samen met de klant: debiteur-records zonder stukken en verzonden herinneringen.
- Verschil met oud: geen aparte TOTP-code; alleen wachtwoord (zoals Wissen op de klantkaart).
