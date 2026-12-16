# Spamvelden van de Node-shop verplicht in de API (Melding: TAK-0063)

1. **Wat er staat:** de Node-shop zet in Registreren, Planner-aanmelding, Wachtwoord vergeten en Afrekenen een verborgen veld `opened` en stuurt `website` (leeg) en `form_ms` naar de API. De API (`SpamGuard`) eist nu de invultijd op `shop/account/register`, `shop/account/password/forgot` en de gastbestelling (`shop/orders`): zonder `form_ms` of sneller dan 2,5 s volgt 422 `too_fast`.
2. **Wat nog niet:** het captchatoken wordt niet doorgestuurd (de shop controleert zijn eigen captcha; een token is één keer geldig). De API-captcha geldt dus nog niet voor deze routes; zodra de Turnstile-sleutels in de API staan kan de shop het token doorsturen en de verificatie aan de API-kant gebeuren. Contactformulier ongewijzigd (stuurde de velden al).
3. **Keuzes van de bouwer:** nieuwe parameter `captchaRequired` op `SpamGuard::check` (volgt `required` als hij ontbreekt).
4. **Handwerk voor de eigenaar:** geen.
