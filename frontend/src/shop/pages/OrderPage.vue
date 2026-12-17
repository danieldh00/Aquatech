<script setup lang="ts">
// The checkout and order pages of the shop (ADR 0154, Melding: TAK-0179): the checkout form, the login wall before
// checkout, the order page (thank-you page and detail) and the two pages for a guest without access. Draws the view
// model of the old storefront 1-op-1; who may see an order and every text is decided by the storefront.
import ShopLayout from '../components/ShopLayout.vue'
import CheckoutForm from '../components/order/CheckoutForm.vue'
import OrderDetail from '../components/order/OrderDetail.vue'
import type { OrderPageModel } from '../model'
import { provideShop } from '../context'

const props = defineProps<{
  model: OrderPageModel
  /** Extra relative path when the page is served one or more folders deeper than its real address (the /test/ page). */
  rootPrefix?: string
}>()
const model = props.model
const page = model.page
const root = `${props.rootPrefix ?? ''}${model.root}`
provideShop({ layout: model.layout, root })
// The /test/ preview posts and links to the real addresses; the real page uses the relative addresses of the old page.
const checkoutAction = props.rootPrefix ? `${root}afrekenen/` : './'
const orderHere = props.rootPrefix && page.kind === 'order' ? `${root}bestelling/${page.id}/` : ''
</script>

<template>
  <ShopLayout>
    <CheckoutForm v-if="page.kind === 'checkout'" :page="page" :root="root" :action="checkoutAction" />
    <section v-else-if="page.kind === 'checkout-login'" class="account-card"><h1>Afrekenen</h1>
<p>{{ page.guestAllowed ? 'Log in, maak een account of bestel zonder account.' : 'Log in of maak een account om je bestelling af te ronden.' }} Je winkelwagen blijft bewaard.</p>
<div class="account-actions"><a class="button" :href="`${root}inloggen/?volgende=afrekenen`">Inloggen</a><a class="button secondary" :href="`${root}registreren/?volgende=afrekenen`">Account maken</a><a v-if="page.guestAllowed" class="button secondary" :href="`${root}afrekenen/?gast=1`">Bestellen zonder account</a></div>
<p v-if="page.guestAllowed" class="note">Zonder account bestel je als particulier en betaal je direct online; je volgt je bestelling met de link in de bevestigingsmail. Zakelijk bestellen (prijzen excl. btw), op rekening betalen en je bestelhistorie vragen een account.</p>
</section>
    <OrderDetail v-else-if="page.kind === 'order'" :page="page" :root="root" :here="orderHere" />
    <section v-else-if="page.kind === 'guest-no-access'" class="account-card"><h1>Bedankt voor je bestelling</h1>
<p>Om je bestelling te bekijken heb je de persoonlijke link uit de bevestigingsmail nodig. Heb je net betaald? Dan krijg je die mail zodra we je betaling hebben ontvangen. Vragen? Neem dan contact met ons op.</p>
<div class="account-actions"><a class="button" :href="root">Verder winkelen</a><a class="button secondary" :href="`${root}inloggen/`">Inloggen</a></div>
</section>
    <section v-else class="account-card"><h1>Deze link werkt niet meer</h1>
<p>De link naar je bestelling is onjuist of verlopen. Open de link in de bevestigingsmail opnieuw, of neem contact met ons op.</p>
<div class="account-actions"><a class="button" :href="root">Naar de webshop</a></div>
</section>
  </ShopLayout>
</template>
