<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { useRouter } from 'vue-router'

import { copySubItem, fetchArticle, type Article, type SubItemInput } from '@/api/articles'
import { ApiError } from '@/api/errors'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiDialog from '@/components/ui/UiDialog.vue'
import UiField from '@/components/ui/UiField.vue'
import UiFormGrid from '@/components/ui/UiFormGrid.vue'
import UiInput from '@/components/ui/UiInput.vue'
import { useSubmit } from '@/composables/useSubmit'
import { can } from '@/session'
import { fieldErrorText } from '@/utils/fieldErrors'
import { centsToInput, inputToCents } from '@/utils/money'
import { nameForValue } from '@/utils/variant-names'
import { OPTION_VALUE_INFO, OPTION_VALUE_LABEL, OPTION_VALUE_PLACEHOLDER } from './optionValue'

/**
 * "Kopiëren" of a sub-article (Melding: TAK-0137): a short form with the new option value, name, code and prices, filled
 * from the original. Suppliers, category, packagings, texts and the rest come along on the server; stock, EAN and history do not.
 */

const props = defineProps<{ group: Article; source: { id: string; code: string; name: string; sub_values: Record<string, string> } | null }>()
const emit = defineEmits<{ saved: [group: Article] }>()
const open = defineModel<boolean>('open', { default: false })

const router = useRouter()
const submit = useSubmit()
const loadError = ref<string | null>(null)
const priceError = ref<string | null>(null)
const copied = ref(0)

type CopyForm = { values: Record<string, string>; diameter: string; thread: string; name: string; code: string; cost: string; sale: string }
const form = ref<CopyForm>({ values: {}, diameter: '', thread: '', name: '', code: '', cost: '', sale: '' })
/** The option values of the original, to rewrite the name when a value changes. */
const originalValues = ref<Record<string, string>>({})
/** Once the name is typed by hand it no longer follows the values. */
const nameTouched = ref(false)

const hasKind = computed(() => props.group.sub_group_id !== null)

/** Fills the form from the original (its prices come from the article itself, the list row has no cost price). */
async function load(): Promise<void> {
  const source = props.source
  if (source === null) return
  loadError.value = null
  priceError.value = null
  submit.error.value = null
  submit.fieldErrors.value = {}
  nameTouched.value = false
  originalValues.value = { ...source.sub_values }
  form.value = { values: { ...source.sub_values }, diameter: '', thread: '', name: source.name, code: '', cost: '', sale: '' }
  try {
    const article = await fetchArticle(source.id)
    form.value.cost = centsToInput(article.cost_price_cents)
    form.value.sale = centsToInput(article.sale_price_cents)
  } catch (caught) {
    loadError.value = caught instanceof ApiError ? caught.userMessage : 'Onbekende fout'
  }
}

watch(open, (value) => {
  if (value) {
    copied.value = 0
    void load()
  }
}, { immediate: true })

/** The name follows the typed option value as long as the name was not typed by hand. */
function valueChanged(): void {
  if (nameTouched.value) return
  let name = props.source?.name ?? ''
  for (const [option, oldValue] of Object.entries(originalValues.value)) name = nameForValue(name, oldValue, form.value.values[option] ?? '')
  form.value.name = name
}

const errorText = computed(() => {
  if (priceError.value !== null) return priceError.value
  const labels: Record<string, string> = { diameter: 'Diameter', thread: 'Draadmaat', name: 'Naam', code: 'Code', cost_price_cents: 'Inkoopprijs', sale_price_cents: 'Verkoopprijs', article: 'Subartikel' }
  for (const option of props.group.options ?? []) labels[`values.${option.name}`] = option.name
  return fieldErrorText(submit.fieldErrors.value, labels) ?? submit.error.value ?? loadError.value
})

/** Saves the copy; true on success. Without a new code the user types one, so the form is not cleared for a next copy. */
async function save(): Promise<Article | null> {
  const source = props.source
  if (source === null) return null
  priceError.value = null
  const cost = inputToCents(form.value.cost)
  const sale = inputToCents(form.value.sale)
  if (cost === undefined || sale === undefined) {
    priceError.value = 'Geen geldig bedrag'
    return null
  }
  const optional = (text: string): string | null => (text.trim() === '' ? null : text.trim())
  const input: SubItemInput = {
    values: Object.fromEntries(Object.entries(form.value.values).map(([name, value]) => [name, value.trim()])),
    name: optional(form.value.name),
    code: hasKind.value ? null : optional(form.value.code),
    diameter: hasKind.value ? optional(form.value.diameter) : null,
    thread: hasKind.value ? optional(form.value.thread) : null,
    cost_price_cents: cost,
    sale_price_cents: sale,
  }
  const result: { article: Article | null } = { article: null }
  const ok = await submit.run(async () => {
    result.article = await copySubItem(source.id, input)
  })
  return ok ? result.article : null
}

/** "Opslaan en openen": the new sub-article opens. */
async function saveAndOpen(): Promise<void> {
  const article = await save()
  if (article === null) return
  open.value = false
  emit('saved', await fetchArticle(props.group.id))
  await router.push({ name: 'article', params: { id: article.id } })
}

