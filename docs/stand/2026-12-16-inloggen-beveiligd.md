# Inloggen: stijgende wachttijd, IPv6 /64, verplicht nieuw wachtwoord (Melding: TAK-0066)

1. **Wat er staat:** na 5 mislukte pogingen per account+bezoeker (20 per bezoeker over alle accounts) volgt een wachttijd die verdubbelt (60 s tot 15 min), 429 `login_delayed`; telling in de cache, vervalt na een uur zonder fouten; een geslaagde login wist de accounttelling. IPv6-adressen tellen per /64 (ook in de limiters per minuut). Gebruikers met `must_change_password` krijgen op alle `api`-routes 403 `password_change_required` behalve `account.me`, `status`, thema; wachtwoord wijzigen en uitloggen blijven open (Fortify). Het wijzigen wist de vlag; de SPA stuurt naar Beveiliging.
2. **Wat nog niet:** de telling zit in de cache van de app (één container); een nieuw account of reset zet de vlag nog alleen via de uitnodiging (die laat de gebruiker zelf een wachtwoord kiezen), dus de poort geldt vooral voor accounts uit de oude app en toekomstige tijdelijke wachtwoorden.
3. **Keuzes van de bouwer:** de wachttijd geldt ook voor het goede wachtwoord (anders lekt het of het raadt goed); een geweigerde poging verlengt de wachttijd niet.
4. **Handwerk voor de eigenaar:** geen.
