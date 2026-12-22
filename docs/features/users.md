# Gebruikers en rollen
Admins add, invite, disable and delete users, let them set their own password from a mailed link, and define roles.
A role has per domain a level (Geen, Inzien, Bewerken, Volledig), extra actions from Bewerken, five groups of sensitive data (purchase prices, margins, costing and profit, sales amounts, customer contact details) and the screens of the mobile app. The editor starts from a template and sums up what the role may do, may not open and does not see. The server leaves out sensitive data everywhere: screens, exports, PDF, mobile app and MCP.
Where: frontend/src/views/GebruikersView.vue, frontend/src/views/WachtwoordInstellenView.vue, frontend/src/views/RollenView.vue, frontend/src/components/team/, frontend/src/components/ui/UiEditArea.vue, backend/app/Domains/Team/ (Rights.php, RoleTemplates.php, SensitiveData.php, Http/), backend/app/Domains/Team/SetPasswordMail.php
ADR: 0013, 0020, 0168
