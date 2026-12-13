<script setup lang="ts">
import { onMounted, useTemplateRef } from 'vue'

/** A photo enlarged on a dark layer (`.photo-view` of the old portal); a click or Escape closes it. */
defineProps<{ src: string; caption: string }>()
const emit = defineEmits<{ close: [] }>()
const dialog = useTemplateRef<HTMLDialogElement>('dialog')

onMounted(() => {
  dialog.value?.showModal()
})
</script>

<template>
  <dialog
    ref="dialog"
    class="pt-photo-view"
    :aria-label="caption || 'Foto'"
    @cancel.prevent="emit('close')"
    @click="emit('close')"
  >
    <figure>
      <img
        :src="src"
        :alt="caption || 'Foto'"
      >
      <figcaption>{{ caption }}</figcaption>
    </figure>
  </dialog>
</template>

<style scoped>
.pt-photo-view {
  width: 100vw;
  max-width: none;
  height: 100vh;
  max-height: none;
  padding: 0;
  border: 0;
  background: transparent;
  cursor: zoom-out;
}

.pt-photo-view::backdrop {
  background: rgb(0 0 0 / 35%);
}

.pt-photo-view[open] {
  display: grid;
  place-items: center;
}

figure {
  margin: 0;
  max-width: 96vw;
  max-height: 92vh;
  text-align: center;
}

img {
  max-width: 96vw;
  max-height: 84vh;
  border-radius: 8px;
}

figcaption {
  margin-top: 8px;
  color: #fff;
}
</style>
