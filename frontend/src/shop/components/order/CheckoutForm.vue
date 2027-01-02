<script setup lang="ts">
// The checkout page (checkoutPage in storefront-order-pages.js): the form with the customer's details, shipping, the
// addresses, dropshipping, payment and terms, and the summary beside it. Every value and decision comes resolved in
// the view model; afrekenen.js and adres.js enhance the form in the browser exactly as on the old page.
import CaptchaFields from '../CaptchaFields.vue'
import LeadTime from '../LeadTime.vue'
import TrustStrip from '../TrustStrip.vue'
import CheckoutField from './CheckoutField.vue'
import CheckoutAddressBlock from './CheckoutAddressBlock.vue'
import { shopPolicy, useShop } from '../../context'
import type { CheckoutContent } from '../../model'

const props = defineProps<{
  page: CheckoutContent
  /** Relative path to the shop start page. */
  root: string
  /** Where the form posts: './' on the real address, the real checkout on the /test/ preview. */
  action: string
}>()
const page = props.page
const policy = shopPolicy(useShop().layout)
/** The page about shipping and returns as a whole, without the part. */
const policyPage = (policy.shipping || policy.returns).replace(/#.*$/, '')
const texts: Record<string, string> = { online: 'Online betalen met iDEAL of een andere betaalmethode: je betaalt direct op de beveiligde pagina van onze betaalprovider.', rekening: 'Op rekening: je ontvangt de factuur van ons.', overboeking: 'Vooraf overmaken per bank: na het bestellen krijg je de betaalgegevens. We maken je bestelling klaar zodra je betaling binnen is.' }
</script>

<template>
  <section class="cart checkout"><h1>Afrekenen</h1>
<p v-if="page.error" class="form-error" role="alert">{{ page.error }}</p>
<div class="checkout-grid">
<form method="post" :action="action" class="account-form" data-shop-checkout :data-address-endpoint="`${root}adres/`" :data-vat-endpoint="`${root}btw/`">
<button type="submit" hidden>Bestelling plaatsen</button>
<input type="hidden" name="expectedTotal" :value="page.expectedTotal" data-expected-total>
<input type="hidden" name="orderKey" :value="page.orderKey"><input v-if="page.termsVersion" type="hidden" name="termsVersion" :value="page.termsVersion">
<input v-if="page.guest" type="hidden" name="guest" value="ja">
<h2>Je gegevens</h2>
<p v-if="page.guest" class="note">Je bestelt zonder account en betaalt vooraf. Een account nodig (bijvoorbeeld om zakelijk te bestellen)? <a :href="`${root}inloggen/?volgende=afrekenen`">Log in</a> of <a :href="`${root}registreren/?volgende=afrekenen`">maak een account</a>.</p>
<CheckoutField name="name" label="Naam" :value="page.name" autocomplete="name" />
<CheckoutField v-if="!page.guest" name="company" :label="page.business ? 'Bedrijfsnaam' : 'Bedrijfsnaam (optioneel)'" :value="page.company" autocomplete="organization" :required="page.business" />
<template v-if="page.vat === 'private'"><CheckoutField name="vatNumber" label="Btw-nummer (optioneel, voor zakelijke klanten)" :value="page.vatNumber" autocomplete="off" :required="false" /><p class="note" data-vat-check-status hidden></p>
<label class="terms-check" data-business-order><input type="checkbox" name="businessOrder" value="ja" :checked="page.businessOrder"><span>Ik bestel zakelijk, zonder bedenktijd</span></label></template>
<CheckoutField v-if="page.vat === 'business'" name="vatNumber" label="Btw-nummer (optioneel, bijvoorbeeld BE0123456789)" :value="page.vatNumber" autocomplete="off" :required="false" />
<label v-if="page.accountEmail" class="form-field"><span>E-mailadres</span><input name="email" type="email" :value="page.accountEmail" autocomplete="email" readonly><small>De bevestiging gaat naar het e-mailadres van je account; wijzigen kan in <a :href="`${root}account/profiel/`">Mijn profiel</a>.</small></label>
<CheckoutField v-else name="email" :label="page.guest ? 'E-mailadres (hierheen sturen we de bevestiging en de link naar je bestelling)' : 'E-mailadres'" :value="page.email" autocomplete="email" type="email" />
<CheckoutField name="phone" label="Telefoon (optioneel)" :value="page.phone" autocomplete="tel" :required="false" type="tel" />
<h2>Verzending</h2>
<label v-if="page.shipping.countries" class="form-field"><span>Land</span><select name="country"><option v-for="entry in page.shipping.countries" :key="entry.code" :value="entry.code" :selected="entry.code === page.shipping.country">{{ entry.name }}</option></select></label>
<input v-else type="hidden" name="country" :value="page.shipping.country">
<div data-shipping-options><template v-if="page.shipping.options.length"><fieldset class="ship-cards"><legend>Verzendmethode</legend><label v-for="option in page.shipping.options" :key="option.method" :class="option.available ? 'ship-card' : 'ship-card unavailable'"><input type="radio" name="shippingMethod" :value="option.method" :checked="option.checked" :disabled="!option.available" required :data-method-note="option.note" v-bind="option.data"><span class="ship-card-name">{{ option.label }}</span><span class="ship-card-price">{{ option.price }}</span><small v-if="option.lead"><LeadTime :text="option.lead" /></small><small v-if="option.reason">{{ option.reason }}</small></label></fieldset>
<p class="note" data-ship-note :hidden="!page.shipping.chosenNote">{{ page.shipping.chosenNote }}</p><p class="note"><small>Levertijden zijn indicatief; we zijn afhankelijk van externe partijen.</small></p></template><p v-else class="note">Er is op dit moment geen verzendmethode beschikbaar.</p></div>
<button class="button secondary update-totals" type="submit" name="action" value="update" formnovalidate data-captcha-skip>Totaal bijwerken</button>
<h2 data-address-heading data-heading-same="Bezorg- en factuuradres" data-heading-other="Factuuradres">{{ page.deliverySame ? 'Bezorg- en factuuradres' : 'Factuuradres' }}</h2>
<p class="note">Bij ophalen is een adres niet nodig.</p>
<div class="address-block" data-address-block="billing">
<CheckoutAddressBlock :delivery="false" :address="page.billing" :countries="page.billing.countries" :country="page.billing.country" :delivery-same="page.deliverySame" />
</div>
<input type="hidden" name="deliveryForm" value="1">
<label class="terms-check" data-delivery-same-row><input type="checkbox" name="deliverySame" value="ja" data-delivery-same :checked="page.deliverySame"><span>Afleveradres gelijk aan factuuradres</span></label>
<div class="address-block delivery-fields" data-address-block="delivery" :hidden="page.deliverySame">
<h2>Afleveradres</h2>
<CheckoutAddressBlock :delivery="true" :address="page.delivery" />
</div>
<label class="form-field"><span>Opmerking (optioneel)</span><textarea name="note" rows="3" maxlength="500" :value="page.note"></textarea></label>
<div v-if="page.dropship" class="dropship-block" data-dropship-section>
<label class="terms-check"><input type="checkbox" name="dropshipping" value="ja" data-dropship :checked="page.dropship.on"><span>Dropshipping: bezorg deze bestelling rechtstreeks bij mijn eigen klant, met mijn eigen pakbon</span></label>
<label class="form-field" data-dropship-fields><span>E-mailadres voor het afleverbewijs</span><input name="dropshipProofEmail" type="email" :value="page.dropship.proofEmail" autocomplete="off" maxlength="200"><small>Vul bij het afleveradres het adres van je klant in. Na het bestellen upload je op de pagina van de bestelling je eigen pakbon (PDF); die gaat dan in de doos in plaats van de onze.</small></label>
</div>
<h2>Betalen</h2><p v-if="page.payment.note" :class="page.payment.options.length ? 'note' : 'form-error'" role="status">{{ page.payment.note }}</p>
<template v-if="page.payment.options.length === 1"><p class="note">{{ page.payment.options[0] === 'online' ? 'Na het bestellen betaal je online met iDEAL of een andere betaalmethode, op de beveiligde pagina van onze betaalprovider.' : texts[page.payment.options[0] ?? ''] }}</p><input v-if="page.payment.options[0] !== 'rekening'" type="hidden" name="paymentMethod" :value="page.payment.options[0]"></template>
<template v-else><label v-for="option in page.payment.options" :key="option" class="shipping-option"><input type="radio" name="paymentMethod" :value="option" :checked="option === page.payment.selected" required> <span>{{ texts[option] }}</span></label></template>
<label class="terms-check"><input type="checkbox" name="terms" value="ja" required :checked="page.terms"><span>Ik heb de <a :href="`${root}pagina/algemene-voorwaarden/`" target="_blank" rel="noopener">algemene voorwaarden</a> en de <a :href="`${root}${policyPage}`" target="_blank" rel="noopener">informatie over verzending en retourneren</a> gelezen en ga hiermee akkoord. Ik heb de <a :href="`${root}pagina/privacyverklaring/`" target="_blank" rel="noopener">privacyverklaring</a> gelezen.</span></label>
<input class="trap" name="website" tabindex="-1" autocomplete="off" aria-hidden="true">
<input type="hidden" name="opened" :value="page.opened">
<CaptchaFields action="checkout" />
<button class="button" type="submit" name="action" value="place" :disabled="page.payment.options.length === 0">{{ page.submit }}</button>
</form>
<aside class="checkout-summary"><h2>Je bestelling</h2><ul><li v-for="(item, index) in page.summary.items" :key="index"><span>{{ item.text }}</span><span>{{ item.price }}</span></li><li data-ship-row :hidden="!page.summary.ship"><span data-ship-label>{{ page.summary.ship ? page.summary.ship.label : '' }}</span><span data-ship-price>{{ page.summary.ship ? page.summary.ship.price : '' }}</span></li></ul>
<p class="checkout-total"><span data-total-caption>{{ page.summary.totalCaption }}</span><strong data-total-text>{{ page.summary.total }}</strong></p><p class="note" data-vat-note :hidden="!page.summary.vatNote">{{ page.summary.vatNote }}</p>
<p><a :href="`${root}winkelwagen/`">Winkelwagen aanpassen</a></p><TrustStrip :lead-text="page.summary.trust.leadText" :free-from="page.summary.trust.freeFrom" :business="page.summary.trust.business" :online="page.summary.trust.online" /></aside>
</div></section>
</template>
