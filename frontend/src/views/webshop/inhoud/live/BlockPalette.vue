<script setup lang="ts">
import { BLOCK_GROUPS, BLOCK_KINDS, BLOCK_TYPES, type BlockType } from './editor-blocks'
import EditorIcon from './EditorIcon.vue'

/** Panel "Blokken": every kind of block. A click adds it, dragging puts it on a place. A block a page has once greys out.
 * `template`: the page is the template of the place pages, the only one with a spot for the own text of a place.
 * `placed`: a plus on the page was chosen first, so the block goes there. */
defineProps<{ used: BlockType[], full: boolean, placed: boolean, narrow: boolean, template: boolean }>()
const emit = defineEmits<{ add: [type: BlockType], drag: [event: PointerEvent, type: BlockType] }>()

/** Dragging with a finger would block scrolling through the list, so there a tap adds the block. */
function press(event: PointerEvent, type: BlockType): void {
  if (event.pointerType !== 'touch') emit('drag', event, type)
}
</script>

<template>
  <div class="live-pane">
    <p class="live-note">
      {{ full ? 'Deze pagina heeft het hoogste aantal blokken.' : placed ? 'Kies een blok. Het komt op de plek van de plus.' : narrow ? 'Tik op een blok om het toe te voegen.' : 'Sleep een blok naar de pagina, of klik erop.' }}
    </p>
    <template
      v-for="group in BLOCK_GROUPS.filter((candidate) => template || candidate !== 'Sjabloon')"
      :key="group"
    >
      <h3>{{ group }}</h3>
      <div class="live-palette">
        <button
          v-for="type in BLOCK_TYPES.filter((candidate) => BLOCK_KINDS[candidate].group === group)"
          :key="type"
          type="button"
          :disabled="full || (BLOCK_KINDS[type].once && used.includes(type))"
          :title="BLOCK_KINDS[type].once && used.includes(type) ? 'Staat al op de pagina' : undefined"
          @pointerdown="press($event, type)"
          @click="emit('add', type)"
        >
          <EditorIcon :name="BLOCK_KINDS[type].icon" />{{ BLOCK_KINDS[type].label }}
        </button>
      </div>
    </template>
  </div>
</template>
