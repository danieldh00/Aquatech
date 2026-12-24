# Mollie (online betalen)
Admins enter the Mollie API key and the web address customers return to after paying on Beheer > Koppelingen > Betalen (Mollie), tab Mollie; how customers may pay is on the tab Betalen next to it (Melding: TAK-0471).
Where: frontend/src/views/webshop/BetalenView.vue, frontend/src/views/koppelingen/MollieView.vue, backend/app/Domains/Settings/SettingsRegistry.php (`mollieApiKey`, `shopPublicUrl`), backend/app/Domains/Webshop/Orders/MollieGateway.php
ADR: 0046, 0058
