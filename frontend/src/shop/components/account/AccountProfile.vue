<script setup lang="ts">
// Mijn profiel of a webshop customer (Melding: TAK-0172): name and phone, a new e-mail address and a new password.
// Plain HTML forms that post to the page itself; Laravel (ProfilePageController) checks and saves everything and
// draws this page again with the error, or redirects with a notice. Only the shared account classes of the shop.
import AccountField from './AccountField.vue'
import type { AccountPageContent } from '../../model'
import { useShop } from '../../context'

defineProps<{ page: Extract<AccountPageContent, { kind: 'profile' }> }>()
const { root } = useShop()
</script>

<template>
  <section class="account-card profile-card"><h1>Mijn profiel</h1>
    <p v-if="page.notice" class="form-info" role="status">{{ page.notice }}</p>

    <div class="profile-grid">
    <div class="profile-block">
    <h2>Gegevens</h2>
    <p v-if="page.form === 'gegevens' && page.error" class="form-error" role="alert">{{ page.error }}</p>
    <form method="post" action="./" class="account-form">
      <input type="hidden" name="actie" value="gegevens">
      <AccountField name="naam" label="Naam" :value="page.name" autocomplete="name" />
      <AccountField name="telefoon" label="Telefoonnummer" type="tel" :value="page.phone" autocomplete="tel" :required="false" hint="Niet verplicht. Handig als we je willen bellen over een bestelling." />
      <button class="button" type="submit">Gegevens opslaan</button>
    </form>

    </div>
    <div class="profile-block">
    <h2>E-mailadres</h2>
    <p>Je huidige e-mailadres is <strong>{{ page.email }}</strong>{{ page.emailVerified ? '' : ' (nog niet bevestigd)' }}. Hiermee log je in en hierheen sturen we je bestellingen en facturen.</p>
    <p v-if="page.form === 'e-mail' && page.error" class="form-error" role="alert">{{ page.error }}</p>
    <form method="post" action="./" class="account-form">
      <input type="hidden" name="actie" value="e-mail">
      <AccountField name="email" label="Nieuw e-mailadres" type="email" :value="page.newEmail" autocomplete="email" hint="We sturen een bevestigingslink naar het nieuwe adres. Pas na bevestiging verandert het." />
      <AccountField name="huidig_wachtwoord" label="Huidig wachtwoord" type="password" autocomplete="current-password" />
      <button class="button" type="submit">E-mailadres wijzigen</button>
    </form>

    </div>
    <div class="profile-block">
    <h2>Wachtwoord</h2>
    <p v-if="page.form === 'wachtwoord' && page.error" class="form-error" role="alert">{{ page.error }}</p>
    <form method="post" action="./" class="account-form">
      <input type="hidden" name="actie" value="wachtwoord">
      <AccountField name="huidig_wachtwoord" label="Huidig wachtwoord" type="password" autocomplete="current-password" />
      <AccountField name="wachtwoord" label="Nieuw wachtwoord" type="password" autocomplete="new-password" hint="Minimaal 12 tekens. Je wordt op je andere apparaten uitgelogd." />
      <AccountField name="wachtwoord2" label="Nieuw wachtwoord herhalen" type="password" autocomplete="new-password" />
      <button class="button" type="submit">Wachtwoord wijzigen</button>
    </form>

    </div>
    </div>

    <p class="account-aside"><a :href="`${root}account/`">Terug naar mijn account</a></p>
  </section>
</template>
