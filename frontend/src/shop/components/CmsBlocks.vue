<script setup lang="ts">
// Blocks inside the white card of a page, one after another (ADR 0177; as renderPageBlocks() in the old storefront).
import ShopBlock from './ShopBlock.vue'
import { blockKey, type PlacedBlock } from '../block-flow'

defineProps<{ blocks: PlacedBlock[] }>()
</script>

<template>
  <ShopBlock v-for="placed in blocks" :key="blockKey(placed)" :block="placed.block" :position="placed.position" card />
</template>
