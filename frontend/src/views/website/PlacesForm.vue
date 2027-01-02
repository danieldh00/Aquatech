<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { useRouter } from 'vue-router'

import { ApiError } from '@/api/errors'
import { checkPlaces, fetchPlaceExamples, makePlaces, previewPlace, type CheckedPlace, type PlaceExamples, type PreviewText } from '@/api/website-places'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiField from '@/components/ui/UiField.vue'
import UiInput from '@/components/ui/UiInput.vue'
import UiPageHeader from '@/components/ui/UiPageHeader.vue'
import UiSelect from '@/components/ui/UiSelect.vue'
import UiTable from '@/components/ui/UiTable.vue'
import UiTextarea from '@/components/ui/UiTextarea.vue'
import { useRecordLabel, useSubmit } from '@/composables/useSubmit'

import PlacePreview from './PlacePreview.vue'

/** Many location pages from one example: choose it and type the places, look at the list, and make the drafts. */
const STATES: Record<CheckedPlace['state'], string> = {
  new: 'Nieuw',
  online: 'Bestaat al, overslaan',
  draft: 'Bestaat al als concept, overslaan',
  double: 'Staat dubbel in de lijst, overslaan',
  wrong: 'Geen geldige plaatsnaam, overslaan',
  long: 'Een titel wordt te lang met deze naam, overslaan',
}
const COLUMNS = [
  { key: 'place', label: 'Plaats', sortable: false },
  { key: 'address', label: 'Adres', sortable: false },
  { key: 'state', label: 'Controle', sortable: false },
  { key: 'example', label: 'Voorbeeld', sortable: false },
]

const router = useRouter()
const choices = ref<PlaceExamples | null>(null)
const loadError = ref<string | null>(null)
const form = ref({ example: '', place: '', places: '' })
/** What was checked; null while somebody fills in the form. */
const rows = ref<(CheckedPlace & { key: string })[] | null>(null)
const shown = ref<{ place: string, texts: PreviewText[] } | null>(null)
const { busy, error, fieldError, run } = useSubmit()
useRecordLabel(() => 'Plaatspagina\'s maken')

const options = computed(() => [{ value: '', label: 'Kies…' }, ...choices.value?.examples ?? []])
const example = computed(() => choices.value?.examples.find((entry) => entry.value === form.value.example))
const fresh = computed(() => rows.value?.filter((row) => row.state === 'new').length ?? 0)

function choose(value: string): void {
  form.value.example = value
  form.value.place = example.value?.place ?? ''
}

async function check(): Promise<void> {
  await run(async () => { rows.value = (await checkPlaces(form.value)).map((row, number) => ({ ...row, key: `place ${String(number)}` })) })
}

async function preview(place: string): Promise<void> {
  await run(async () => { shown.value = { place, texts: await previewPlace({ example: form.value.example, place: form.value.place, new: place }) } })
}

async function make(): Promise<void> {
  let made: string[] = []
  const done = await run(async () => { made = await makePlaces(form.value) })
  if (done) await router.push({ path: '/website/concepten', state: { made } })
  // The message is about the form.
  else rows.value = null
}

onMounted(async () => {
  try {
    choices.value = await fetchPlaceExamples()
  } catch (problem) {
    loadError.value = problem instanceof ApiError ? problem.userMessage : 'Onbekende fout'
  }
})
</script>

<template>
  <UiPageHeader title="Plaatspagina's maken">
    <template #actions>
      <UiButton
        v-if="rows"
        @click="rows = null"
      >
        ‹ Terug naar invoer
      </UiButton>
      <RouterLink
        v-else
        class="site-back"
        to="/website/concepten"
      >
        ‹ Concepten
      </RouterLink>
    </template>
  </UiPageHeader>
  <UiAlert
    v-if="loadError ?? error"
    tone="error"
  >
    {{ loadError ?? error }}
  </UiAlert>
  <form
    v-if="rows === null"
    novalidate
    @submit.prevent="check"
  >
    <UiCard>
      <div class="site-places">
        <UiField
          v-slot="{ id, describedBy, invalid }"
          label="Voorbeeldpagina"
          hint="Deze pagina wordt gekopieerd zoals bezoekers hem zien. Aan de pagina zelf verandert niets."
          :error="fieldError('example')"
          required
        >
          <UiSelect
            :id="id"
            :model-value="form.example"
            :options="options"
            :described-by="describedBy"
            :invalid="invalid"
            @update:model-value="choose"
          />
        </UiField>
        <UiField
          v-slot="{ id, describedBy, invalid }"
          label="Te vervangen plaatsnaam"
          hint="Zoals hij op de voorbeeldpagina staat."
          :error="fieldError('place')"
          required
        >
          <UiInput
            :id="id"
            v-model="form.place"
            :described-by="describedBy"
            :invalid="invalid"
          />
        </UiField>
        <UiField
          v-slot="{ id, describedBy, invalid }"
          label="Nieuwe plaatsnamen (1 per regel)"
          :hint="`Hoogstens ${String(choices?.max ?? 100)} tegelijk, met hoofdletters zoals ze op de pagina moeten komen.`"
          :error="fieldError('places')"
          required
        >
          <UiTextarea
            :id="id"
            v-model="form.places"
            :rows="8"
            :described-by="describedBy"
            :invalid="invalid"
          />
        </UiField>
        <div>
          <UiButton
            type="submit"
            variant="primary"
            :busy="busy"
          >
            Controleren
          </UiButton>
        </div>
      </div>
    </UiCard>
  </form>
  <template v-else>
    <p class="site-hint">
      Voorbeeldpagina: {{ example?.label }}. De plaatsnaam wordt aangepast in titel, tekst, webadres en Google-omschrijving. Er is nog niets aangemaakt.
    </p>
    <UiTable
      :columns="COLUMNS"
      :rows="rows"
      :row-key="(row) => row.key"
      caption="Controle"
    >
      <template #cell-state="{ row }">
        <span :class="row.state === 'new' ? 'site-fresh' : 'site-skip'">{{ STATES[row.state] }}</span>
      </template>
      <template #cell-example="{ row }">
        <UiButton
          v-if="row.state === 'new'"
          :disabled="busy"
          :aria-label="`Bekijken: ${row.place}`"
          @click="preview(row.place)"
        >
          Bekijken
        </UiButton>
      </template>
    </UiTable>
    <div class="site-bar">
      <UiButton
        variant="primary"
        :busy="busy"
        :disabled="fresh === 0"
        @click="make"
      >
        {{ fresh === 1 ? '1 pagina als concept maken' : `${String(fresh)} pagina's als concept maken` }}
      </UiButton>
    </div>
  </template>
  <PlacePreview
    v-if="shown"
    v-bind="shown"
    :old="form.place"
    @close="shown = null"
  />
</template>

<style scoped>
.site-back {
  display: inline-block;
  padding: 8px 0;
}

.site-places {
  display: grid;
  gap: 16px;
}

.site-hint {
  color: var(--color-text-muted);
}

.site-bar {
  margin: 16px 0;
}

.site-fresh {
  color: var(--at-green);
  font-weight: 600;
}

.site-skip {
  color: var(--color-warning);
}
</style>
