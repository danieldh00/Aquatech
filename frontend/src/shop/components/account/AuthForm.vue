<script setup lang="ts">
// The account pages with one form (formPage() in storefront-account-pages.js): log in, register, forgotten password,
// new password and confirm e-mail address. Only draws the view model; every check happens in the old storefront,
// which also receives the form (nginx sends every POST there).
import AccountField from './AccountField.vue'
import BusinessFields from './BusinessFields.vue'
import CaptchaFields from '../CaptchaFields.vue'
import LinkFields from './LinkFields.vue'
import type { AccountPageContent } from '../../model'
import { useShop } from '../../context'

type FormContent = Extract<AccountPageContent, { kind: 'login' | 'register' | 'forgot' | 'reset' | 'verify' }>
defineProps<{ page: FormContent }>()
const { root } = useShop()
</script>

<template>
  <section class="account-card"><h1>{{ page.heading }}</h1>
    <template v-if="page.kind === 'login'">
      <p v-if="page.error" class="form-error" role="alert">{{ page.error }}</p>
      <form method="post" action="./" class="account-form">
        <input v-if="page.next" type="hidden" name="volgende" :value="page.next">
        <AccountField name="login" label="E-mailadres of gebruikersnaam" :value="page.login" autocomplete="username" />
        <AccountField name="password" label="Wachtwoord" type="password" autocomplete="current-password" />
        <CaptchaFields action="login" />
        <button class="button" type="submit">Inloggen</button>
      </form>
      <p class="account-aside"><a :href="`${root}wachtwoord-vergeten/`">Wachtwoord vergeten?</a> Nog geen account? <a :href="`${root}registreren/`">Registreer je</a>. Je account werkt ook in de planner en het klantportaal.</p>
    </template>
    <template v-else-if="page.kind === 'register'">
      <p v-if="page.error" class="form-error" role="alert">{{ page.error }}</p>
      <form method="post" action="./" class="account-form">
        <input v-if="page.next" type="hidden" name="volgende" :value="page.next">
        <AccountField name="displayName" label="Naam" :value="page.displayName" autocomplete="name" />
        <AccountField name="email" label="E-mailadres" type="email" :value="page.email" autocomplete="email" />
        <AccountField name="password" label="Wachtwoord" type="password" autocomplete="new-password" hint="Minimaal 12 tekens." />
        <AccountField name="password2" label="Wachtwoord herhalen" type="password" autocomplete="new-password" />
        <fieldset class="business-fields"><legend>Zakelijke klant</legend>
          <label class="check"><input type="checkbox" name="business" value="1" :checked="page.business"> Ik bestel zakelijk (prijzen excl. btw)</label>
          <p class="note">Vink dit aan en vul de bedrijfsgegevens in. Na controle door AquaTech Service zie je overal prijzen excl. btw. Tot die tijd bestel je als particulier.</p>
          <BusinessFields :values="page.values" :required="false" />
        </fieldset>
        <input class="trap" name="website" tabindex="-1" autocomplete="off" aria-hidden="true">
        <input type="hidden" name="opened" :value="page.opened">
        <CaptchaFields action="register" />
        <button class="button" type="submit">Account maken</button>
      </form>
      <p class="account-aside">Al een account? <a :href="`${root}account/`">Log in</a>. Met je account kun je ook je tuin ontwerpen in de planner.</p>
    </template>
    <template v-else-if="page.kind === 'forgot'">
      <p v-if="page.sent" role="status">Als er een account met dit e-mailadres is, krijg je binnen een paar minuten een mail met een link om een nieuw wachtwoord te kiezen. De link werkt één uur. Kijk ook in je map met ongewenste mail.</p>
      <template v-else>
        <p>Vul het e-mailadres van je account in. Je krijgt een mail met een link om een nieuw wachtwoord te kiezen.</p>
        <p v-if="page.error" class="form-error" role="alert">{{ page.error }}</p>
        <form method="post" action="./" class="account-form">
          <AccountField name="email" label="E-mailadres" type="email" :value="page.email" autocomplete="email" />
          <input class="trap" name="website" tabindex="-1" autocomplete="off" aria-hidden="true">
          <input type="hidden" name="opened" :value="page.opened">
          <CaptchaFields action="forgot_password" />
          <button class="button" type="submit">Stuur de link</button>
        </form>
      </template>
      <p class="account-aside">Weet je het weer? <a :href="`${root}inloggen/`">Log in</a>.</p>
    </template>
    <template v-else-if="page.kind === 'reset'">
      <template v-if="page.done"><p role="status">Je wachtwoord is gewijzigd. Je bent op al je apparaten uitgelogd; log in met je nieuwe wachtwoord.</p><p><a class="button" :href="`${root}inloggen/`">Inloggen</a></p></template>
      <template v-else-if="page.expired"><p class="form-error" role="alert">{{ page.error }}</p><p><a class="button" :href="`${root}wachtwoord-vergeten/`">Nieuwe link aanvragen</a></p></template>
      <template v-else>
        <p v-if="page.error" class="form-error" role="alert">{{ page.error }}</p>
        <form method="post" action="./" class="account-form" :data-token-form="page.link ? undefined : ''">
          <LinkFields :link="page.link" />
          <AccountField name="password" label="Nieuw wachtwoord" type="password" autocomplete="new-password" hint="Minimaal 12 tekens." />
          <AccountField name="password2" label="Nieuw wachtwoord herhalen" type="password" autocomplete="new-password" />
          <button class="button" type="submit">Wachtwoord opslaan</button>
        </form>
      </template>
      <p class="account-aside">Werkt de link niet meer? <a :href="`${root}wachtwoord-vergeten/`">Vraag een nieuwe aan</a>.</p>
    </template>
    <template v-else>
      <template v-if="page.done"><p role="status">Bedankt, je e-mailadres is bevestigd. Je kunt nu inloggen.</p><p><a class="button" :href="`${root}inloggen/`">Inloggen</a></p></template>
      <template v-else>
        <p v-if="page.error" class="form-error" role="alert">{{ page.error }}</p>
        <form method="post" action="./" class="account-form" :data-token-form="page.link ? undefined : ''" :data-auto-submit="page.link ? undefined : ''">
          <LinkFields :link="page.link" />
          <p>{{ page.link ? 'Bevestig je e-mailadres met de knop hieronder.' : 'Een moment, we bevestigen je e-mailadres.' }}</p>
          <button class="button" type="submit">E-mailadres bevestigen</button>
        </form>
      </template>
      <p class="account-aside"><a :href="`${root}account/`">Naar mijn account</a></p>
    </template>
  </section>
</template>
