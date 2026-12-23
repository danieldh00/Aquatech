<script setup lang="ts">
import { computed, onBeforeUnmount, reactive, ref, watch } from 'vue'

import { fetchChoiceOptions, saveArticleTime, type Choice, type ChoiceOption } from '@/api/quote-installation'
import type { ArticleHit } from '@/api/quotes'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiField from '@/components/ui/UiField.vue'
import UiInput from '@/components/ui/UiInput.vue'
import UiPill from '@/components/ui/UiPill.vue'
import UiSelect from '@/components/ui/UiSelect.vue'
import { useSubmit } from '@/composables/useSubmit'
import { can } from '@/session'
import { inputToCents, numberToInput } from '@/utils/money'
import { UNREADABLE_NUMBER } from '@/utils/number-input'

import ArticlePicker from './ArticlePicker.vue'
import { newKey } from './installation-form'

/**
 * The choice fields of an installation template (Melding: TAK-0367). One field decides the time: the list below it shows
 * the installation time of its articles, which is the same field as on the article itself and is saved there at once.
 */
const props = defineProps<{ categories: { id: string; name: string }[]; unit: string; fieldError: (field: string) => string | undefined }>()
const choices = defineModel<Choice[]>('choices', { required: true })
const timeChoice = defineModel<string | null>('timeChoice', { required: true })

const editable = computed(() => can('instellingen.bewerken'))
const options = ref(new Map<string, ChoiceOption[]>())
const failed = ref(false)
/** Names of articles that were picked just now. */
const picked = reactive(new Map<string, string>())
const saving = useSubmit()
const saved = ref<string | null>(null)

const sources = computed(() => [{ value: '', label: 'Zelf gekozen artikelen' }, ...props.categories.map((category) => ({ value: category.id, label: category.name }))])
const choiceOptions = computed(() => choices.value.map((choice) => ({ value: choice.key, label: choice.name.trim() || 'Keuze zonder naam' })))
const timed = computed(() => options.value.get(timeChoice.value ?? '') ?? [])

let timer: ReturnType<typeof setTimeout> | undefined
let request = 0
// Only where the articles come from matters, not every letter of a name.
watch(() => JSON.stringify([choices.value.map((choice) => [choice.key, choice.category_id, choice.article_ids]), timeChoice.value]), () => {
  clearTimeout(timer)
  const mine = ++request
  if (choices.value.length === 0) {
    options.value = new Map()
    return
  }
  timer = setTimeout(() => {
    fetchChoiceOptions(choices.value.map((choice) => ({ ...choice, name: choice.name.trim() || 'Keuze' })), timeChoice.value, null)
      .then((found) => {
        if (mine !== request) return
        options.value = found
        failed.value = false
      })
      .catch(() => { if (mine === request) failed.value = true })
  }, 200)
}, { immediate: true })
onBeforeUnmount(() => {
  clearTimeout(timer)
  request++
})

function add(): void {
  const choice: Choice = { key: newKey(), name: '', category_id: null, article_ids: [], default_article_id: null, quantity_hundredths: 100 }
  choices.value.push(choice)
  timeChoice.value ??= choice.key
}

function remove(index: number): void {
  choices.value.splice(index, 1)
  if (!choices.value.some((choice) => choice.key === timeChoice.value)) timeChoice.value = choices.value[0]?.key ?? null
}

function setSource(choice: Choice, category: string): void {
  Object.assign(choice, { category_id: category === '' ? null : category, article_ids: [], default_article_id: null })
}

function addArticle(choice: Choice, hit: ArticleHit): void {
  if (choice.article_ids.includes(hit.id)) return
  picked.set(hit.id, `${hit.code ?? ''} ${hit.name}`.trim())
  choice.article_ids.push(hit.id)
  choice.default_article_id ??= hit.id
}

function removeArticle(choice: Choice, id: string): void {
  choice.article_ids = choice.article_ids.filter((other) => other !== id)
  if (choice.default_article_id === id) choice.default_article_id = null
}

function nameOf(choice: Choice, id: string): string {
  const found = options.value.get(choice.key)?.find((option) => option.id === id)
  return found === undefined ? (picked.get(id) ?? 'Artikel dat niet meer te koop is') : `${found.code} ${found.name}`
}

function defaultsOf(choice: Choice): { value: string; label: string }[] {
  const list = (options.value.get(choice.key) ?? []).map((option) => ({ value: option.id, label: `${option.code} ${option.name}` }))
  const current = choice.default_article_id
  if (current !== null && !list.some((option) => option.value === current)) list.unshift({ value: current, label: nameOf(choice, current) })
  return [{ value: '', label: 'Geen' }, ...list]
}

/** What was typed per choice field while it cannot be read; its quantity is NaN then, which the form around refuses. */
const unreadable = ref<Record<string, string>>({})

function setQuantity(choice: Choice, text: string): void {
  const quantity = inputToCents(text)
  choice.quantity_hundredths = quantity === undefined ? Number.NaN : (quantity ?? 0)
  const others = Object.entries(unreadable.value).filter(([key]) => key !== choice.key)
  unreadable.value = Object.fromEntries(quantity === undefined ? [...others, [choice.key, text]] : others)
}

