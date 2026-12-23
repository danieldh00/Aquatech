<script setup lang="ts">
// Mijn account (accountPage() in storefront-account-pages.js): who is logged in, the e-mail and business blocks and
// the buttons to orders, project lists, quotes and Mijn profiel (customers: in the shop, TAK-0172; staff: the planner and
// the profile in the app).
import BusinessFields from './BusinessFields.vue'
import type { AccountPageContent } from '../../model'
import { useShop } from '../../context'

defineProps<{ page: Extract<AccountPageContent, { kind: 'account' }> }>()
const { root } = useShop()
</script>

<template>
  <section class="account-card"><h1>Mijn account</h1>
    <p>Ingelogd als <strong>{{ page.displayName }}</strong> ({{ page.username }}{{ page.email && page.email !== page.username ? `, ${page.email}` : '' }}).</p>
    <p v-if="page.verification.kind === 'verified'" class="note">{{ page.verification.verified ? 'Bedankt, ' : '' }}je e-mailadres is bevestigd.</p>
    <div v-else-if="page.verification.kind === 'resend'" class="business-status"><p v-if="page.verification.sent === 'ja'" class="note" role="status">We hebben een nieuwe bevestigingsmail gestuurd.</p><p v-else-if="page.verification.sent === 'nee'" class="form-error" role="alert">Er is net al een mail verstuurd. Probeer het later opnieuw.</p><p v-else-if="page.verification.sent === 'limiet'" class="form-error" role="alert">Je hebt te vaak een bevestigingsmail gevraagd. Probeer het over een uur opnieuw.</p><form method="post" :action="`${root}account/bevestigen/`"><p>Je e-mailadres is nog niet bevestigd. Klik op de link in de mail die we stuurden. <button class="button secondary" type="submit">Mail opnieuw sturen</button></p></form></div>
    <div v-if="page.business.kind === 'business'" class="business-status"><p><strong>Zakelijk account</strong>{{ page.business.details ? `: ${page.business.details}` : '' }}. Je ziet prijzen excl. btw.</p></div>
    <div v-else-if="page.business.kind === 'pending'" class="business-status"><p>{{ page.business.requested ? 'Bedankt! ' : '' }}Je aanvraag voor een zakelijk account wordt beoordeeld. Je hoort van ons zodra het is goedgekeurd; tot die tijd zie je de prijzen incl. btw.</p></div>
    <details v-else-if="page.business.kind === 'form'" class="business-request" :open="Boolean(page.business.error)"><summary>Zakelijk bestellen? Vraag een zakelijk account aan</summary>
      <p v-if="page.business.error" class="form-error" role="alert">{{ page.business.error }}</p>
      <form method="post" :action="`${root}account/zakelijk/`" class="account-form">
        <input type="hidden" name="opened" :value="page.business.opened">
        <BusinessFields :values="page.business.values" />
        <template v-if="page.business.viesName">
          <p class="form-error" role="alert">Bij dit btw-nummer hoort volgens VIES (de btw-database van de EU) de naam <strong>{{ page.business.viesName }}</strong>. Jij vulde <strong>{{ page.business.values.companyName }}</strong> in. Welke naam wil je gebruiken?</p>
          <button class="button secondary" type="submit" name="viesChoice" value="keep">Mijn eigen naam houden</button>
          <button class="button" type="submit" name="viesChoice" value="vies">Voorgestelde bedrijfsnaam gebruiken</button>
        </template>
        <button v-else class="button" type="submit">Aanvragen</button>
      </form></details>
    <div class="account-actions">
      <a v-if="page.orders" class="button" :href="`${root}bestellingen/`">Mijn bestellingen</a>
      <a v-if="page.projectLists" class="button" href="projectlijsten/">Projectlijsten</a>
      <a v-if="page.shopQuotes" class="button" href="offertes/">Offertes</a>
      <template v-if="page.appLinks">
        <a class="button" :href="`${root}app/beregening/`">Naar de planner</a>
        <a class="button secondary" :href="`${root}app/profiel/`">Mijn profiel</a>
      </template>
      <a v-else class="button secondary" href="profiel/">Mijn profiel</a>
    </div>
    <form method="post" :action="`${root}uitloggen/`"><button class="button secondary" type="submit">Uitloggen</button></form>
  </section>
</template>