/** "Opslaan en nog een kopie": the list is refreshed and the form stays for the next size, with an empty code. */
async function saveAndAgain(): Promise<void> {
  const article = await save()
  if (article === null) return
  copied.value += 1
  emit('saved', await fetchArticle(props.group.id))
  form.value.code = ''
  form.value.diameter = ''
  form.value.thread = ''
}
</script>

<template>
  <UiDialog
    v-model:open="open"
    :title="source ? `Kopie van ${source.code}` : 'Kopie'"
  >
    <p class="copy__hint">
      Alles wat bij het artikel hoort komt mee (categorie, leverancier, verpakkingen, tekst, verzending, prijsfactor); voorraad, EAN en historie niet.
    </p>
    <UiAlert
      v-if="errorText"
      tone="error"
    >
      {{ errorText }}
    </UiAlert>
    <UiAlert
      v-if="copied > 0"
      tone="success"
    >
      {{ copied }} {{ copied === 1 ? 'kopie' : 'kopieën' }} gemaakt.
    </UiAlert>
    <form
      novalidate
      aria-label="Subartikel kopiëren"
      @submit.prevent="saveAndOpen"
    >
      <UiFormGrid :columns="2">
        <UiField
          v-for="option in group.options ?? []"
          :key="option.name"
          v-slot="{ id, describedBy, invalid }"
          :label="(group.options ?? []).length === 1 ? OPTION_VALUE_LABEL : option.name"
          :hint="(group.options ?? []).length === 1 ? OPTION_VALUE_INFO : undefined"
          :status="option.values.length > 0 ? `Bestaand: ${option.values.join(', ')}. Een nieuwe waarde mag ook.` : undefined"
          :error="submit.fieldError(`values.${option.name}`)"
        >
          <UiInput
            :id="id"
            v-model="form.values[option.name]"
            :described-by="describedBy"
            :invalid="invalid"
            :placeholder="OPTION_VALUE_PLACEHOLDER"
            autocomplete="off"
            @update:model-value="valueChanged()"
          />
        </UiField>
        <UiField
          v-if="hasKind"
          v-slot="{ id, describedBy, invalid }"
          label="Diameter"
          :error="submit.fieldError('diameter')"
        >
          <UiInput
            :id="id"
            v-model="form.diameter"
            :described-by="describedBy"
            :invalid="invalid"
            autocomplete="off"
          />
        </UiField>
        <UiField
          v-if="hasKind"
          v-slot="{ id, describedBy, invalid }"
          label="Draadmaat"
          :error="submit.fieldError('thread')"
        >
          <UiInput
            :id="id"
            v-model="form.thread"
            :described-by="describedBy"
            :invalid="invalid"
            autocomplete="off"
          />
        </UiField>
        <UiField
          v-slot="{ id, describedBy, invalid }"
          class="full"
          label="Naam"
          hint="Volgt de waarde zolang je hem niet zelf wijzigt."
          :error="submit.fieldError('name')"
        >
          <UiInput
            :id="id"
            v-model="form.name"
            :described-by="describedBy"
            :invalid="invalid"
            autocomplete="off"
            @update:model-value="nameTouched = true"
          />
        </UiField>
        <UiField
          v-if="!hasKind"
          v-slot="{ id, describedBy, invalid }"
          label="Code"
          hint="Typ een eigen, unieke code."
          :error="submit.fieldError('code')"
        >
          <UiInput
            :id="id"
            v-model="form.code"
            :described-by="describedBy"
            :invalid="invalid"
            autocomplete="off"
          />
        </UiField>
        <UiField
          v-if="can('artikelen.prijzen')"
          v-slot="{ id, describedBy, invalid }"
          label="Inkoopprijs"
          :error="submit.fieldError('cost_price_cents')"
        >
          <UiInput
            :id="id"
            v-model="form.cost"
            inputmode="decimal"
            :described-by="describedBy"
            :invalid="invalid"
          />
        </UiField>
        <UiField
          v-if="can('artikelen.prijzen')"
          v-slot="{ id, describedBy, invalid }"
          label="Verkoopprijs"
          :error="submit.fieldError('sale_price_cents')"
        >
          <UiInput
            :id="id"
            v-model="form.sale"
            inputmode="decimal"
            :described-by="describedBy"
            :invalid="invalid"
          />
        </UiField>
      </UiFormGrid>
    </form>
    <template #actions>
      <UiButton @click="open = false">
        Annuleren
      </UiButton>
      <UiButton
        :busy="submit.busy.value"
        @click="saveAndAgain"
      >
        Opslaan en nog een kopie
      </UiButton>
      <UiButton
        variant="primary"
        :busy="submit.busy.value"
        @click="saveAndOpen"
      >
        Opslaan en openen
      </UiButton>
    </template>
  </UiDialog>
</template>

<style scoped>
.copy__hint {
  margin: 0 0 12px;
  color: var(--color-text-muted);
  font-size: 0.8125rem;
}
</style>
