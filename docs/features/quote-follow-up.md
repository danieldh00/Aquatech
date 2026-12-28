# Offerte-opvolging
Quotes without a reaction get an automatic reminder mail after a set number of days.
Where: frontend/src/views/OfferteOpvolgingView.vue, backend/app/Domains/Quotes/FollowUp/
ADR: 0133
The text is a mail template per kind (Beheer > Huisstijl > Mail-opmaak > Mailteksten, see mail-layout.md).
The quote shows the last and the next reminder and can switch them off for itself (`quotes.followup_off`, `PUT /api/quotes/{id}/follow-up`; Melding: TAK-0541).
