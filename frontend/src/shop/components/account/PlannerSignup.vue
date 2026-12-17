<script setup lang="ts">
// The planner sign-up page (plannerPage() in storefront-account-pages.js, Melding: TAK-0179): a free account and straight
// on to the planner. Only draws the view model; the form goes to the storefront, which registers the account.
import AccountField from './AccountField.vue'
import CaptchaFields from '../CaptchaFields.vue'
import type { AccountPageContent } from '../../model'
import { useShop } from '../../context'

defineProps<{ page: Extract<AccountPageContent, { kind: 'planner' }> }>()
const { root } = useShop()
</script>

<template>
  <section class="account-card"><h1>{{ page.heading }}</h1>
    <p>Ontwerp je eigen tuinberegening in de planner. Maak even een gratis account, dan ben je er zo.</p>
    <p v-if="page.error" class="form-error" role="alert">{{ page.error }}</p>
    <form method="post" action="./" class="account-form">
      <AccountField name="displayName" label="Naam" :value="page.displayName" autocomplete="name" />
      <AccountField name="email" label="E-mailadres" type="email" :value="page.email" autocomplete="email" />
      <AccountField name="password" label="Wachtwoord" type="password" autocomplete="new-password" hint="Minimaal 12 tekens." />
      <input class="trap" name="website" tabindex="-1" autocomplete="off" aria-hidden="true">
      <input type="hidden" name="opened" :value="page.opened">
      <CaptchaFields action="planner_signup" />
      <button class="button" type="submit">Account maken en naar de planner</button>
    </form>
    <p class="account-aside">Al een account? <a :href="`${root}inloggen/?volgende=planner`">Log in</a>.</p>
  </section>
</template>
