<script setup lang="ts">
import { computed } from 'vue'

import type { Article } from '@/api/articles'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiDialog from '@/components/ui/UiDialog.vue'
import UiField from '@/components/ui/UiField.vue'
import UiFormGrid from '@/components/ui/UiFormGrid.vue'
import UiInput from '@/components/ui/UiInput.vue'

import { OPTION_VALUE_INFO, OPTION_VALUE_LABEL } from './optionValue'
import { hasMark } from './useSeriesVariants'

/**
 * "Toevoegen" of a variant that only the PDF has, when something about it is not certain (Melding: TAK-0639): the proposed name and option value, like those of the
 * existing sub-articles, to check and change before anything is saved.
 */
const props = defineProps<{
  /** The variant as the PDF names it. */
  name: string
  /** Why it may be there already; empty when it does not look like any. */
  doubt: string
  /** An existing sub-article, to compare with. */
  example: Article['sub_items'][number] | undefined
  /** The option that the value goes in. */
  option: string | undefined
  busy: boolean
  error: string | null
  fieldError: (field: string) => string | undefined
}>()
const emit = defineEmits<{ save: []; close: [] }>()
const title = defineModel<string>('title', { required: true })
const value = defineModel<string>('value', { required: true })

const unfinished = computed(() => hasMark(title.value) || hasMark(value.value))
const exampleValue = computed(() => {
  const values = props.example?.sub_values ?? {}
  return values[props.option ?? ''] ?? Object.values(values)[0] ?? ''
})
const status = (example: string): string | undefined => (example === '' ? undefined : `Bestaand subartikel: ${example}`)
</script>

<template>
  <UiDialog
    :open="true"
    :title="`${name} toevoegen`"
    @update:open="emit('close')"
  >
    <UiAlert
      v-if="error && !fieldError('title') && !fieldError('value')"
      tone="error"
    >
      {{ error }}
    </UiAlert>
    <UiAlert
      v-else-if="unfinished"
      tone="warning"
    >
      Vul eerst in wat tussen [ ] staat. Dat staat niet duidelijk in de PDF.
    </UiAlert>
    <UiAlert
      v-else-if="title === '' && value === ''"
      tone="warning"
    >
      Er is geen voorstel. Vul de velden zelf in, of laat de PDF opnieuw lezen.
    </UiAlert>
    <UiAlert
      v-else-if="doubt"
      tone="warning"
    >
      Controleer: {{ doubt }}
    </UiAlert>
    <form
      novalidate
      :aria-label="`${name} toevoegen`"
      @submit.prevent="emit('save')"
    >
      <UiFormGrid :columns="1">
        <UiField
          v-slot="{ id, describedBy, invalid }"
          label="Naam"
          :status="status(example?.name ?? '')"
          :error="fieldError('title')"
        >
          <UiInput
            :id="id"
            v-model="title"
            autocomplete="off"
            :described-by="describedBy"
            :invalid="invalid"
          />
        </UiField>
        <UiField
          v-slot="{ id, describedBy, invalid }"
          :label="OPTION_VALUE_LABEL"
          :hint="OPTION_VALUE_INFO"
          :status="status(exampleValue)"
          :error="fieldError('value')"
        >
          <UiInput
            :id="id"
            v-model="value"
            autocomplete="off"
            :described-by="describedBy"
            :invalid="invalid"
          />
        </UiField>
      </UiFormGrid>
      <button
        type="submit"
        hidden
      />
    </form>
    <template #actions>
      <UiButton
        :disabled="busy"
        @click="emit('close')"
      >
        Annuleren
      </UiButton>
      <UiButton
        variant="primary"
        :busy="busy"
        :disabled="unfinished"
        @click="emit('save')"
      >
        Opslaan
      </UiButton>
    </template>
  </UiDialog>
</template>
