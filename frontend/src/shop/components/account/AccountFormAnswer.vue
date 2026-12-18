<script setup lang="ts">
// The two answers of a shop form handled by Laravel instead of a redirect (Melding: TAK-0176): "Pagina niet gevonden"
// (notFoundPage in storefront-pages.js), the neutral page for an order without access (guestNoAccessPage) and, after a
// sign-up whose address still has to be confirmed, "Bevestig je e-mailadres" (checkMailPage, Melding: TAK-0181).
import type { AccountPageContent } from '../../model'

defineProps<{ page: Extract<AccountPageContent, { kind: 'not-found' | 'no-order-access' | 'check-mail' }> }>()
</script>

<template>
  <template v-if="page.kind === 'not-found'"><h1>Pagina niet gevonden</h1><p><a :href="page.home">Terug naar de shop</a></p></template>
  <section v-else-if="page.kind === 'check-mail'" class="account-card"><h1>Bevestig je e-mailadres</h1><p role="status">Je account is aangemaakt. We hebben een bevestigingslink gestuurd naar <strong>{{ page.email }}</strong>.</p>
<p>Open de link in die e-mail; daarna kun je inloggen. Geen mail ontvangen? Kijk ook in je map met ongewenste e-mail, of log in: dan sturen we een nieuwe link.</p><p class="account-aside"><a :href="`${page.home}inloggen/`">Inloggen</a></p></section>
  <section v-else class="account-card"><h1>Bedankt voor je bestelling</h1>
    <p>Om je bestelling te bekijken heb je de persoonlijke link uit de bevestigingsmail nodig. Heb je net betaald? Dan krijg je die mail zodra we je betaling hebben ontvangen. Vragen? Neem dan contact met ons op.</p>
    <div class="account-actions"><a class="button" :href="page.home">Verder winkelen</a><a class="button secondary" :href="`${page.home}inloggen/`">Inloggen</a></div>
  </section>
</template>
