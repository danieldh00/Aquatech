<script setup lang="ts">
import { onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'

import { createWorkOrder, fetchWorkOrderSources, workOrderDate, type WorkOrderSource } from '@/api/workorders'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiField from '@/components/ui/UiField.vue'
import UiInput from '@/components/ui/UiInput.vue'
import { useSubmit } from '@/composables/useSubmit'
import { can } from '@/session'

import { useWorkOrderEditorContext } from './useWorkOrderEditor'

/**
 * The first block of a new work order (Melding: TAK-0353): made from an accepted quote, from a sales order, or empty. A click
 * on a quote or order makes the work order at once; only an empty one needs the form below. `?offerte=<id>` and
 * `?bestelling=<id>` make it straight away, for a button on another screen.
 */
type Mode = 'quotes' | 'orders' | 'empty'

const mode = defineModel<Mode>({ required: true })

const { form, saving } = useWorkOrderEditorContext()
const route = useRoute()
const router = useRouter()

const SEARCH_DELAY_MS = 300
const MODES: { value: Mode; label: string; right: string }[] = [
  { value: 'quotes', label: 'Uit geaccordeerde offerte', right: 'offertes.inzien' },
  { value: 'orders', label: 'Uit bestelling', right: 'verkooporders.inzien' },
  { value: 'empty', label: 'Lege werkorder', right: 'werkorders.bewerken' },
]
const modes = MODES.filter((option) => can(option.right))

const search = ref('')
const sources = ref<WorkOrderSource[] | null>(null)
const loading = useSubmit()
const making = useSubmit()
let timer: ReturnType<typeof setTimeout> | undefined
// Only the answer of the newest search counts.
let requestNumber = 0

async function load(): Promise<void> {
  const kind = mode.value
  const current = ++requestNumber
  if (kind === 'empty') return
  loading.error.value = null
  const found: { list: WorkOrderSource[] | null } = { list: null }
  loading.busy.value = false
  await loading.run(async () => { found.list = await fetchWorkOrderSources(kind, search.value) })
  if (current === requestNumber && found.list !== null) sources.value = found.list
}

watch(mode, () => {
  sources.value = null
  search.value = ''
  void load()
})
watch(search, () => {
  clearTimeout(timer)
  timer = setTimeout(() => void load(), SEARCH_DELAY_MS)
})
onBeforeUnmount(() => { clearTimeout(timer) })

/** Makes the work order and opens it; an order that has one already opens that one. */
async function make(source: { quote_id: string } | { order_id: string }): Promise<void> {
  const made = { id: '' }
  const ok = await making.run(async () => { made.id = (await createWorkOrder(source)).id })
  if (ok) await router.replace({ name: 'workorder', params: { id: made.id } })
}

function choose(source: WorkOrderSource): void {
  void make(mode.value === 'quotes' ? { quote_id: source.id } : { order_id: source.id })
}

onMounted(() => {
  const { offerte, bestelling } = route.query
  if (typeof offerte === 'string' && offerte !== '') void make({ quote_id: offerte })
  else if (typeof bestelling === 'string' && bestelling !== '') void make({ order_id: bestelling })
  else void load()
})
</script>

<template>
  <UiCard title="Waar komt de werkorder vandaan?">
    <div class="wo-stack">
      <fieldset class="wo-source">
        <legend class="hidden-label">
          Herkomst
        </legend>
        <label
          v-for="option in modes"
          :key="option.value"
          class="wo-check"
        >
          <input
            v-model="mode"
            type="radio"
            name="wo-source"
            :value="option.value"
          >
          {{ option.label }}
        </label>
      </fieldset>
      <UiAlert
        v-if="making.error.value ?? loading.error.value"
        tone="error"
      >
        {{ making.error.value ?? loading.error.value }}
      </UiAlert>
      <UiField
        v-if="mode === 'empty'"
        v-slot="{ id, describedBy, invalid }"
        label="Titel"
        hint="Waar gaat de klus over, bijvoorbeeld: Reparatie magneetventiel achtertuin."
        :error="saving.fieldError('title')"
      >
        <UiInput
          :id="id"
          v-model="form.title"
          autocomplete="off"
          :described-by="describedBy"
          :invalid="invalid"
        />
      </UiField>
      <template v-else>
        <UiField
          v-slot="{ id, describedBy }"
          :label="mode === 'quotes' ? 'Offerte zoeken' : 'Bestelling zoeken'"
          hint="Klik op een regel om de werkorder te maken."
        >
          <UiInput
            :id="id"
            v-model="search"
            type="search"
            autocomplete="off"
            placeholder="Nummer, klant of omschrijving"
            :described-by="describedBy"
          />
        </UiField>
        <p
          v-if="making.busy.value || sources === null"
          aria-busy="true"
        >
          {{ making.busy.value ? 'Werkorder maken…' : 'Laden…' }}
        </p>
        <p
          v-else-if="sources.length === 0"
          class="wo-sub"
        >
          {{ mode === 'quotes' ? 'Geen geaccordeerde offerte zonder werkorder gevonden.' : 'Geen open bestelling zonder werkorder gevonden.' }}
        </p>
        <ul
          v-else
          class="wo-source__list"
        >
          <li
            v-for="source in sources"
            :key="source.id"
          >
            <button
              type="button"
              @click="choose(source)"
            >
              <span class="wo-name">{{ [source.number, source.customer_name].filter(Boolean).join(' · ') }}</span>
              <span class="wo-sub">{{ [source.title, workOrderDate(source.date)].filter(Boolean).join(' · ') }}</span>
            </button>
          </li>
        </ul>
      </template>
    </div>
  </UiCard>
</template>

<style scoped>
.wo-source {
  display: flex;
  flex-wrap: wrap;
  gap: 8px 20px;
  margin: 0;
  padding: 0;
  border: 0;
}

.wo-source__list {
  max-height: 480px;
  margin: 0;
  padding: 0;
  overflow-y: auto;
  border: 1px solid var(--color-border);
  border-radius: var(--radius-md);
  list-style: none;
}

.wo-source__list li + li {
  border-top: 1px solid var(--color-border);
}

.wo-source__list button {
  width: 100%;
  min-height: 44px;
  padding: 8px 12px;
  border: 0;
  background: none;
  color: var(--color-text);
  font: inherit;
  text-align: left;
  cursor: pointer;
}

.wo-source__list button:hover,
.wo-source__list button:focus-visible {
  background: var(--color-popup-hover);
}
</style>
