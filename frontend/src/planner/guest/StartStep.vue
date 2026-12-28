<script setup lang="ts">
import { ref, useTemplateRef } from 'vue'

import UiAlert from '@/components/ui/UiAlert.vue'

export type StartChoice = 'maten' | 'foto' | 'tekenen'

/** First step: how the visitor wants to enter the garden. */
defineProps<{ error: string }>()
const emit = defineEmits<{ choose: [choice: 'maten' | 'tekenen']; photo: [file: File] }>()

const choices: { key: StartChoice; title: string; text: string }[] = [
  { key: 'maten', title: 'Maten invullen', text: 'Het snelst. Je hebt alleen de lengte en breedte nodig.' },
  { key: 'foto', title: 'Plattegrond of foto laden', text: 'De planner herkent gazon, borders en huis.' },
  { key: 'tekenen', title: 'Zelf tekenen', text: 'Voor een tuin met een bijzondere vorm.' },
]
const choice = ref<StartChoice>('maten')
const file = useTemplateRef<HTMLInputElement>('file')

function next(): void {
  if (choice.value === 'foto') file.value?.click()
  else emit('choose', choice.value)
}

function chosen(event: Event): void {
  const input = event.target as HTMLInputElement
  const picked = input.files?.[0]
  input.value = ''
  if (picked) emit('photo', picked)
}
</script>

<template>
  <form
    class="guest-step"
    @submit.prevent="next"
  >
    <div class="guest-main">
      <h1 tabindex="-1">Hoe wil je je tuin invoeren?</h1>
      <p>Je hebt geen account nodig. De planner plaatst de sproeiers en leidingen voor je.</p>
      <UiAlert
        v-if="error"
        tone="error"
      >
        {{ error }}
      </UiAlert>
      <fieldset
        class="guest-choices"
        aria-label="Manier van invoeren"
      >
        <label
          v-for="option in choices"
          :key="option.key"
          class="guest-choice"
        >
          <input
            v-model="choice"
            type="radio"
            name="invoer"
            :value="option.key"
          >
          <span><strong>{{ option.title }}</strong><small>{{ option.text }}</small></span>
        </label>
      </fieldset>
      <input
        ref="file"
        type="file"
        accept="image/*,application/pdf,.pdf"
        aria-label="Plattegrond of foto"
        hidden
        @change="chosen"
      >
    </div>
    <div class="guest-foot">
      <button
        class="guest-button guest-button--primary"
        type="submit"
      >
        Verder
      </button>
    </div>
  </form>
</template>
