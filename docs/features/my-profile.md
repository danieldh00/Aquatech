# Mijn profiel
Every user edits their own name, e-mail, phone and start page, changes the password, manages two-step verification and ends other sessions.
Where: frontend/src/views/ProfielView.vue, backend/app/Domains/Account/ProfileController.php, frontend/src/components/security/
ADR: 0133, 0147
The card Microsoft-account links the own account for signing in (Melding: TAK-0574): see login-with-microsoft.md.
Until a new user has chosen a first own password, a notice at the top says so and the buttons follow the fields directly; the notice keeps 16 px from the cards (Melding: TAK-0430).
