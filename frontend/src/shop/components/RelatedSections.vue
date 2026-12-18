<script setup lang="ts">
// The blocks "Past bij" and "Vaak samen besteld" below a product, with the button to order the item with its partners at once.
import ProductGrid from './ProductGrid.vue'
import type { ProductPageModel } from '../model'
import { useShop } from '../context'
import { formatPrice } from '../format'

defineProps<{ related: NonNullable<ProductPageModel['related']> }>()
const { layout, root } = useShop()
</script>

<template>
  <section v-if="related.fits.length" class="related" aria-labelledby="related-fits"><h2 id="related-fits">Past bij</h2><p class="related-sub">Aanvullend bij dit artikel</p><ProductGrid :products="related.fits" /></section>
  <section v-if="related.together.length" class="related" aria-labelledby="related-together"><h2 id="related-together">Vaak samen besteld</h2><p class="related-sub">Klanten die dit artikel bestelden, bestelden ook</p><ProductGrid :products="related.together" /><form v-if="related.bundle" class="related-bundle" method="post" :action="`${root}winkelwagen/samen/`">
    <input v-for="code in related.bundle.codes" :key="code" type="hidden" name="code" :value="code">
    <p class="related-bundle-names"><template v-for="(name, index) in related.bundle.names" :key="index"><span v-if="index" aria-hidden="true"> + </span>{{ name }}</template></p>
    <p class="related-bundle-total">Samen <strong>{{ formatPrice(related.bundle.total) }}</strong> <small>{{ layout.shop.exclVat ? 'excl.' : 'incl.' }} btw</small></p>
    <button class="button" type="submit">Alles in winkelwagen</button>
  </form></section>
</template>
