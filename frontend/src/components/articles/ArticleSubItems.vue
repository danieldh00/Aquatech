<script setup lang="ts">
import { ref, watch } from 'vue'

import { createSubItem, type Article, type SubItemInput } from '@/api/articles'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiField from '@/components/ui/UiField.vue'
import UiFormGrid from '@/components/ui/UiFormGrid.vue'
import UiInput from '@/components/ui/UiInput.vue'
import UiPill from '@/components/ui/UiPill.vue'
import UiTable from '@/components/ui/UiTable.vue'
import { useSubmit } from '@/composables/useSubmit'
import { formatCents, inputToCents } from '@/utils/money'

/** Card "Subartikelen" of an article group: the list and the form to add one. */

const props = defineProps<{ group: Article }>()
const emit = defineEmits<{ saved: [article: Article] }>()

const columns = [
  { key: 'code', label: 'Code' },
  { key: 'name', label: 'Naam' },
  { key: 'values', label: 'Waarden' },
  { key: 'price', label: 'Verkoopprijs', align: 'right' as const },
  { key: 'status', label: 'Status' },
]

const form = ref<{ values: Record<string, string>; diameter: string; thread: string; name: string; code: string; cost: string; sale: string }>({ values: {}, diameter: '', thread: '', name: '', code: '', cost: '', sale: '' })
const submit = useSubmit()

function reset(): void {
  const values: Record<string, string> = {}
  for (const option of props.group.options ?? []) values[option.name] = ''
  form.value = { values, diameter: '', thread: '', name: '', code: '', cost: '', sale: '' }
}

watch(() => props.group.id, reset, { immediate: true })

/** "Diameter 20 · Draad ½"" for the list. */
function valuesText(values: Record<string, string>): string {
  return Object.entries(values).map(([name, value]) => `${name} ${value}`).join(' · ')
}

const priceError = ref<string | null>(null)

async function save(): Promise<void> {
  priceError.value = null
  const current = form.value
  const cost = inputToCents(current.cost)
  const sale = inputToCents(current.sale)
  if (cost === undefined || sale === undefined) {
    priceError.value = 'Geen geldig bedrag'
    return
  }
  const optional = (text: string): string | null => (text.trim() === '' ? null : text.trim())
  const input: SubItemInput = {
    values: Object.fromEntries(Object.entries(current.values).map(([name, value]) => [name, value.trim()])),
    name: optional(current.name),
    code: props.group.sub_group_id === null ? optional(current.code) : null,
    diameter: optional(current.diameter),
    thread: optional(current.thread),
    cost_price_cents: cost,
    sale_price_cents: sale,
  }
  const result: { article: Article | null } = { article: null }
  const ok = await submit.run(async () => {
    result.article = await createSubItem(props.group.id, input)
  })
  if (!ok || result.article === null) return
  reset()
  emit('saved', result.article)
}
</script>

<template>
  <UiCard title="Subartikelen">
    <div class="sub-items">
      <UiTable
        :columns="columns"
        :rows="group.sub_items"
        :row-key="(row) => row.id"
        caption="Subartikelen van deze artikelgroep"
        empty="Nog geen subartikelen."
      >
        <template #cell-code="{ row }">
          <RouterLink :to="{ name: 'article', params: { id: row.id } }">
            {{ row.code }}
          </RouterLink>
        </template>
        <template #cell-values="{ row }">
          {{ valuesText(row.sub_values) }}
        </template>
        <template #cell-price="{ row }">
          {{ formatCents(row.sale_price_cents) }}
        </template>
        <template #cell-status="{ row }">
          <UiPill :tone="row.archived ? 'neutral' : 'success'">
            {{ row.archived ? 'Gearchiveerd' : 'Actief' }}
          </UiPill>
        </template>
      </UiTable>

      <form
        novalidate
        class="sub-items__form"
        aria-label="Subartikel toevoegen"
        @submit.prevent="save"
      >
        <h3>Subartikel toevoegen</h3>
        <UiAlert
          v-if="priceError || submit.error.value"
          tone="error"
        >
          {{ priceError ?? submit.error.value }}
        </UiAlert>
        <UiFormGrid :columns="3">
          <UiField
            v-for="option in group.options ?? []"
            :key="option.name"
            v-slot="{ id, describedBy, invalid }"
            :label="option.name"
            :hint="option.values.length > 0 ? option.values.join(', ') : undefined"
            :error="submit.fieldError(`values.${option.name}`)"
          >
            <UiInput
              :id="id"
              v-model="form.values[option.name]"
              :described-by="describedBy"
              :invalid="invalid"
              autocomplete="off"
            />
          </UiField>
          <UiField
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
            label="Naam"
            hint="Leeg: de naam volgt uit de artikelgroep."
            :error="submit.fieldError('name')"
          >
            <UiInput
              :id="id"
              v-model="form.name"
              :described-by="describedBy"
              :invalid="invalid"
              autocomplete="off"
            />
          </UiField>
          <UiField
            v-if="group.sub_group_id === null"
            v-slot="{ id, describedBy, invalid }"
            label="Code"
            hint="Leeg laten: code wordt groepscode-waarde."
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
        <div>
          <UiButton
            type="submit"
            variant="primary"
            :busy="submit.busy.value"
          >
            Subartikel toevoegen
          </UiButton>
        </div>
      </form>
    </div>
  </UiCard>
</template>

<style scoped>
.sub-items {
  display: grid;
  gap: 20px;
}

.sub-items__form {
  display: grid;
  gap: 12px;
  padding-top: 16px;
  border-top: 1px solid var(--color-border);
}

.sub-items__form h3 {
  margin: 0;
  font-size: 1rem;
}
</style>
