# Zakelijke aanvraag: spamcontrole en antwoordmail (Melding: TAK-0064)

1. **Wat er staat:** `POST /api/shop/account/business-request` gaat door `SpamGuard` (actie `business_request`, `form_ms` verplicht, geen captchatoken). De Node-shop stuurt `website` en `form_ms` mee. Goedkeuren of afwijzen op de klantkaart (`business_decision`) mailt de klant (`BusinessDecisionMail`), alleen als er een open aanvraag was en mail is ingesteld. De mail naar het bedrijf bij een aanvraag bestond al (registratie en Mijn account).
2. **Wat nog niet:** de oude app mailde de klant niet bij goedkeuren of afwijzen; de teksten zijn nieuw (`lang/nl/webshop.php`, `mail_business_*`).
3. **Keuzes van de bouwer:** geen link in de antwoordmail; geen mail als een beheerder de groep zonder aanvraag wijzigt.
4. **Uitrol:** Node-shop-image eerst of tegelijk met de API, anders weigert de API het formulier (`too_fast`).
5. **Handwerk voor de eigenaar:** geen.
