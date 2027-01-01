<script setup lang="ts">
import { inject } from 'vue'

import { kindOf, refusal } from './blocks'
import { BUILDER_KEY } from './builder-key'
import EditorIcon from './EditorIcon.vue'

/** Panel "Blokken": every kind of block. A click adds it, dragging puts it on a place. A block that cannot be added greys out.
 * `hidden`: groups that this page does not have.
 * `placed`: a plus on the page was chosen first, so the block goes there. */
defineProps<{ used: string[], full: boolean, placed: boolean, narrow: boolean, hidden: readonly string[] }>()
const emit = defineEmits<{ add: [type: string], drag: [event: PointerEvent, type: string] }>()

const builder = inject(BUILDER_KEY)
if (builder === undefined) throw new Error('BlockPalette stands outside the page builder')
const { set } = builder
const types = Object.keys(set.kinds)

/** Dragging with a finger would block scrolling through the list, so there a tap adds the block. */
function press(event: PointerEvent, type: string): void {
  if (event.pointerType !== 'touch') emit('drag', event, type)
}
</script>

<template>
  <div class="live-pane">
    <p class="live-note">
      {{ full ? 'Deze pagina heeft het hoogste aantal blokken.' : placed ? 'Kies een blok. Het komt op de plek van de plus.' : narrow ? 'Tik op een blok om het toe te voegen.' : 'Sleep een blok naar de pagina, of klik erop.' }}
    </p>
    <template
      v-for="group in set.groups.filter((candidate) => !hidden.includes(candidate))"
      :key="group"
    >
      <h3>{{ group }}</h3>
      <div class="live-palette">
        <button
          v-for="type in types.filter((candidate) => kindOf(set, candidate).group === group)"
          :key="type"
          type="button"
          :disabled="full || refusal(set, type, used) !== null"
          :title="refusal(set, type, used) ?? undefined"
          @pointerdown="press($event, type)"
          @click="emit('add', type)"
        >
          <EditorIcon :name="kindOf(set, type).icon" />{{ kindOf(set, type).label }}
        </button>
      </div>
    </template>
  </div>
</template>
