---
titel: Microsoft 365-mail weer automatisch inrichten
---

## Nieuws
- [beheer] Microsoft 365 (mail) staat nu onder Beheer > Koppelingen. Met *Automatisch inrichten met Microsoft* log je in met een Microsoft-beheerdersaccount; de app maakt dan zelf de app-registratie, de machtiging Mail.Send en het clientgeheim aan. Zelf een app-registratie maken in Entra is niet meer nodig.
- [beheer] De AI-sleutel (met *Sleutel testen*, modellen en limieten) staat nu onder Beheer > Koppelingen > AI-sleutel.

## Changelog
- Nieuwe stack: automatische Graph-inrichting overgenomen uit de oude app (`hub/backend/src/platform/mail-graph-setup.js`): `POST /api/admin/mail/graph-setup`, `POST …/{id}/poll`, `DELETE …/{id}` (recht `beheer`, limieten 10/uur en 30/min). Device code flow met de openbare client "Microsoft Graph Command Line Tools"; maakt app "AquaTech Hub mail" (tag `aquatech-hub-mail`, een app met dezelfde naam zonder tag wordt niet aangeraakt), app-identiteit, Mail.Send (toepassing) en een clientgeheim van 12 maanden. Sessie versleuteld in de cache (max. 15 min), gebonden aan organisatie en gebruiker; het geheim gaat alleen versleuteld in de instellingen, nooit naar de browser. Audit `mail.graph_setup_done`.
- Frontend: schermen Beheer > Koppelingen > Microsoft 365 (mail) en AI-sleutel; Instellingen toont die velden niet meer. Gedeeld formulier `SettingsForm.vue`. Verwijzingen "Beheer > Instellingen > AI/E-mail" bijgewerkt.
