<script setup lang="ts">
import { onMounted, ref } from 'vue'

import { deliveryLocationsPreload, removeDeliveryLocation, saveDeliveryLocation, type DeliveryLocation, type DeliveryLocationInput } from '@/api/deliveryLocations'
import { ApiError } from '@/api/errors'
import { askConfirm } from '@/components/ui/ask-confirm'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiDialog from '@/components/ui/UiDialog.vue'
import UiField from '@/components/ui/UiField.vue'
import UiFormGrid from '@/components/ui/UiFormGrid.vue'
import UiInput from '@/components/ui/UiInput.vue'
import UiPageHeader from '@/components/ui/UiPageHeader.vue'
import UiTable from '@/components/ui/UiTable.vue'
import { useSubmit } from '@/composables/useSubmit'

/**
 * Beheer > Bezorglocaties (Melding: TAK-0651): our own places where suppliers deliver. One is the default of a new
 * purchase order; a supplier can have another one. The extra working days move the date the customer sees.
 */

const columns = [
  { key: 'name', label: 'Naam' },
  { key: 'address', label: 'Adres', sortable: false },
  { key: 'extra_work_days', label: 'Extra werkdagen', align: 'right' as const },
  { key: 'is_default', label: 'Standaard', sortable: false },
  { key: 'actions', label: 'Acties', align: 'right' as const },
]

const locations = ref<DeliveryLocation[]>([])
const loading = ref(true)
const loadError = ref<string | null>(null)
const notice = ref<string | null>(null)
const acting = useSubmit()

const open = ref(false)
const editing = ref<string | null>(null)
const empty = { name: '', street: '', postcode: '', city: '', country: 'NL', contact_name: '', contact_phone: '', days: '0' }
const form = ref({ ...empty })
const saving = useSubmit()

onMounted(async () => {
  try {
    locations.value = await deliveryLocationsPreload.take()
  } catch (error) {
    loadError.value = error instanceof ApiError ? error.userMessage : 'Onbekende fout'
  } finally {
    loading.value = false
  }
})

const addressOf = (location: DeliveryLocation): string => [location.street, `${location.postcode} ${location.city}`.trim(), location.country === 'NL' ? '' : location.country].filter((part) => part !== '').join(', ')

function edit(location: DeliveryLocation | null): void {
  editing.value = location?.id ?? null
  form.value = location === null ? { ...empty } : { ...empty, ...pick(location), days: String(location.extra_work_days) }
  saving.error.value = null
  saving.fieldErrors.value = {}
  open.value = true
}

function pick(location: DeliveryLocation): Omit<DeliveryLocationInput, 'extra_work_days' | 'is_default'> {
  const { name, street, postcode, city, country, contact_name, contact_phone } = location
  return { name, street, postcode, city, country, contact_name, contact_phone }
}

async function save(): Promise<void> {
  const { days, ...text } = form.value
  if (saving.refuse({ extra_work_days: !/^\d{1,2}$/.test(days.trim()) && 'Vul een heel aantal werkdagen in, bijvoorbeeld 1.' })) return
  const current = locations.value.find((location) => location.id === editing.value)
  const ok = await saving.run(async () => {
    locations.value = await saveDeliveryLocation(editing.value, { ...text, extra_work_days: Number(days), is_default: current?.is_default ?? false })
  })
  if (!ok) return
  open.value = false
  notice.value = `${text.name.trim()} is opgeslagen.`
}

async function makeDefault(location: DeliveryLocation): Promise<void> {
  notice.value = null
  const ok = await acting.run(async () => {
    locations.value = await saveDeliveryLocation(location.id, { ...pick(location), extra_work_days: location.extra_work_days, is_default: true })
  })
  // A refused choice: show the stored default again.
  if (ok) notice.value = `${location.name} is nu de standaard voor nieuwe inkooporders.`
  else locations.value = [...locations.value]
}

async function remove(location: DeliveryLocation): Promise<void> {
  notice.value = null
  if (!(await askConfirm({ title: 'Locatie verwijderen', text: `${location.name} verwijderen? Bestelde orders houden dit adres. Concepten en leveranciers gaan terug naar de standaardlocatie.`, confirm: 'Verwijderen', danger: true }))) return
  const ok = await acting.run(async () => {
    locations.value = await removeDeliveryLocation(location.id)
  })
  if (ok) notice.value = `${location.name} is verwijderd.`
}
</script>

