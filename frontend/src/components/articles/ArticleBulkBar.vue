<script setup lang="ts">
import { computed, ref, useTemplateRef } from 'vue'

import { bulkArticles, categoryLabels, type ArticleSummary, type BulkArticleAction, type BulkArticleChanges, type BulkArticlesResult, type Catalogue } from '@/api/articles'
import { ApiError } from '@/api/errors'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiDialog from '@/components/ui/UiDialog.vue'
import UiField from '@/components/ui/UiField.vue'
import UiFormGrid from '@/components/ui/UiFormGrid.vue'
import UiSelect from '@/components/ui/UiSelect.vue'

import ArticleBulkPrices from './ArticleBulkPrices.vue'

/**
 * Balk onder de artikellijst voor de gekozen rijen (TAK-0009, TAK-0014): archiveren, uit het archief halen en
 * categorie, eenheid of voorraadbeheer wijzigen. Een artikelgroep telt niet als artikel in de teller; de server
 * archiveert een groep alleen als er geen actief subartikel overblijft en meldt wat hij heeft laten staan.
 */
const props = defineProps<{ selected: readonly ArticleSummary[]; catalogue: Catalogue | null }>()
const emit = defineEmits<{ done: [] }>()

const KEEP = '__keep__'
const CLEAR = '__clear__'

const busy = ref(false)
const error = ref<string | null>(null)
const result = ref<BulkArticlesResult | null>(null)
const dialogOpen = ref(false)
const pricesOpen = ref(false)
const pricesDialog = useTemplateRef<{ reset: () => void }>('pricesDialog')
const pricesMessage = ref<string | null>(null)
const category = ref(KEEP)
const unit = ref(KEEP)
const stockManaged = ref(KEEP)

const articleCount = computed(() => props.selected.filter((row) => !row.is_group).length)
const groupCount = computed(() => props.selected.length - articleCount.value)
const labels = computed(() => categoryLabels(props.catalogue?.categories ?? []))
const categoryOptions = computed(() => [
  { value: KEEP, label: 'Geen verandering' },
  { value: CLEAR, label: 'Geen categorie' },
  ...(props.catalogue?.categories ?? [])
    .filter((item) => item.level >= 2 && !item.archived)
    .map((item) => ({ value: item.id, label: labels.value.get(item.id) ?? item.name })),
])
const unitOptions = computed(() => [{ value: KEEP, label: 'Geen verandering' }, ...(props.catalogue?.units ?? []).map((item) => ({ value: item.name, label: item.name }))])
const stockOptions = [
  { value: KEEP, label: 'Geen verandering' },
  { value: 'yes', label: 'Voorraad bijhouden' },
  { value: 'no', label: 'Voorraad niet bijhouden' },
]
const nothingChosen = computed(() => category.value === KEEP && unit.value === KEEP && stockManaged.value === KEEP)

/** Runs one action on the selection and reports what was done and what was left alone. */
async function run(action: BulkArticleAction, changes: BulkArticleChanges = {}): Promise<void> {
  busy.value = true
  error.value = null
  try {
    result.value = await bulkArticles(action, props.selected.map((row) => row.id), changes)
    dialogOpen.value = false
    emit('done')
  } catch (caught) {
    error.value = caught instanceof ApiError ? caught.userMessage : 'Onbekende fout'
  } finally {
    busy.value = false
  }
}

/** Sends only the fields that were changed in the dialog. */
async function submitChanges(): Promise<void> {
  const changes: BulkArticleChanges = {}
  if (category.value !== KEEP) changes.category_id = category.value === CLEAR ? null : category.value
  if (unit.value !== KEEP) changes.unit = unit.value
  if (stockManaged.value !== KEEP) changes.stock_managed = stockManaged.value === 'yes'
  await run('set', changes)
}

function openPrices(): void {
  pricesDialog.value?.reset()
  pricesMessage.value = null
  pricesOpen.value = true
}

function pricesDone(message: string): void {
  pricesMessage.value = message
  emit('done')
}

function openDialog(): void {
  category.value = KEEP
  unit.value = KEEP
  stockManaged.value = KEEP
  error.value = null
  dialogOpen.value = true
}
</script>

<template>
  <div
    v-if="selected.length > 0"
    class="article-bulk"
  >
    <span>
      {{ articleCount }} {{ articleCount === 1 ? 'artikel' : 'artikelen' }} gekozen<template v-if="groupCount > 0"> (+ {{ groupCount }} {{ groupCount === 1 ? 'artikelgroep' : 'artikelgroepen' }})</template>
    </span>
    <UiButton
      :busy="busy"
      @click="run('archive')"
    >
      Archiveren
    </UiButton>
    <UiButton
      :busy="busy"
      @click="run('restore')"
    >
      Uit archief halen
    </UiButton>
    <UiButton
      :busy="busy"
      @click="openDialog"
    >
      Bulk bewerken
    </UiButton>
    <UiButton
      :busy="busy"
      @click="openPrices"
    >
      Prijzen wijzigen
    </UiButton>
  </div>
  <UiAlert
    v-if="pricesMessage"
    tone="success"
  >
    {{ pricesMessage }}
  </UiAlert>
  <UiAlert
    v-if="error && !dialogOpen"
    tone="error"
  >
    {{ error }}
  </UiAlert>
  <UiAlert
    v-if="result"
    :tone="result.blocked.length > 0 ? 'warning' : 'success'"
  >
    {{ result.done }} {{ result.done === 1 ? 'artikel' : 'artikelen' }} aangepast.
    <ul v-if="result.blocked.length > 0">
      <li
        v-for="item in result.blocked"
        :key="item.id"
      >
        {{ item.code }} {{ item.name }}: {{ item.reason }}
      </li>
    </ul>
  </UiAlert>

  <UiDialog
    v-model:open="dialogOpen"
    title="Bulk bewerken"
  >
    <form
      id="article-bulk-form"
      novalidate
      @submit.prevent="submitChanges"
    >
      <p>Wijzigt {{ selected.length }} gekozen rijen. Een subartikel volgt categorie en eenheid van zijn groep: kies de groep zelf.</p>
      <UiFormGrid>
        <UiField
          v-slot="{ id, describedBy }"
          label="Categorie"
        >
          <UiSelect
            :id="id"
            v-model="category"
            :described-by="describedBy"
            :options="categoryOptions"
          />
        </UiField>
        <UiField
          v-slot="{ id, describedBy }"
          label="Eenheid"
        >
          <UiSelect
            :id="id"
            v-model="unit"
            :described-by="describedBy"
            :options="unitOptions"
          />
        </UiField>
        <UiField
          v-slot="{ id, describedBy }"
          label="Voorraadbeheer"
        >
          <UiSelect
            :id="id"
            v-model="stockManaged"
            :described-by="describedBy"
            :options="stockOptions"
          />
        </UiField>
        <UiAlert
          v-if="error"
          class="full"
          tone="error"
        >
          {{ error }}
        </UiAlert>
      </UiFormGrid>
    </form>
    <template #actions>
      <UiButton @click="dialogOpen = false">
        Annuleren
      </UiButton>
      <UiButton
        type="submit"
        form="article-bulk-form"
        variant="primary"
        :busy="busy"
        :disabled="nothingChosen"
      >
        Doorvoeren
      </UiButton>
    </template>
  </UiDialog>
  <ArticleBulkPrices
    ref="pricesDialog"
    v-model:open="pricesOpen"
    :ids="selected.map((row) => row.id)"
    @done="pricesDone"
  />
</template>

<style scoped>
.article-bulk {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 12px;
  margin-top: 16px;
}
</style>
