<script setup lang="ts">
// The shop cart (ADR 0154, Melding: TAK-0164): notices, the cart table with the quantity and remove forms, totals,
// shipping hint, payment note, actions and the trust strip. Draws the view model of the old storefront 1-op-1; which
// notices show, the prices as the visitor sees them and what can be ordered are resolved in the model's source.
import ShopLayout from '../components/ShopLayout.vue'
import LeadTime from '../components/LeadTime.vue'
import TrustStrip from '../components/TrustStrip.vue'
import type { CartPageModel } from '../model'
import { provideShop } from '../context'
import { formatPrice } from '../format'

const props = defineProps<{
  model: CartPageModel
  /** Extra relative path when the page is served one or more folders deeper than its real address (the /test/ page). */
  rootPrefix?: string
}>()
const model = props.model
const page = model.page
const root = `${props.rootPrefix ?? ''}${model.root}`
provideShop({ layout: model.layout, root })
// The forms post to the address of the page itself; the /test/ preview posts to the real cart.
const here = props.rootPrefix ? `${root}winkelwagen/` : ''
const formAction = here || './'
const continueHref = `${root}${page.continuePath}`
</script>

<template>
  <ShopLayout>
    <section v-if="page.empty" class="cart"><h1>Winkelwagen</h1>
      <template v-if="page.plan"><div v-if="page.plan.added > 0" class="form-info" role="status"><p>Het materiaal uit je plan staat in je winkelwagen ({{ page.plan.added }} {{ page.plan.added === 1 ? 'artikel' : 'artikelen' }}). Controleer de aantallen en reken af.</p></div><div v-if="page.plan.notOrderable.length" class="form-error" role="alert"><p>Deze onderdelen uit je plan zijn niet in de webshop te bestellen: {{ page.plan.notOrderable.join(', ') }}.</p></div><div v-if="page.plan.otherUnit.length" class="form-error" role="alert"><p>Deze onderdelen verkopen we in een andere eenheid dan je plan (bijvoorbeeld per rol in plaats van per meter) en staan daarom niet in je winkelwagen: {{ page.plan.otherUnit.join(', ') }}. Kies zelf het aantal dat je nodig hebt.</p></div></template>
      <template v-if="page.notices">
        <div v-if="page.notices.reordered" class="form-info" role="status"><p>{{ page.notices.reordered.added > 0 ? `De artikelen van je eerdere bestelling staan in je winkelwagen (${page.notices.reordered.added}). Controleer de aantallen en prijzen.` : 'Er kon niets uit je eerdere bestelling in de winkelwagen.' }}{{ page.notices.reordered.notOrderable.length ? ` Niet meer te bestellen: ${page.notices.reordered.notOrderable.join(', ')}.` : '' }}</p></div>
        <div v-if="page.notices.leftOut?.length" class="form-error" role="alert"><p>Niet toegevoegd, want nu niet te bestellen: {{ page.notices.leftOut.join(', ') }}.</p></div></template>
      <p>Je winkelwagen is leeg.</p><p><a class="button" :href="continueHref">Verder winkelen</a></p></section>
    <section v-else-if="page.notices && page.rows && page.totals && page.note" class="cart cart-page"><h1>Winkelwagen</h1>
      <template v-if="page.plan"><div v-if="page.plan.added > 0" class="form-info" role="status"><p>Het materiaal uit je plan staat in je winkelwagen ({{ page.plan.added }} {{ page.plan.added === 1 ? 'artikel' : 'artikelen' }}). Controleer de aantallen en reken af.</p></div><div v-if="page.plan.notOrderable.length" class="form-error" role="alert"><p>Deze onderdelen uit je plan zijn niet in de webshop te bestellen: {{ page.plan.notOrderable.join(', ') }}.</p></div><div v-if="page.plan.otherUnit.length" class="form-error" role="alert"><p>Deze onderdelen verkopen we in een andere eenheid dan je plan (bijvoorbeeld per rol in plaats van per meter) en staan daarom niet in je winkelwagen: {{ page.plan.otherUnit.join(', ') }}. Kies zelf het aantal dat je nodig hebt.</p></div></template>
      <div v-if="page.notices.reordered" class="form-info" role="status"><p>{{ page.notices.reordered.added > 0 ? `De artikelen van je eerdere bestelling staan in je winkelwagen (${page.notices.reordered.added}). Controleer de aantallen en prijzen.` : 'Er kon niets uit je eerdere bestelling in de winkelwagen.' }}{{ page.notices.reordered.notOrderable.length ? ` Niet meer te bestellen: ${page.notices.reordered.notOrderable.join(', ')}.` : '' }}</p></div>
      <div v-if="page.notices.projectList" :class="page.notices.projectList.kind" :role="page.notices.projectList.kind === 'form-error' ? 'alert' : 'status'"><p>{{ page.notices.projectList.text }}</p></div>
      <div v-if="page.notices.quoteSent" class="form-info" role="status"><p>Je offerteaanvraag is ontvangen. We controleren de prijzen en sturen je de offerte. Je winkelwagen blijft bewaard.</p></div>
      <div v-if="page.notices.quoteError" class="form-error" role="alert"><p>{{ page.notices.quoteError }}</p></div>
      <div v-if="page.notices.full" class="form-error" role="alert"><p>{{ page.notices.full }}</p></div>
      <div v-if="page.notices.short?.length" class="form-error" role="alert"><p>Je bestelling is niet geplaatst. Hiervan is niet genoeg op voorraad: {{ page.notices.short.join(', ') }}. Verlaag het aantal of verwijder het artikel en probeer het opnieuw.</p></div>
      <div v-if="page.notices.leftOut?.length" class="form-error" role="alert"><p>Niet toegevoegd, want nu niet te bestellen: {{ page.notices.leftOut.join(', ') }}.</p></div>
      <div v-if="page.notices.missing.length" class="form-error" role="alert"><p>Niet meer te koop: {{ page.notices.missing.join(', ') }}.</p><form v-for="code in page.notices.missing" :key="code" class="inline" method="post" :action="formAction"><input type="hidden" name="action" value="remove"><input type="hidden" name="code" :value="code"><button class="button secondary" type="submit">Verwijder {{ code }}</button></form></div>
      <div class="tablewrap"><table class="cart-table"><thead><tr><th>Artikel</th><th class="num">Prijs{{ page.suffix }}</th><th>Aantal</th><th class="num">Totaal{{ page.suffix }}</th><th></th></tr></thead>
        <tbody><tr v-for="row in page.rows" :key="row.code" v-bind="row.problem ? { class: 'problem' } : {}">
          <td><strong>{{ row.name }}</strong><br><small>Artikelnr.: {{ row.code }}</small><template v-if="row.stockNote"><br><small class="stock out">{{ row.stockNote }}</small></template><template v-if="row.packProblem"><br><small class="stock out">{{ row.packProblem }}</small></template></td>
          <td class="num" data-label="Prijs">{{ formatPrice(row.unit) }}<template v-if="row.discount"><br><small class="muted">{{ row.discount.pct }}% {{ row.discount.label }}</small></template></td>
          <td data-label="Aantal"><form class="cart-qty" data-cart-qty method="post" :action="formAction"><input type="hidden" name="action" value="set"><input type="hidden" name="code" :value="row.code"><input type="number" name="qty" :value="row.qty" min="0" max="9999" :aria-label="`Aantal ${row.name}`"><button class="button secondary cart-qty-save" type="submit">Wijzig</button></form></td>
          <td class="num" data-label="Totaal">{{ formatPrice(row.total) }}</td>
          <td><form method="post" :action="formAction"><input type="hidden" name="action" value="remove"><input type="hidden" name="code" :value="row.code"><button class="button secondary" type="submit" :aria-label="`Verwijder ${row.name}`">Verwijder</button></form></td>
        </tr></tbody>
        <tfoot>
          <template v-if="page.totals.business">
            <tr class="sub"><th colspan="3" scope="row">Totaal excl. btw</th><td class="num">{{ formatPrice(page.totals.subtotal) }}</td></tr>
            <tr v-for="rate in page.totals.byRate.filter((entry) => entry.rate > 0)" :key="rate.rate" class="sub"><td colspan="3">Btw {{ rate.rate }}% over {{ formatPrice(rate.excl) }}</td><td class="num">{{ formatPrice(rate.vat) }}</td></tr>
          </template>
          <template v-else><tr v-for="rate in page.totals.byRate" :key="rate.rate" class="sub"><td colspan="3">Waarvan {{ rate.rate }}% btw over {{ formatPrice(rate.excl) }}</td><td class="num">{{ formatPrice(rate.vat) }}</td></tr></template>
          <tr class="total"><th colspan="3" scope="row">Totaal incl. btw</th><td class="num">{{ formatPrice(page.totals.total) }}</td></tr>
        </tfoot></table></div>
      <div v-if="page.shipping" class="shipping-hint" data-shipping-hint><p><strong>Verzending{{ page.shipping.countryName ? ` naar ${page.shipping.countryName}` : '' }}</strong> ({{ page.shipping.label }}): {{ page.shipping.free ? 'Gratis' : `${formatPrice(page.shipping.price)} ${page.shipping.excl ? 'excl.' : 'incl.'} btw` }} · <LeadTime :text="page.shipping.leadText" /></p><template v-if="page.shipping.bar.kind === 'remaining'"><p class="free-bar-text">Nog <strong>{{ formatPrice(page.shipping.bar.remaining) }}</strong> tot gratis bezorging{{ page.note.business ? ' (incl. btw)' : '' }}.</p><progress class="free-bar" :max="page.shipping.bar.max" :value="page.shipping.bar.value" aria-label="Voortgang naar gratis bezorging"></progress></template><p v-else-if="page.shipping.bar.kind === 'free'" class="free-bar-text">Je bestelling wordt gratis bezorgd.</p><p class="muted"><small>Definitieve kosten en levertijd zie je bij het afrekenen; levertijden zijn indicatief.</small></p></div>
      <p class="note">{{ `${page.note.business ? 'Je ziet zakelijke prijzen. ' : ''}${page.note.showExcl ? 'De regels staan excl. btw; het totaal hieronder is het te betalen bedrag. ' : ''}${page.note.payment}` }}</p>
      <div class="cart-actions"><a class="button secondary" :href="continueHref">Verder winkelen</a>
        <form v-if="page.projectList" class="inline" method="post" :action="`${here}projectlijst/`"><label>Projectlijst <input type="text" name="name" maxlength="120" required placeholder="Naam van het project"></label>
<button class="button secondary" type="submit">Opslaan als projectlijst</button></form>
        <a v-if="page.quote === 'link'" class="button secondary" :href="`${here}offerte/`">Offerte aanvragen</a><form v-if="page.quote === 'form'" class="inline" method="post" :action="`${here}offerte/`"><button class="button secondary" type="submit">Offerte aanvragen</button></form>
        <a v-if="page.canCheckout" class="button" :href="`${root}afrekenen/`">Naar afrekenen</a><span v-else class="note">Pas eerst je winkelwagen aan om af te rekenen.</span></div>
      <TrustStrip v-if="page.trust" :lead-text="page.trust.leadText" :free-from="page.trust.freeFrom" :business="page.trust.business" :online="page.trust.online" />
    </section>
  </ShopLayout>
</template>
