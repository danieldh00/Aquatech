<script setup lang="ts">
// The block Omschrijving, Pompcurve, Specificaties and Downloads below a product.
import type { ProductPageModel } from '../model'
import { useShop } from '../context'
import DescriptionText from './DescriptionText.vue'
import PumpCurve from './PumpCurve.vue'
import SpecHelp from './SpecHelp.vue'
import { descriptionBlocks } from '../description'
import { formatFileSize } from '../format'
import { SHOWN_SPECIFICATIONS } from '../specifications'

const props = defineProps<{ details: ProductPageModel['details'] }>()
const { root } = useShop()
const blocks = descriptionBlocks(props.details.description)
const shown = blocks.length > 0 || props.details.specifications.length > 0 || props.details.documents.length > 0 || props.details.pumpCurves !== undefined
// A long list starts short (Melding: TAK-0638): winkel.css hides the rest and specificaties.js opens it. All rows are in the page.
const short = props.details.specifications.length > SHOWN_SPECIFICATIONS
</script>

<template>
  <section v-if="shown" class="product-details"><template v-if="blocks.length"><h2>Omschrijving</h2>
<DescriptionText :blocks="blocks" /></template><PumpCurve v-if="details.pumpCurves" :series="details.pumpCurves" /><template v-if="details.specifications.length"><h2>Specificaties</h2>
<table :id="short ? 'specificaties' : undefined" :class="short ? 'product-specs product-specs-short' : 'product-specs'"><tbody><tr v-for="(entry, index) in details.specifications" :key="entry.name"><th scope="row">{{ entry.name }}<SpecHelp v-if="entry.help" :id="`uitleg-kenmerk-${String(index)}`" :name="entry.name" :text="entry.help" /></th><td>{{ entry.value }}</td></tr></tbody></table><button v-if="short" type="button" class="button secondary product-specs-more" aria-controls="specificaties" aria-expanded="false">Toon alle specificaties</button></template><template v-if="details.documents.length"><h2>Downloads</h2>
<ul class="product-downloads"><li v-for="document in details.documents" :key="document.id"><a :href="`${root}artikel-pdf/${encodeURIComponent(document.id)}/${encodeURIComponent(document.name)}`" rel="nofollow">{{ document.name.replace(/\.pdf$/i, '') }}</a> <small>(PDF, {{ formatFileSize(document.size) }})</small></li></ul></template></section>
</template>
