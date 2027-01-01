<script setup lang="ts">
import ImageDialog from './ImageDialog.vue'
import { imageUrl } from './site-images'

/** Chooses an image for in a text. */
const emit = defineEmits<{ choose: [address: string], close: [] }>()
</script>

<template>
  <ImageDialog
    title="Afbeelding in de tekst"
    @choose="emit('choose', encodeURI(imageUrl($event)))"
    @close="emit('close')"
  />
</template>
