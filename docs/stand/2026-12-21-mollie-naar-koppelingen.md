# Mollie moved to Beheer > Koppelingen (Melding: TAK-0328)

1. **What is there:** screen Beheer > Koppelingen > Mollie (`frontend/src/views/koppelingen/MollieView.vue`) with the
   Mollie API key and the shop web address; removed from Instellingen. Menu item + search words, module gate `webshop`,
   e2e screen entry, unit tests, feature doc `docs/features/mollie.md`.
2. **What not:** no backend change: the settings keep their keys (`mollieApiKey`, `shopPublicUrl`), so stored values keep
   working without a migration. Payment flow, webhook and Mollie API logic untouched.
3. **Builder's choices:** the "status" asked for is the existing secret display ("Ingesteld (…xxxx)" / not set) of the
   shared settings form; no extra connection test, since that would call Mollie (out of scope).
