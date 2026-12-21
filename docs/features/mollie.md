# Mollie (online betalen)
Admins enter the Mollie API key and the web address customers return to after paying on their own screen under Beheer > Koppelingen > Mollie; how customers may pay stays under Beheer > Webshop > Betalen.
Where: frontend/src/views/koppelingen/MollieView.vue, backend/app/Domains/Settings/SettingsRegistry.php (`mollieApiKey`, `shopPublicUrl`), backend/app/Domains/Webshop/Orders/MollieGateway.php
ADR: 0046, 0058