<template>
  <UiPageHeader
    title="Bezorglocaties"
    subtitle="Onze eigen plekken waar leveranciers afleveren. Het adres komt op de inkooporder; de klant ziet de locatie nooit."
  >
    <template #actions>
      <UiButton
        variant="primary"
        @click="edit(null)"
      >
        + Locatie toevoegen
      </UiButton>
    </template>
  </UiPageHeader>

  <div class="stack">
    <UiAlert
      v-if="loadError"
      tone="error"
    >
      De bezorglocaties konden niet worden geladen: {{ loadError }}
    </UiAlert>
    <p v-else-if="loading">
      Laden…
    </p>
    <UiAlert
      v-if="notice"
      tone="success"
    >
      {{ notice }}
    </UiAlert>
    <UiAlert
      v-if="acting.error.value"
      tone="error"
    >
      {{ acting.error.value }}
    </UiAlert>

    <UiCard v-if="!loading && !loadError">
      <UiTable
        :columns="columns"
        :rows="locations"
        :row-key="(location: DeliveryLocation) => location.id"
        caption="Bezorglocaties"
        empty="Nog geen locaties. Leveranciers krijgen nu het adres van het bedrijfsprofiel."
      >
        <template #cell-address="{ row }">
          {{ addressOf(row) }}
          <template v-if="row.contact_name || row.contact_phone">
            <br><span class="muted">{{ [row.contact_name, row.contact_phone].filter(Boolean).join(', ') }}</span>
          </template>
        </template>
        <template #cell-is_default="{ row }">
          <label class="radio">
            <input
              type="radio"
              name="default-location"
              :checked="row.is_default"
              :disabled="acting.busy.value"
              :aria-label="`${row.name} is de standaard`"
              @change="makeDefault(row)"
            >
          </label>
        </template>
        <template #cell-actions="{ row }">
          <span class="buttons">
            <UiButton
              :aria-label="`${row.name} wijzigen`"
              @click="edit(row)"
            >
              Wijzigen
            </UiButton>
            <UiButton
              v-if="!row.is_default || locations.length === 1"
              :aria-label="`${row.name} verwijderen`"
              :disabled="acting.busy.value"
              @click="remove(row)"
            >
              Verwijderen
            </UiButton>
          </span>
        </template>
      </UiTable>
    </UiCard>
  </div>

  <UiDialog
    v-model:open="open"
    :title="editing === null ? 'Locatie toevoegen' : 'Locatie wijzigen'"
  >
    <UiAlert
      v-if="saving.error.value"
      tone="error"
    >
      {{ saving.error.value }}
    </UiAlert>
    <form
      id="delivery-location"
      novalidate
      @submit.prevent="save"
    >
      <UiFormGrid :columns="2">
        <UiField
          v-for="field in ([
            { key: 'name', label: 'Naam', error: 'name', hint: 'Alleen voor onszelf, bijvoorbeeld Werkplaats of Opslag.' },
            { key: 'street', label: 'Straat en huisnummer', error: 'street', hint: undefined },
            { key: 'postcode', label: 'Postcode', error: 'postcode', hint: undefined },
            { key: 'city', label: 'Plaats', error: 'city', hint: undefined },
            { key: 'country', label: 'Land', error: 'country', hint: 'Twee letters, bijvoorbeeld NL of DE.' },
            { key: 'contact_name', label: 'Contactpersoon', error: 'contact_name', hint: 'Komt met het telefoonnummer bij het adres op de inkooporder.' },
            { key: 'contact_phone', label: 'Telefoon', error: 'contact_phone', hint: undefined },
            { key: 'days', label: 'Extra werkdagen', error: 'extra_work_days', hint: 'Zoveel werkdagen na aankomst op deze locatie heeft de klant zijn bestelling. Die dagen komen bij de verwachte datum die de klant ziet.' },
          ] as const)"
          :key="field.key"
          v-slot="{ id, describedBy, invalid }"
          :label="field.label"
          :hint="field.hint"
          :error="saving.fieldError(field.error)"
        >
          <UiInput
            :id="id"
            v-model="form[field.key]"
            :described-by="describedBy"
            :invalid="invalid"
            :inputmode="field.key === 'days' ? 'numeric' : undefined"
            autocomplete="off"
          />
        </UiField>
      </UiFormGrid>
    </form>
    <template #actions>
      <UiButton @click="open = false">
        Annuleren
      </UiButton>
      <UiButton
        type="submit"
        form="delivery-location"
        variant="primary"
        :busy="saving.busy.value"
      >
        Opslaan
      </UiButton>
    </template>
  </UiDialog>
</template>

<style scoped>
.stack {
  display: grid;
  gap: 16px;
}

.muted {
  color: var(--color-text-muted);
}

.buttons {
  display: inline-flex;
  flex-wrap: wrap;
  gap: 8px;
  justify-content: flex-end;
}

.radio {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  min-width: var(--target-min);
  min-height: var(--target-min);
  cursor: pointer;
}

.radio input {
  width: 24px;
  height: 24px;
  margin: 0;
  accent-color: var(--color-accent);
}
</style>
