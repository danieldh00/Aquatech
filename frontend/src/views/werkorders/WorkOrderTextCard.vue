<script setup lang="ts">
import { computed } from 'vue'

import { firstLine } from '@/components/ui/fold-parts'
import UiFoldCard from '@/components/ui/UiFoldCard.vue'
import UiTextarea from '@/components/ui/UiTextarea.vue'

import { useWorkOrderEditorContext } from './useWorkOrderEditor'

/** A free text of the work order: Werkinstructies, Bijzonderheden locatie or Interne notitie. */
const props = defineProps<{ field: 'instructions' | 'siteNotes' | 'internalNote' }>()

const { form, isChangedPart, isWrongPart } = useWorkOrderEditorContext()

const TEXTS = {
  instructions: { part: 'werkinstructies', title: 'Werkinstructies', empty: 'Geen instructies', rows: 4, max: 4000, placeholder: 'Wat moet de ploeg weten over de uitvoering: afwijkingen van het plan, afspraken met de klant, volgorde.' },
  siteNotes: { part: 'locatie', title: 'Bijzonderheden locatie', empty: 'Geen bijzonderheden', rows: 4, max: 2000, placeholder: 'Bereikbaarheid, parkeren, sleutel, honden, kabels en leidingen, grondsoort.' },
  internalNote: { part: 'notitie', title: 'Interne notitie', empty: 'Geen notitie', rows: 3, max: 2000, placeholder: 'Alleen voor het kantoor (nooit zichtbaar voor de klant).' },
} as const
const text = computed(() => TEXTS[props.field])
</script>

<template>
  <UiFoldCard
    :part="text.part"
    :title="text.title"
    :summary="firstLine(form[field], text.empty)"
    :changed="isChangedPart(text.part)"
    :error="isWrongPart(text.part)"
    right="werkorders.bewerken"
  >
    <UiTextarea
      v-model="form[field]"
      :aria-label="text.title"
      :rows="text.rows"
      :maxlength="text.max"
      :placeholder="text.placeholder"
    />
  </UiFoldCard>
</template>
