<script setup lang="ts">
// The shop home page (ADR 0154, Melding: TAK-0163): the blocks the admin put on it, in that order (ADR 0177). Which products
// show and the image variants are resolved in the model's source.
import ShopBlock from '../components/ShopBlock.vue'
import ShopLayout from '../components/ShopLayout.vue'
import type { HomePageModel } from '../model'
import { blockKey } from '../block-flow'
import { provideShop } from '../context'

const props = defineProps<{
  model: HomePageModel
  /** Extra relative path when the page is served one or more folders deeper than its real address (the /test/ page). */
  rootPrefix?: string
}>()
const root = `${props.rootPrefix ?? ''}${props.model.root}`
provideShop({ layout: props.model.layout, root })
</script>

<template>
  <ShopLayout wide>
    <ShopBlock v-for="(block, position) in model.page.blocks" :key="blockKey({ block, position })" :block="block" :position="position" :card="false" />
    <div v-if="model.page.empty" class="wrap"><p class="muted">De webshop wordt gevuld. Kom snel terug.</p></div>
  </ShopLayout>
</template>
