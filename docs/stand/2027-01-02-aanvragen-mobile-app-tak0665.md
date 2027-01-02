# Aanvragen and website figures in the mobile app

Melding: TAK-0665

1. **What is there:** `/pwa/aanvragen` (both sites), `/pwa/aanvragen/:id` (conversation, reply, status, handler) and `/pwa/websitecijfers`. A push notification for a new aanvraag. A reply carries an idempotency key.
2. **Not yet:** linking a customer, editing the note and lessons stay on the pc.
3. **Choices:** Aanvragen uses the existing right `mobiel.klanten`, because aanvragen follow the domain klanten on the pc too. The figures have the new right `mobiel.rapportages`; the fixed admin role has it without a migration. Both screens reuse the components of the pc.
4. **For the owner:** give `mobiel.rapportages` to other roles that should see the figures on the phone.
