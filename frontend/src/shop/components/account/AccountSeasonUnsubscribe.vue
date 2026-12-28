<script setup lang="ts">
// Stop the seizoensherinneringen with the link from the mail (Melding: TAK-0531). Opening the link changes nothing: the
// button posts the link fields to the page itself (SeasonUnsubscribePageController).
import LinkFields from './LinkFields.vue'
import type { AccountPageContent } from '../../model'
import { useShop } from '../../context'

defineProps<{ page: Extract<AccountPageContent, { kind: 'season-unsubscribe' }> }>()
const { root } = useShop()
</script>

<template>
  <section class="account-card"><h1>Afmelden voor seizoensherinneringen</h1>
    <form v-if="page.state === 'confirm'" method="post" action="./" class="account-form">
      <LinkFields :link="page.link" />
      <p>Wil je geen mail meer krijgen over het opstarten en winterklaar maken van je beregening?</p>
      <button class="button" type="submit">Afmelden</button>
    </form>
    <p v-else-if="page.state === 'done'" class="form-info" role="status">Je bent afgemeld. Je krijgt geen seizoensherinneringen meer. Mails over je bestellingen en afspraken blijf je gewoon krijgen.</p>
    <p v-else-if="page.state === 'limit'" class="form-error" role="alert">Te veel pogingen. Probeer het over een uur opnieuw.</p>
    <p v-else class="form-error" role="alert">Deze link klopt niet. Gebruik de link uit de laatste herinnering, of laat ons via de contactpagina weten dat je geen herinneringen meer wilt.</p>
    <p class="account-aside"><a :href="`${root}contact/`">Naar de contactpagina</a></p>
  </section>
</template>
