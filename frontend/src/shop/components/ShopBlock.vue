<script setup lang="ts">
// One block on its place (ADR 0177): in the page card (`card`), or on the full width of the page. A look that differs from
// the normal one (background, space, hidden on pc or phone) puts one element around the block; without it the block is
// drawn exactly as before.
import { computed, provide } from 'vue'

import BlockBody from './BlockBody.vue'
import type { CmsBlock } from '../model'
import { EDIT_KEY, useEdit } from '../edit-context'

const props = defineProps<{ block: CmsBlock; position: number; card: boolean }>()
const edit = useEdit()
// In the page editor only its own blocks have a key: a block of the template around a place page is drawn as in the shop.
if (edit.on && props.block.editKey === undefined) provide(EDIT_KEY, null)

/** Blocks that need the text styles of the page card when they stand outside it. */
const TEXT_TYPES: readonly string[] = ['text', 'image', 'faq', 'cta', 'empty']

const marks = computed(() => (props.block.editKey === undefined ? {} : edit.block(props.block.editKey)))
const lookClass = computed(() => {
  const look = props.block.look
  if (!look) return ''
  return ['cms-look', look.bg && `bg-${look.bg}`, look.space && `space-${look.space}`, look.pc === false && 'hide-pc', look.phone === false && 'hide-phone'].filter(Boolean).join(' ')
})
const plain = computed(() => !props.card && TEXT_TYPES.includes(props.block.type))
</script>

<template>
  <div v-if="lookClass" :class="lookClass" v-bind="marks">
    <div v-if="plain" class="wrap"><div class="cms-page cms-plain"><BlockBody :block="block" :position="position" :card="card" /></div></div>
    <BlockBody v-else :block="block" :position="position" :card="card" />
  </div>
  <div v-else-if="plain" class="wrap" v-bind="marks"><div class="cms-page cms-plain"><BlockBody :block="block" :position="position" :card="card" /></div></div>
  <BlockBody v-else :block="block" :position="position" :card="card" v-bind="marks" />
</template>
