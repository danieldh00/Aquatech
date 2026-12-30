<script setup lang="ts">
// The shop footer: company data, knowledge base, customer service, account, about us, legal links and payment methods.
import { shopPolicy, useShop } from '../context'
import { assetUrl, phoneLink } from '../format'
import { asksConsent } from '../measuring'

const { layout, root } = useShop()
const { contact } = layout.site
const columns = layout.footerColumns
const policy = shopPolicy(layout)
const measuring = asksConsent(layout.shop)
const vatWord = layout.shop.exclVat ? 'exclusief' : 'inclusief'
</script>

<template>
  <footer class="shop-foot">
    <div class="foot-grid">
      <div><strong>Aquatechshop.nl</strong><p><template v-if="contact.kvk">K.v.k.: {{ contact.kvk }}</template><template v-if="contact.address"><br v-if="contact.kvk">{{ contact.address }}</template><template v-if="contact.email"><br v-if="contact.kvk || contact.address"><a :href="`mailto:${contact.email}`">{{ contact.email }}</a></template><template v-if="contact.phone"><br v-if="contact.kvk || contact.address || contact.email"><a :href="phoneLink(contact.phone)">{{ contact.phone }}</a></template></p></div>
      <div v-if="columns.kennisbank.length"><strong>Kennisbank</strong><ul><li v-for="link in columns.kennisbank" :key="link.path"><a :href="`${root}${link.path}`">{{ link.label }}</a></li></ul></div>
      <div><strong>Klantenservice</strong><ul><li><a :href="`${root}contact/`">Contact</a></li><li><a :href="`${root}pagina/veelgestelde-vragen/`">Veelgestelde vragen</a></li><li v-if="policy.shipping"><a :href="`${root}${policy.shipping}`">Verzending</a></li><li><a :href="`${root}${policy.returns}`">Retourbeleid</a></li><li><a :href="`${root}pagina/algemene-voorwaarden/`">Algemene voorwaarden</a></li><li v-for="link in columns.klantenservice" :key="link.path"><a :href="`${root}${link.path}`">{{ link.label }}</a></li></ul></div>
      <div><strong>Account</strong><ul><li><a :href="`${root}account/`">Mijn account</a></li><li><a :href="`${root}account/`">Inloggen of registreren</a></li><li v-for="link in columns.account" :key="link.path"><a :href="`${root}${link.path}`">{{ link.label }}</a></li></ul></div>
      <div><strong>Over ons</strong><p>{{ layout.site.footer.about }}</p><p><a :href="`${root}over-ons/`">Lees ons verhaal</a></p><ul v-if="columns['over-ons'].length"><li v-for="link in columns['over-ons']" :key="link.path"><a :href="`${root}${link.path}`">{{ link.label }}</a></li></ul></div>
    </div>
    <nav class="foot-legal" aria-label="Voorwaarden"><a v-for="link in layout.legalLinks" :key="link.slug" :href="`${root}pagina/${link.slug}/`">{{ link.title }}</a><button v-if="measuring" type="button" class="link-button" data-consent-settings>Cookie-instellingen</button></nav>
    <div class="foot-note"><span>© {{ layout.year }} AquaTech · Alle rechten voorbehouden</span><span>{{ layout.shop.business ? `Je ziet zakelijke prijzen: alle prijzen zijn ${vatWord} btw.` : `Alle prijzen zijn ${vatWord} btw.` }}</span><img v-if="layout.payments === null" :src="assetUrl(root, layout.version, 'betaalmethoden.png')" alt="Betaalmethoden" width="286" height="26" loading="lazy"><ul v-else-if="layout.payments.length" class="foot-pay" aria-label="Betaalmethoden"><li v-for="method in layout.payments" :key="method.key" :class="`foot-pay-${method.key}`">{{ method.name }}</li></ul></div>
  </footer>
</template>
