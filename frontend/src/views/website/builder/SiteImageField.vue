<script setup lang="ts">
import { asText, type OwnField } from '@/page-builder/blocks'

import ImageChoice from '../ImageChoice.vue'

/** An image of a block. */
defineProps<{ field: OwnField, modelValue: unknown }>()
const emit = defineEmits<{ 'update:modelValue': [image: string] }>()
</script>

<template>
  <div class="sc-field">
    {{ field.label }}
    <span
      v-if="field.hint"
      class="sc-hint"
    >{{ field.hint }}</span>
    <ImageChoice
      :model-value="asText(modelValue)"
      :label="field.label"
      @update:model-value="emit('update:modelValue', $event)"
    />
  </div>
</template>
