<script setup lang="ts">
// The block Omschrijving, Specificaties and Downloads below a product.
import type { ProductPageModel } from '../model'
import { useShop } from '../context'
import DescriptionText from './DescriptionText.vue'
import SpecHelp from './SpecHelp.vue'
import { descriptionBlocks } from '../description'
import { formatFileSize } from '../format'

const props = defineProps<{ details: ProductPageModel['details'] }>()
const { root } = useShop()
const blocks = descriptionBlocks(props.details.description)
const shown = blocks.length > 0 || props.details.specifications.length > 0 || props.details.documents.length > 0
</script>

<template>
  <section v-if="shown" class="product-details"><template v-if="blocks.length"><h2>Omschrijving</h2>
<DescriptionText :blocks="blocks" /></template><template v-if="details.specifications.length"><h2>Specificaties</h2>
<table class="product-specs"><tbody><tr v-for="(entry, index) in details.specifications" :key="entry.name"><th scope="row">{{ entry.name }}<SpecHelp v-if="entry.help" :id="`uitleg-kenmerk-${String(index)}`" :name="entry.name" :text="entry.help" /></th><td>{{ entry.value }}</td></tr></tbody></table></template><template v-if="details.documents.length"><h2>Downloads</h2>
<ul class="product-downloads"><li v-for="document in details.documents" :key="document.id"><a :href="`${root}artikel-pdf/${encodeURIComponent(document.id)}/${encodeURIComponent(document.name)}`" rel="nofollow">{{ document.name.replace(/\.pdf$/i, '') }}</a> <small>(PDF, {{ formatFileSize(document.size) }})</small></li></ul></template></section>
</template>