/** The time goes to the article itself, so every template and quote sees it. */
async function saveTime(option: ChoiceOption, text: string): Promise<void> {
  const minutes = inputToCents(text)
  if (minutes === undefined) {
    saving.error.value = `${option.code}: ${UNREADABLE_NUMBER}`
    return
  }
  if (minutes === null || minutes === option.minutes_hundredths) return
  saved.value = null
  await saving.run(async () => {
    await saveArticleTime(option.id, minutes, true)
    option.minutes_hundredths = minutes
    saved.value = `Tijd van ${option.code} is opgeslagen bij het artikel.`
  })
}
</script>

<template>
  <h3 class="qt-heading">
    Keuzes
  </h3>
  <p class="qt-sub">
    Op de offerte kies je per veld een artikel. Zonder keuzes heeft elke {{ unit }} hetzelfde materiaal.
  </p>
  <UiAlert
    v-if="failed"
    tone="error"
  >
    De artikelen van de keuzes konden niet worden geladen.
  </UiAlert>
  <div
    v-for="(choice, index) in choices"
    :key="choice.key"
    class="qt-choice"
    role="group"
    :aria-label="choice.name || `Keuze ${String(index + 1)}`"
  >
    <UiField
      v-slot="{ id, describedBy, invalid }"
      label="Naam van de keuze"
      required
      :error="fieldError(`template.choices.${String(index)}.name`)"
    >
      <UiInput
        :id="id"
        v-model="choice.name"
        placeholder="Bijvoorbeeld Sproeier"
        :described-by="describedBy"
        :invalid="invalid"
      />
    </UiField>
    <UiField
      v-slot="{ id }"
      label="Kiezen uit"
    >
      <UiSelect
        :id="id"
        :model-value="choice.category_id ?? ''"
        :options="sources"
        @update:model-value="setSource(choice, $event)"
      />
    </UiField>
    <UiField
      v-slot="{ id }"
      label="Standaard"
    >
      <UiSelect
        :id="id"
        :model-value="choice.default_article_id ?? ''"
        :options="defaultsOf(choice)"
        @update:model-value="choice.default_article_id = $event === '' ? null : $event"
      />
    </UiField>
    <UiField
      v-slot="{ id, invalid }"
      :label="`Aantal per ${unit}`"
      :error="unreadable[choice.key] === undefined ? undefined : UNREADABLE_NUMBER"
    >
      <UiInput
        :id="id"
        :model-value="unreadable[choice.key] ?? numberToInput(choice.quantity_hundredths)"
        :invalid="invalid"
        inputmode="decimal"
        @change="setQuantity(choice, ($event.target as HTMLInputElement).value)"
      />
    </UiField>
    <UiButton
      v-if="editable"
      class="qt-line-remove"
      variant="ghost"
      :aria-label="`Keuze ${choice.name || String(index + 1)} verwijderen`"
      @click="remove(index)"
    >
      ×
    </UiButton>
    <div
      v-if="choice.category_id === null"
      class="qt-choice__articles"
    >
      <span
        v-for="id in choice.article_ids"
        :key="id"
        class="qt-choice__article"
      >
        {{ nameOf(choice, id) }}
        <UiButton
          v-if="editable"
          variant="ghost"
          :aria-label="`${nameOf(choice, id)} uit de keuze halen`"
          @click="removeArticle(choice, id)"
        >
          ×
        </UiButton>
      </span>
      <ArticlePicker
        v-if="editable"
        label="+ Artikel in deze keuze"
        @pick="addArticle(choice, $event)"
      />
    </div>
  </div>
  <div
    v-if="editable && choices.length < 10"
    class="qt-place"
  >
    <UiButton @click="add">
      + Keuze
    </UiButton>
  </div>
  <template v-if="choices.length > 0">
    <UiField
      v-slot="{ id, describedBy }"
      label="Tijd hangt af van"
      hint="De montagetijd van het gekozen artikel telt voor de hele set. De andere keuzes tellen geen tijd."
    >
      <UiSelect
        :id="id"
        :model-value="timeChoice ?? ''"
        :options="choiceOptions"
        :described-by="describedBy"
        @update:model-value="timeChoice = $event"
      />
    </UiField>
    <UiAlert
      v-if="saving.error.value"
      tone="error"
    >
      {{ saving.error.value }}
    </UiAlert>
    <UiAlert
      v-else-if="saved"
      tone="success"
    >
      {{ saved }}
    </UiAlert>
    <ul
      v-if="timed.length > 0"
      class="qt-times"
      aria-label="Montagetijd per artikel"
      tabindex="0"
    >
      <li
        v-for="option in timed"
        :key="option.id"
      >
        <span>{{ option.code }} {{ option.name }}</span>
        <UiPill
          v-if="option.minutes_hundredths === null"
          tone="warning"
        >
          geen tijd
        </UiPill>
        <UiInput
          v-if="can('artikelen.bewerken')"
          :model-value="numberToInput(option.minutes_hundredths)"
          inputmode="decimal"
          placeholder="min"
          :aria-label="`Montagetijd van ${option.code} in minuten`"
          @change="saveTime(option, ($event.target as HTMLInputElement).value)"
        />
        <span v-else>{{ option.minutes_hundredths === null ? '' : `${numberToInput(option.minutes_hundredths)} min` }}</span>
      </li>
    </ul>
  </template>
</template>
