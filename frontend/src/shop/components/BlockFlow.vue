<script setup lang="ts">
// The parts of a page below its first card (ADR 0177): full-width blocks, and new cards for what stands between them.
import CmsBlocks from './CmsBlocks.vue'
import ShopBlock from './ShopBlock.vue'
import { blockKey, type FlowPart } from '../block-flow'

defineProps<{ parts: FlowPart[] }>()
</script>

<template>
  <template v-for="(part, index) in parts" :key="part.card ? `card-${index}` : blockKey(part.block)">
    <div v-if="part.card" class="wrap"><div class="cms-page"><CmsBlocks :blocks="part.blocks" /></div></div>
    <ShopBlock v-else :block="part.block.block" :position="part.block.position" :card="false" />
  </template>
</template>
