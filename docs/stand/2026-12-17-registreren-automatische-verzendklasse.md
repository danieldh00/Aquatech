# Stand 2026-12-17: registreren als bestaande klant, automatische verzendklasse

- **TAK-0152**: oorzaak "Server Error" bij registreren = unieke index `customers_tenant_email_unique`: een klant (aangemaakt of geïmporteerd) met hetzelfde e-mailadres bestond al. Nu: bestaande klant krijgt eigen 'wachtwoord instellen'-mail (409 `customer_invited`), anders 409 `customer_exists`. Nooit koppelen aan het account van de registrant. Geen half aangemaakt account mogelijk (één transactie). Shop-500 toont Nederlandse tekst.
- **TAK-0153**: grenzen per verzendklasse, Automatisch als standaard per artikel en verpakking, reden + "Controleren" bij ontbrekende maten, bulk en Excel `automatisch`, "(Ex. BTW)" bij bedragen.
- Open: lijst/filter "Artikelen zonder maten/gewicht" en kolom in de artikellijst (nice to have) niet gebouwd.
