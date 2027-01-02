<script setup lang="ts">
import { inject } from 'vue'

import { asText, type OwnField } from '@/page-builder/blocks'

import ImagePicker from '../ImagePicker.vue'
import { SHOP_KEY } from './shop-key'

/** A picture of a block. */
defineProps<{ field: OwnField, modelValue: unknown }>()
const emit = defineEmits<{ 'update:modelValue': [image: string] }>()

const shop = inject(SHOP_KEY)
if (shop === undefined) throw new Error('ImageField stands outside the page builder of the shop')
const { view, setImages, fail } = shop
</script>

<template>
  <div class="sc-field">
    {{ field.label }}
    <ImagePicker
      :model-value="asText(modelValue)"
      :images="view.images"
      :assets="view.assets"
      :optional="field.optional"
      :label="field.label"
      @images="setImages"
      @error="fail"
      @update:model-value="emit('update:modelValue', $event)"
    />
  </div>
</template>
