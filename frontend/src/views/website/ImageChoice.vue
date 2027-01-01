<script setup lang="ts">
import { ref } from 'vue'

import UiButton from '@/components/ui/UiButton.vue'

import ImageDialog from './ImageDialog.vue'
import { imageUrl } from './site-images'

/** The chosen image, with buttons to choose another one or to take it away. */
const props = withDefaults(defineProps<{ modelValue: string, label: string, required?: boolean }>(), { required: false })
const emit = defineEmits<{ 'update:modelValue': [path: string] }>()

const choosing = ref(false)

function choose(path: string): void {
  choosing.value = false
  emit('update:modelValue', path)
}
</script>

<template>
  <div class="choice">
    <img
      v-if="props.modelValue"
      :src="imageUrl(props.modelValue)"
      alt=""
    >
    <UiButton
      :aria-label="`${props.label}: ${props.modelValue ? 'andere afbeelding' : 'afbeelding kiezen'}`"
      @click="choosing = true"
    >
      {{ props.modelValue ? 'Andere afbeelding…' : 'Afbeelding kiezen…' }}
    </UiButton>
    <UiButton
      v-if="props.modelValue && !props.required"
      variant="ghost"
      :aria-label="`${props.label}: weghalen`"
      @click="emit('update:modelValue', '')"
    >
      Weghalen
    </UiButton>
    <ImageDialog
      v-if="choosing"
      :title="props.label"
      @choose="choose"
      @close="choosing = false"
    />
  </div>
</template>

<style scoped>
.choice {
  display: flex;
  min-width: 0;
  flex-wrap: wrap;
  align-items: center;
  gap: 8px;
}

.choice img {
  width: 120px;
  height: 80px;
  border: 1px solid var(--color-border);
  border-radius: 6px;
  object-fit: cover;
}
</style>
