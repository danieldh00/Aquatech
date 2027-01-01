<script setup lang="ts">
import { computed, ref, watch } from 'vue'

import { attributeLabel, mergeSpecRange, previewSpecRange, type SpecAttributeUsage, type SpecRangeMerge } from '@/api/specifications'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiDialog from '@/components/ui/UiDialog.vue'
import UiField from '@/components/ui/UiField.vue'
import UiInput from '@/components/ui/UiInput.vue'
import UiSelect from '@/components/ui/UiSelect.vue'
import UiTable from '@/components/ui/UiTable.vue'
import { useSubmit } from '@/composables/useSubmit'

/**
 * Dialog "Samenvoegen tot bereik" (Melding: TAK-0640): a minimum and a maximum of the type Getal become one attribute of the
 * type Bereik. Nothing changes before the admin has seen per article what it becomes and confirms.
 */
const props = defineProps<{ attributes: readonly SpecAttributeUsage[] }>()
const emit = defineEmits<{ done: [message: string] }>()
const open = defineModel<boolean>('open', { default: false })

const low = ref('')
const high = ref('')
const name = ref('')
const preview = ref<SpecRangeMerge | null>(null)
const submit = useSubmit()

const numbers = computed(() => props.attributes.filter((attribute) => attribute.type === 'getal'))
const option = (attribute: SpecAttributeUsage) => ({ value: attribute.id, label: attributeLabel(attribute) })
const lowOptions = computed(() => [{ value: '', label: 'Kies een kenmerk' }, ...numbers.value.map(option)])
/** Only what can go with the lowest one: another attribute with the same unit. */
const highOptions = computed(() => {
  const unit = numbers.value.find((attribute) => attribute.id === low.value)?.unit.toLowerCase()
  return [{ value: '', label: 'Kies een kenmerk' }, ...numbers.value.filter((attribute) => attribute.id !== low.value && (unit === undefined || attribute.unit.toLowerCase() === unit)).map(option)]
})
const nameOf = (id: string): string => numbers.value.find((attribute) => attribute.id === id)?.name ?? ''

const columns = [
  { key: 'name', label: 'Artikel' },
  { key: 'low', label: 'Laagste', align: 'right', sortable: false },
  { key: 'high', label: 'Hoogste', align: 'right', sortable: false },
  { key: 'result', label: 'Wordt', sortable: false },
] as const
type Row = SpecRangeMerge['rows'][number]

function problem(row: Row): string {
  if (row.problem === 'wrong') return 'Het laagste getal is groter dan het hoogste'
  if (row.problem === 'incomplete') return row.low === '' ? 'Laagste ontbreekt' : 'Hoogste ontbreekt'
  return ''
}

watch(open, (isOpen) => {
  if (!isOpen) return
  low.value = ''
  high.value = ''
  name.value = ''
  submit.error.value = null
  submit.fieldErrors.value = {}
})
// The preview belongs to exactly these choices.
watch([low, high, name, open], () => {
  preview.value = null
})
watch(low, () => {
  if (!highOptions.value.some((candidate) => candidate.value === high.value)) high.value = ''
})

async function show(): Promise<void> {
  const choice = { low: low.value, high: high.value, name: name.value.trim() }
  if (submit.refuse({ low: choice.low === '' && 'Kies een kenmerk.', high: choice.high === '' && 'Kies een kenmerk.', name: choice.name === '' && 'Vul een naam in.' })) return
  await submit.run(async () => {
    preview.value = await previewSpecRange(choice)
  })
}

async function confirm(): Promise<void> {
  const plan = preview.value
  if (plan === null) return
  const choice = { low: low.value, high: high.value, name: name.value.trim() }
  const ok = await submit.run(() => mergeSpecRange(choice, plan.fingerprint))
  // Refused: the values changed in the meantime, so what is on the screen is no longer true.
  preview.value = null
  if (!ok) return
  emit('done', `${nameOf(choice.low)} en ${nameOf(choice.high)} zijn samengevoegd tot ${choice.name}.`)
  open.value = false
}
</script>

