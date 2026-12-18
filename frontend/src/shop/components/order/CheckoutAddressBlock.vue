<script setup lang="ts">
// One address block of the checkout form (addressBlock in storefront-order-pages.js): postcode with the lookup row
// (huisnummer and toevoeging, used by adres.js and afrekenen.js), street, city and the "address not found" box. The
// billing block can carry the country choice of the invoice address (hidden while delivery is the same address).
import CheckoutField from './CheckoutField.vue'
import type { CheckoutAddress } from '../../model'

const props = defineProps<{
  delivery: boolean
  address: CheckoutAddress
  countries?: { code: string; name: string }[] | null
  country?: string
  deliverySame?: boolean
}>()
/**
 * The field name in this block (prefix `delivery` for the delivery address).
 * @param field The base name.
 * @returns The field name.
 */
const name = (field: string): string => (props.delivery ? `delivery${field[0]?.toUpperCase() ?? ''}${field.slice(1)}` : field)
const scope = props.delivery ? 'shipping ' : 'billing '
</script>

<template>
  <label v-if="!delivery && countries && countries.length > 1" class="form-field" data-billing-country :hidden="deliverySame"><span>Land van het factuuradres</span><select name="billingCountry"><option v-for="entry in countries" :key="entry.code" :value="entry.code" :selected="entry.code === country">{{ entry.name }}</option></select></label><CheckoutField :name="name('postcode')" label="Postcode" :value="address.postcode" :autocomplete="`${scope}postal-code`" :required="false" />
<div class="address-lookup" data-address-row hidden>
<label class="form-field"><span>Huisnummer</span><input type="text" inputmode="numeric" maxlength="5" autocomplete="off" data-address-number></label>
<label class="form-field"><span>Toevoeging (optioneel)</span><input type="text" maxlength="6" autocomplete="off" data-address-suffix></label>
<p class="address-status" role="status" aria-live="polite" data-address-status></p>
</div>
<CheckoutField :name="name('street')" label="Straat en huisnummer" :value="address.street" :autocomplete="`${scope}street-address`" :required="false" />
<CheckoutField :name="name('city')" label="Woonplaats" :value="address.city" :autocomplete="`${scope}address-level2`" :required="false" />
<label class="terms-check"><input type="checkbox" :name="delivery ? 'deliveryAddressManual' : 'addressManual'" value="ja" data-address-manual :checked="address.manual"><span>{{ delivery ? 'Dit adres wordt niet gevonden' : 'Mijn adres wordt niet gevonden' }} (bijvoorbeeld nieuwbouw) of het opzoeken werkt nu niet: ik vul straat en woonplaats zelf in. We controleren het adres dan zelf voordat we verzenden.</span></label>
</template>
