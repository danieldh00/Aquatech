<script setup lang="ts">
// Confirm a new e-mail address with the link from the mail (Melding: TAK-0172). Opening the link changes nothing: the
// button posts the link fields to the page itself (EmailChangePageController), which changes the address.
import LinkFields from './LinkFields.vue'
import type { AccountPageContent } from '../../model'
import { useShop } from '../../context'

defineProps<{ page: Extract<AccountPageContent, { kind: 'email-change' }> }>()
const { root } = useShop()
</script>

<template>
  <section class="account-card"><h1>Nieuw e-mailadres bevestigen</h1>
    <form v-if="page.state === 'confirm'" method="post" action="./" class="account-form">
      <LinkFields :link="page.link" />
      <p>Wil je het e-mailadres van je account wijzigen naar <strong>{{ page.email }}</strong>?</p>
      <button class="button" type="submit">E-mailadres bevestigen</button>
    </form>
    <template v-else-if="page.state === 'done'"><p class="form-info" role="status">Je e-mailadres is gewijzigd naar <strong>{{ page.email }}</strong>. Log voortaan in met dit adres.</p></template>
    <p v-else-if="page.state === 'taken'" class="form-error" role="alert">Er is inmiddels al een account met dit e-mailadres. Kies in Mijn profiel een ander adres.</p>
    <p v-else-if="page.state === 'limit'" class="form-error" role="alert">Te veel pogingen. Probeer het over een uur opnieuw.</p>
    <p v-else class="form-error" role="alert">Deze link werkt niet meer. Hij is verlopen, al gebruikt of je e-mailadres is intussen gewijzigd. Vraag in Mijn profiel een nieuwe link aan.</p>
    <p class="account-aside"><a :href="`${root}account/profiel/`">Naar mijn profiel</a></p>
  </section>
</template>
