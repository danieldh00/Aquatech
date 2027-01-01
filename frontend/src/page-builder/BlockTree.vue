<script setup lang="ts">
import { inject } from 'vue'

import { blockName, kindOf, type EditorBlock } from './blocks'
import { BUILDER_KEY } from './builder-key'
import EditorIcon from './EditorIcon.vue'

/** The blocks of the page as a list ("Opbouw"): choose one, or change the order. On a phone this replaces dragging. */
defineProps<{ blocks: EditorBlock[], selected: number | null }>()
const emit = defineEmits<{ choose: [uid: number], move: [uid: number, place: number] }>()

const builder = inject(BUILDER_KEY)
if (builder === undefined) throw new Error('BlockTree stands outside the page builder')
const { set } = builder
</script>

<template>
  <div class="live-pane">
    <h2>Opbouw</h2>
    <p
      v-if="!blocks.length"
      class="live-note"
    >
      Deze pagina heeft nog geen blokken.
    </p>
    <ol class="live-tree">
      <li
        v-for="(block, index) in blocks"
        :key="block.uid"
        :class="{ on: block.uid === selected }"
      >
        <button
          type="button"
          class="live-pick"
          :aria-current="block.uid === selected ? 'true' : undefined"
          @click="emit('choose', block.uid)"
        >
          <EditorIcon :name="kindOf(set, block.type).icon" /><span>{{ blockName(set, block) }}</span>
        </button>
        <button
          type="button"
          class="live-mini"
          :disabled="index === 0"
          :aria-label="`${blockName(set, block)} omhoog`"
          @click="emit('move', block.uid, index - 1)"
        >
          <EditorIcon name="up" />
        </button>
        <button
          type="button"
          class="live-mini"
          :disabled="index === blocks.length - 1"
          :aria-label="`${blockName(set, block)} omlaag`"
          @click="emit('move', block.uid, index + 2)"
        >
          <EditorIcon name="down" />
        </button>
      </li>
    </ol>
  </div>
</template>
