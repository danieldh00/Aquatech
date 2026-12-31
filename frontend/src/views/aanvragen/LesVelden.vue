<script setup lang="ts">
import UiField from '@/components/ui/UiField.vue'
import UiInput from '@/components/ui/UiInput.vue'
import UiTextarea from '@/components/ui/UiTextarea.vue'

/** The two texts of a lesson, for making and changing one. */
defineProps<{ fieldError: (name: string) => string | undefined }>()
const question = defineModel<string>('question', { required: true })
const lesson = defineModel<string>('lesson', { required: true })
</script>

<template>
  <p>Eén zin is genoeg. Zet er geen naam of adres in.</p>
  <UiField
    v-slot="{ id, describedBy, invalid }"
    label="Waar ging het over?"
    :error="fieldError('question')"
  >
    <UiInput
      :id="id"
      v-model="question"
      :described-by="describedBy"
      :invalid="invalid"
      :maxlength="150"
      placeholder="Bijvoorbeeld: te weinig druk bij meer sproeiers"
      autocomplete="off"
    />
  </UiField>
  <UiField
    v-slot="{ id, describedBy, invalid }"
    label="Wat leerden we?"
    :error="fieldError('lesson')"
  >
    <UiTextarea
      :id="id"
      v-model="lesson"
      :described-by="describedBy"
      :invalid="invalid"
      :rows="2"
      :maxlength="300"
    />
  </UiField>
</template>
