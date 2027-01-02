<script setup lang="ts">
import { inject } from 'vue'

import { contentImageUrl } from '@/api/webshop-content'

import ImagePicker from '../ImagePicker.vue'
import { SHOP_KEY } from './shop-key'

/** The uploaded pictures, to put one in a text. */
const emit = defineEmits<{ choose: [address: string], close: [] }>()

const shop = inject(SHOP_KEY)
if (shop === undefined) throw new Error('TextImages stands outside the page builder of the shop')
const { view, setImages, fail } = shop

function uploaded(reference: string): void {
  if (reference.startsWith('media:')) emit('choose', contentImageUrl(reference.slice(6)))
}
</script>

<template>
  <div class="sc-image-pick">
    <button
      v-for="image in view.images"
      :key="image.id"
      type="button"
      class="sc-pick"
      :title="image.name"
      @mousedown.prevent
      @click="emit('choose', contentImageUrl(image.id))"
    >
      <img
        :src="contentImageUrl(image.id)"
        :alt="image.name"
      >
    </button>
    <ImagePicker
      model-value=""
      :images="[]"
      :assets="[]"
      upload-only
      @images="setImages"
      @update:model-value="uploaded"
      @error="fail"
    />
  </div>
</template>
