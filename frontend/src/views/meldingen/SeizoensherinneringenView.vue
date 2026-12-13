<script setup lang="ts">
import { onMounted, ref } from 'vue'
import { RouterLink } from 'vue-router'

import { ApiError } from '@/api/errors'
import { fetchSeasonSettings, saveSeasonSettings, type SeasonItem } from '@/api/meldingen'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiField from '@/components/ui/UiField.vue'
import UiFormGrid from '@/components/ui/UiFormGrid.vue'
import UiInput from '@/components/ui/UiInput.vue'
import UiPageHeader from '@/components/ui/UiPageHeader.vue'
import UiSelect from '@/components/ui/UiSelect.vue'
import UiTextarea from '@/components/ui/UiTextarea.vue'
import { useSubmit } from '@/composables/useSubmit'

import './meldingen.css'

/**
 * Seizoensherinneringen (ADR 0102): the reminders customers with an installation get by mail and in Mijn portaal,
 * at most six, each with a date and a text. On/off is the module Seizoensherinneringen in Beheer > Modules.
 */
const MAX_ITEMS = 6
const MONTHS = ['januari', 'februari', 'maart', 'april', 'mei', 'juni', 'juli', 'augustus', 'september', 'oktober', 'november', 'december']
  .map((label, index) => ({ value: String(index + 1), label }))

type EditItem = Omit<SeasonItem, 'month' | 'day'> & { month: string; day: string }

const enabled = ref<boolean | null>(null)
const items = ref<EditItem[]>([])
const loadError = ref<string | null>(null)
const saved = ref(false)
const submit = useSubmit()

function fill(source: SeasonItem[]): void {
  items.value = source.map((item) => ({ ...item, month: String(item.month), day: String(item.day) }))
}

onMounted(async () => {
  try {
    const settings = await fetchSeasonSettings()
    enabled.value = settings.enabled
    fill(settings.items)
  } catch (error) {
    loadError.value = error instanceof ApiError ? error.userMessage : 'Onbekende fout'
  }
})

/** A new reminder with a key that is not used yet. */
function add(): void {
  let number = items.value.length + 1
  while (items.value.some((item) => item.key === `herinnering-${String(number)}`)) number++
  items.value.push({ key: `herinnering-${String(number)}`, title: '', month: '1', day: '1', text: '' })
}

function remove(index: number): void {
  items.value.splice(index, 1)
}

/** A typed number, or 0 so the server says what is wrong. */
function whole(value: string): number {
  const parsed = Number.parseInt(value, 10)
  return Number.isInteger(parsed) ? parsed : 0
}

async function save(): Promise<void> {
  saved.value = false
  saved.value = await submit.run(async () => {
    const result = await saveSeasonSettings(items.value.map((item) => ({ ...item, month: whole(item.month), day: whole(item.day) })))
    enabled.value = result.enabled
    fill(result.items)
  })
}
</script>

<template>
  <p class="ml-back">
    <RouterLink :to="{ name: 'meldingen' }">
      Terug naar Meldingen
    </RouterLink>
  </p>

  <UiPageHeader title="Seizoensherinneringen" />

  <div class="ml-stack">
    <UiAlert
      v-if="loadError"
      tone="error"
    >
      De herinneringen konden niet worden geladen: {{ loadError }}
    </UiAlert>
    <UiAlert
      v-if="submit.error.value"
      tone="error"
    >
      {{ submit.error.value }}
    </UiAlert>
    <UiAlert
      v-if="saved"
      tone="success"
    >
      Seizoensherinneringen opgeslagen.
    </UiAlert>

    <UiCard>
      <p class="sr-intro">
        Klanten met een installatie (een werkorder) en een e-mailadres krijgen op de gekozen datum één keer per jaar een mail via de mailserver, en zien de herinnering twee maanden lang in hun portaal met een knop om onderhoud aan te vragen. Klanten kunnen de mails zelf uitzetten in hun portaal.
      </p>
      <UiAlert
        v-if="enabled === false"
        tone="warning"
      >
        Er gaan nog geen herinneringen uit: de module Seizoensherinneringen staat uit (Beheer &gt; Modules).
      </UiAlert>

      <div
        v-for="(item, index) in items"
        :key="item.key"
        class="sr-item"
      >
        <UiFormGrid :columns="3">
          <UiField
            v-slot="{ id, describedBy, invalid }"
            label="Onderwerp"
            :error="submit.fieldError(`items.${index}.title`)"
            required
          >
            <UiInput
              :id="id"
              v-model="item.title"
              :described-by="describedBy"
              :invalid="invalid"
              :maxlength="100"
            />
          </UiField>
          <UiField
            v-slot="{ id, describedBy, invalid }"
            label="Dag"
            hint="De mail gaat op deze dag uit, of tot 21 dagen later als hij gemist is."
            :error="submit.fieldError(`items.${index}.day`)"
          >
            <UiInput
              :id="id"
              v-model="item.day"
              inputmode="numeric"
              :described-by="describedBy"
              :invalid="invalid"
            />
          </UiField>
          <UiField
            v-slot="{ id, describedBy, invalid }"
            label="Maand"
            :error="submit.fieldError(`items.${index}.month`)"
          >
            <UiSelect
              :id="id"
              v-model="item.month"
              :options="MONTHS"
              :described-by="describedBy"
              :invalid="invalid"
            />
          </UiField>
          <UiField
            v-slot="{ id, describedBy, invalid }"
            class="full"
            label="Tekst in de mail en het portaal"
            :error="submit.fieldError(`items.${index}.text`)"
          >
            <UiTextarea
              :id="id"
              v-model="item.text"
              :described-by="describedBy"
              :invalid="invalid"
              :maxlength="1000"
            />
          </UiField>
        </UiFormGrid>
        <UiButton
          class="sr-remove"
          :disabled="items.length <= 1"
          @click="remove(index)"
        >
          Verwijderen
        </UiButton>
      </div>

      <div
        v-if="enabled !== null"
        class="ml-actions"
      >
        <UiButton
          variant="primary"
          :busy="submit.busy.value"
          @click="save"
        >
          Opslaan
        </UiButton>
        <UiButton
          :disabled="items.length >= MAX_ITEMS"
          @click="add"
        >
          Herinnering toevoegen
        </UiButton>
      </div>
    </UiCard>
  </div>
</template>
