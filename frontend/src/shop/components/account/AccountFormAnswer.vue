<script setup lang="ts">
// The two answers of a shop form handled by Laravel instead of a redirect (Melding: TAK-0176): "Pagina niet gevonden"
// (notFoundPage in storefront-pages.js) and the neutral page for an order without access (guestNoAccessPage).
import type { AccountPageContent } from '../../model'

defineProps<{ page: Extract<AccountPageContent, { kind: 'not-found' | 'no-order-access' }> }>()
</script>

<template>
  <template v-if="page.kind === 'not-found'"><h1>Pagina niet gevonden</h1><p><a :href="page.home">Terug naar de shop</a></p></template>
  <section v-else class="account-card"><h1>Bedankt voor je bestelling</h1>
    <p>Om je bestelling te bekijken heb je de persoonlijke link uit de bevestigingsmail nodig. Heb je net betaald? Dan krijg je die mail zodra we je betaling hebben ontvangen. Vragen? Neem dan contact met ons op.</p>
    <div class="account-actions"><a class="button" :href="page.home">Verder winkelen</a><a class="button secondary" :href="`${page.home}inloggen/`">Inloggen</a></div>
  </section>
</template>
