<script setup lang="ts">
// The order page (orderPage in storefront-order-pages.js): thank-you text or order heading, the lines card on the left,
// the cards Aflevering and Betaling en status (with the status pill) on the right, dropshipping, changing the order,
// returns, the guest notes and the account offer, and the actions. Texts, prices and dates come resolved in the model.
import LeadTime from '../LeadTime.vue'
import CaptchaFields from '../CaptchaFields.vue'
import CheckoutField from './CheckoutField.vue'
import OrderDeliveries from './OrderDeliveries.vue'
import OrderReturns from './OrderReturns.vue'
import type { OrderContent } from '../../model'

const props = defineProps<{
  page: OrderContent
  /** Relative path to the shop start page. */
  root: string
  /** The order address that links and forms use: empty on the real page, the real address on the /test/ preview. */
  here: string
}>()
const page = props.page
</script>

<template>
  <section class="cart order-page"><template v-if="page.thanks"><h1>Bedankt voor je bestelling</h1>
<p>Je bestelling <strong>{{ page.number }}</strong> is ontvangen.{{ page.thanksText }}</p></template><template v-else><h1>Bestelling {{ page.number }}</h1>
<p>{{ page.placedText }}</p></template>
<div class="order-layout">
<div class="order-main order-card">
<div class="tablewrap"><table class="cart-table"><thead><tr><th>Artikel</th><th class="num">Prijs{{ page.business ? ' excl. btw' : '' }}</th><th class="num">Aantal</th><th class="num">Totaal{{ page.business ? ' excl. btw' : '' }}</th></tr></thead>
<tbody><tr v-for="(row, index) in page.rows" :key="index"><td>{{ row.name }}<br><small>Artikelnr.: {{ row.code }}</small></td><td class="num" :data-label="page.business ? 'Prijs excl. btw' : 'Prijs'">{{ row.unit }}</td><td class="num" data-label="Aantal">{{ row.qty }}</td><td class="num" :data-label="page.business ? 'Totaal excl. btw' : 'Totaal'">{{ row.total }}</td></tr></tbody><tfoot><tr v-if="page.shipping" class="sub"><td colspan="3">{{ page.shipping.caption }}</td><td class="num">{{ page.shipping.price }}</td></tr><template v-if="page.business"><tr class="sub"><th colspan="3" scope="row">Totaal excl. btw</th><td class="num">{{ page.totals.subtotal }}</td></tr>
<tr v-for="rate in page.totals.byRate.filter((entry) => entry.rate > 0)" :key="rate.rate" class="sub"><td colspan="3">Btw {{ rate.rate }}% over {{ rate.excl }}</td><td class="num">{{ rate.vat }}</td></tr></template><template v-else><tr v-for="rate in page.totals.byRate" :key="rate.rate" class="sub"><td colspan="3">Waarvan {{ rate.rate }}% btw over {{ rate.excl }}</td><td class="num">{{ rate.vat }}</td></tr></template>
<tr class="total"><th colspan="3" scope="row">{{ page.totals.caption }}</th><td class="num">{{ page.totals.total }}</td></tr></tfoot></table></div>
<p v-if="page.vatNote" class="note">{{ page.vatNote }}</p></div>
<aside class="order-side">
<OrderDeliveries v-if="page.deliveries" :deliveries="page.deliveries" :address="page.delivery.pickup ? [] : page.delivery.address" />
<div class="order-card"><h2>Aflevering</h2><p v-if="page.delivery.pickup"><strong>Ophalen</strong><br>Je haalt deze bestelling zelf op.<template v-if="!page.deliveries"> We laten je weten wanneer hij klaarstaat.</template></p><template v-else><p><strong>Afleveradres</strong><template v-for="(line, index) in page.delivery.address" :key="index"><br>{{ line }}</template></p><p v-if="page.delivery.billing"><strong>Factuuradres</strong><template v-for="(line, index) in page.delivery.billing" :key="index"><br>{{ line }}</template></p><p v-if="page.delivery.eta"><strong>Verwachte levertijd</strong><br><LeadTime :text="page.delivery.eta" /><br><small class="muted">Een indicatie, geen toezegging: we zijn afhankelijk van externe partijen.</small></p><p v-if="page.delivery.tracking">Volg je pakket: <a :href="page.delivery.tracking.url" rel="noopener" target="_blank">{{ page.delivery.tracking.code }}</a></p></template></div>
<div class="order-card"><h2>Betaling en status</h2><template v-if="page.payment"><p v-if="page.payment.state === 'paid'">Betaling: <strong>betaald</strong> op {{ page.payment.paidOn }}{{ page.payment.method ? ` (${page.payment.method})` : '' }}.</p><p v-else-if="page.payment.state === 'closed'">Betaling: <strong>niet betaald</strong>. Deze bestelling is {{ page.payment.cancelled ? 'geannuleerd' : 'niet meer te betalen' }}.</p><template v-else><p v-if="page.payment.error" class="form-error" role="alert">{{ page.payment.error }}</p><p>Betaling: <strong>{{ page.payment.state === 'failed' ? 'niet gelukt' : 'nog te betalen' }}</strong>. <template v-if="page.payment.prepay">We leveren zodra je betaling binnen is.</template><template v-else>{{ page.payment.state === 'failed' ? 'De betaling is niet gelukt of afgebroken. Je kunt het opnieuw proberen; je bestelling staat nog even voor je klaar.' : 'We hebben je betaling nog niet ontvangen. Rond de betaling af om je bestelling te bevestigen.' }}</template></p><p v-if="page.payment.prepay?.transfer">{{ page.payment.prepay.transfer }}</p><p v-if="page.payment.prepay?.qr" class="pay-qr"><svg :viewBox="`-4 -4 ${page.payment.prepay.qr.size + 8} ${page.payment.prepay.qr.size + 8}`" role="img" aria-label="QR-code met de betaalgegevens" shape-rendering="crispEdges"><path :d="page.payment.prepay.qr.path" /></svg><span>Of scan deze code met de app van je bank.</span></p>
<p v-if="!page.payment.prepay || page.payment.prepay.online"><a class="button" :href="`${here}betalen/`">{{ page.payment.state === 'failed' ? 'Opnieuw betalen' : 'Nu betalen' }}</a></p></template></template><p class="order-status">Status: <strong class="status-pill" :class="{ 'status-cancelled': page.statusLabel === 'Geannuleerd' }">{{ page.statusLabel }}</strong></p><p v-if="page.invoice">Factuur <strong>{{ page.invoice }}</strong>: <a :href="`${here}factuur.pdf`">Download als PDF</a></p><template v-if="page.fulfilment"><h2>{{ page.deliveries ? 'Per artikel' : 'Levering' }}</h2>
<div class="tablewrap"><table class="cart-table"><thead><tr><th>Artikel</th><th class="num">Besteld</th><th class="num">Geleverd</th><th class="num">In backorder</th><th>Status</th></tr></thead><tbody><tr v-for="(line, index) in page.fulfilment.lines" :key="index"><td>{{ line.name }}<br><small>Artikelnr.: {{ line.code }}</small></td><td class="num" data-label="Besteld">{{ line.ordered }}</td><td class="num" data-label="Geleverd">{{ line.delivered }}</td><td class="num" data-label="In backorder">{{ line.backorder }}</td><td data-label="Status">{{ line.label }}<template v-if="line.backorder > 0"><br><small><LeadTime :text="line.expected" /></small></template></td></tr></tbody></table></div><p v-if="page.fulfilment.shipments" class="note">Zendingen: {{ page.fulfilment.shipments }}</p></template><p v-if="page.history" class="note">Verloop: {{ page.history }}</p></div>
<div v-if="page.dropship" class="order-card"><div class="dropship-info"><p><strong>Dropshipping</strong><br>Het afleverbewijs gaat naar {{ page.dropship.proofEmail }}.</p><p v-if="page.dropship.slip">Je pakbon: <strong>{{ page.dropship.slip.name }}</strong> ({{ page.dropship.slip.pages }} {{ page.dropship.slip.pages === 1 ? 'pagina' : 'pagina\'s' }}) · <a :href="`${here}pakbon.pdf`">bekijken</a></p><p v-else :class="page.thanksSlip ? 'form-error' : 'note'" role="status"><strong>Upload je pakbon.</strong> {{ page.dropship.open ? 'We kunnen de bestelling pas inpakken als we je eigen pakbon hebben.' : 'Er is geen pakbon geüpload.' }}</p><div v-if="page.dropship.open" class="slip-upload" data-slip-upload><label class="form-field"><span>{{ page.dropship.slip ? 'Andere pakbon uploaden (PDF, hoogstens 2 MB)' : 'Pakbon uploaden (PDF, hoogstens 2 MB)' }}</span><input type="file" accept="application/pdf,.pdf" data-slip-file></label><button class="button" type="button" data-slip-send>{{ page.dropship.slip ? 'Pakbon vervangen' : 'Pakbon uploaden' }}</button><p class="note" data-slip-message role="status" hidden></p></div></div></div>
</aside></div>
<template v-if="page.edit"><h2 id="wijzigen">Bestelling wijzigen</h2><p v-if="page.edit.message" :class="page.edit.message.kind === 'info' ? 'form-info' : 'form-error'" :role="page.edit.message.kind === 'info' ? 'status' : 'alert'">{{ page.edit.message.text }}</p><p v-if="!page.edit.allowed">Neem contact met ons op om je bestelling te wijzigen.</p><form v-else method="post" :action="`${here}wijzigen/`"><p class="muted">{{ page.edit.hint }}</p>
<div class="tablewrap"><table class="cart-table"><thead><tr><th>Artikel</th><th class="num">Aantal</th></tr></thead><tbody><tr v-for="line in page.edit.lines" :key="line.lineId"><td>{{ line.name }}<br><small>Artikelnr.: {{ line.code }}</small></td><td class="num" data-label="Aantal"><input type="number" inputmode="numeric" :name="`qty:${line.lineId}`" :value="line.qty" :min="line.min" max="99999" :aria-label="`Aantal ${line.name}`"></td></tr>
<tr><td><label>Artikel toevoegen<br><input type="text" name="addCode" maxlength="60" placeholder="Artikelnummer" autocomplete="off"></label></td><td class="num" data-label="Aantal"><input type="number" inputmode="numeric" name="addQty" value="1" min="1" max="99999" aria-label="Aantal nieuw artikel"></td></tr></tbody></table></div>
<button class="button" type="submit">Wijziging opslaan</button></form></template>
<OrderReturns v-if="page.returns" :returns="page.returns" :here="here" />
<p v-if="page.guest" class="note">Je bekijkt deze bestelling met je persoonlijke link zonder account. Bewaar de bevestigingsmail om de bestelling later opnieuw te openen; deelt je de link met iemand, dan kan die persoon de bestelling ook zien.</p><p v-if="page.accountCreated" class="form-info" role="status">Je account is aangemaakt en deze bestelling staat erin. Bevestig je e-mailadres via de mail die we je stuurden; daarna kun je inloggen.</p><section v-if="page.accountOffer" class="guest-account"><h2>Account maken?</h2>
<p>Volgende keer sneller bestellen en al je bestellingen op één plek. We gebruiken je naam en e-mailadres ({{ page.accountOffer.email }}) van deze bestelling; kies alleen een wachtwoord. Dit is niet verplicht.</p>
<p v-if="page.accountOffer.error" class="form-error" role="alert">{{ page.accountOffer.error }}</p>
<form method="post" :action="`${here}account`" class="account-form">
<CheckoutField name="password" label="Wachtwoord (minimaal 12 tekens)" value="" autocomplete="new-password" type="password" />
<CheckoutField name="password2" label="Wachtwoord herhalen" value="" autocomplete="new-password" type="password" />
<input class="trap" name="website" tabindex="-1" autocomplete="off" aria-hidden="true">
<CaptchaFields action="register" />
<button class="button secondary" type="submit">Account maken</button>
</form></section>
<div class="cart-actions"><a class="button" :href="root">Verder winkelen</a><template v-if="!page.guest">{{ ' ' }}<a class="button secondary" :href="`${root}bestellingen/`">Al mijn bestellingen</a></template><form v-if="page.reorder" class="inline" method="post" :action="`${here}opnieuw/`"><button class="button secondary" type="submit">Opnieuw bestellen</button></form>{{ ' ' }}<a class="button secondary order-question" :href="`${root}contact/?bestelnummer=${encodeURIComponent(page.number)}#bericht`">Vraag over deze bestelling</a></div></section>
</template>