<template>
  <UiDialog
    v-model:open="open"
    title="Samenvoegen tot bereik"
    wide
  >
    <form
      id="spec-range-form"
      class="range-merge"
      novalidate
      @submit.prevent="show"
    >
      <UiAlert
        v-if="submit.error.value"
        tone="error"
      >
        {{ submit.error.value }}
      </UiAlert>
      <div class="range-merge__fields">
        <UiField
          v-slot="{ id, describedBy, invalid }"
          label="Laagste"
          :error="submit.fieldError('low')"
        >
          <UiSelect
            :id="id"
            v-model="low"
            :options="lowOptions"
            :described-by="describedBy"
            :invalid="invalid"
          />
        </UiField>
        <UiField
          v-slot="{ id, describedBy, invalid }"
          label="Hoogste"
          :error="submit.fieldError('high')"
        >
          <UiSelect
            :id="id"
            v-model="high"
            :options="highOptions"
            :described-by="describedBy"
            :invalid="invalid"
          />
        </UiField>
        <UiField
          v-slot="{ id, describedBy, invalid }"
          label="Nieuwe naam"
          :error="submit.fieldError('name')"
        >
          <UiInput
            :id="id"
            v-model="name"
            maxlength="80"
            placeholder="Min - max debiet"
            :described-by="describedBy"
            :invalid="invalid"
          />
        </UiField>
      </div>
    </form>

    <div
      v-if="preview"
      class="range-merge"
    >
      <UiAlert
        v-if="preview.wrong > 0"
        tone="error"
      >
        Bij {{ preview.wrong }} {{ preview.wrong === 1 ? 'regel' : 'regels' }} is het laagste getal groter dan het hoogste. Verbeter die eerst; er is niets gewijzigd.
      </UiAlert>
      <UiAlert
        v-else
        tone="warning"
      >
        {{ nameOf(low) }} en {{ nameOf(high) }} verdwijnen en worden samen {{ name.trim() }}. Alle ingevulde getallen gaan mee. Dit kan niet ongedaan worden gemaakt.
      </UiAlert>
      <p>
        {{ preview.complete }} compleet, {{ preview.incomplete }} met maar één getal: dat getal blijft staan.
        <template v-if="preview.rows.length < preview.complete + preview.incomplete + preview.wrong">
          Hieronder staan de eerste {{ preview.rows.length }}.
        </template>
      </p>
      <div class="range-merge__rows">
        <UiTable
          :columns="columns"
          :rows="preview.rows"
          :row-key="(row) => row.id"
          caption="Wat het samenvoegen oplevert"
          empty="Er is nog niets ingevuld."
        >
          <template #cell-name="{ row }">
            {{ row.kind === 'category' ? `Standaardwaarde ${row.name}` : `${row.code} ${row.name}` }}
          </template>
          <template #cell-result="{ row }">
            {{ row.result }}
            <small
              v-if="problem(row)"
              class="range-merge__problem"
            >{{ problem(row) }}</small>
          </template>
        </UiTable>
      </div>
    </div>

    <template #actions>
      <UiButton @click="open = false">
        Annuleren
      </UiButton>
      <UiButton
        v-if="preview === null"
        type="submit"
        form="spec-range-form"
        variant="primary"
        :busy="submit.busy.value"
      >
        Voorbeeld bekijken
      </UiButton>
      <UiButton
        v-else
        variant="primary"
        :disabled="preview.wrong > 0"
        :busy="submit.busy.value"
        @click="confirm"
      >
        Samenvoegen
      </UiButton>
    </template>
  </UiDialog>
</template>

<style scoped>
.range-merge {
  display: grid;
  gap: 12px;
  margin-bottom: 12px;
}

.range-merge__fields {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(min(200px, 100%), 1fr));
  gap: 12px;
}

.range-merge__rows {
  overflow: auto;
  max-height: 45vh;
}

.range-merge__problem {
  display: block;
  color: var(--color-danger);
}
</style>
