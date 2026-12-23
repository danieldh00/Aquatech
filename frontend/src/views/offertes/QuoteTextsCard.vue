<script setup lang="ts">
import UiCard from '@/components/ui/UiCard.vue'
import UiField from '@/components/ui/UiField.vue'
import UiFormGrid from '@/components/ui/UiFormGrid.vue'
import UiInput from '@/components/ui/UiInput.vue'
import UiTextarea from '@/components/ui/UiTextarea.vue'

import type { QuoteTexts } from './settings-form'

/** The texts of one kind of quote: title of the document, intro, terms and the mail (Melding: TAK-0360). */
defineProps<{ title: string; mailFollows?: string; fieldError: (field: keyof QuoteTexts) => string | undefined }>()
const texts = defineModel<QuoteTexts>({ required: true })
</script>

<template>
  <UiCard :title="title">
    <UiFormGrid :columns="2">
      <UiField
        v-slot="{ id, describedBy, invalid }"
        label="Titel op de PDF"
        :error="fieldError('title')"
      >
        <UiInput
          :id="id"
          v-model="texts.title"
          :described-by="describedBy"
          :invalid="invalid"
        />
      </UiField>
      <UiField
        v-slot="{ id, describedBy, invalid }"
        label="Onderwerp van de mail"
        :hint="mailFollows ? `Leeg = het onderwerp van ${mailFollows}.` : undefined"
        :error="fieldError('mail_subject')"
      >
        <UiInput
          :id="id"
          v-model="texts.mail_subject"
          :described-by="describedBy"
          :invalid="invalid"
        />
      </UiField>
      <UiField
        v-slot="{ id, describedBy, invalid }"
        label="Inleiding"
        :error="fieldError('intro')"
      >
        <UiTextarea
          :id="id"
          v-model="texts.intro"
          :described-by="describedBy"
          :invalid="invalid"
          :rows="5"
        />
      </UiField>
      <UiField
        v-slot="{ id, describedBy, invalid }"
        label="Tekst van de mail"
        :hint="mailFollows ? `Leeg = de tekst van ${mailFollows}.` : undefined"
        :error="fieldError('mail_text')"
      >
        <UiTextarea
          :id="id"
          v-model="texts.mail_text"
          :described-by="describedBy"
          :invalid="invalid"
          :rows="5"
        />
      </UiField>
      <UiField
        v-slot="{ id, describedBy, invalid }"
        label="Voorwaarden"
        :error="fieldError('terms')"
      >
        <UiTextarea
          :id="id"
          v-model="texts.terms"
          :described-by="describedBy"
          :invalid="invalid"
          :rows="5"
        />
      </UiField>
      <UiField
        v-slot="{ id, describedBy, invalid }"
        label="Regel over de algemene voorwaarden"
        hint="Onderaan de PDF, alleen als er een bestand is. {bedrijf} = de naam bij deze soort."
        :error="fieldError('terms_line')"
      >
        <UiTextarea
          :id="id"
          v-model="texts.terms_line"
          :described-by="describedBy"
          :invalid="invalid"
          :rows="5"
        />
      </UiField>
    </UiFormGrid>
    <slot />
  </UiCard>
</template>
