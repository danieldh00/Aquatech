<script setup lang="ts">
import { computed, ref } from 'vue'

import { CARRIERS, MANUAL_STATUSES, parcelProblem, parcelStatus, removeParcel, renewSupplierLink, saveParcel, withdrawSupplierLink, type ParcelInput } from '@/api/parcels'
import { formatDate, type Order, type Parcel } from '@/api/purchasing'
import { askConfirm } from '@/components/ui/ask-confirm'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiDialog from '@/components/ui/UiDialog.vue'
import UiField from '@/components/ui/UiField.vue'
import UiFormGrid from '@/components/ui/UiFormGrid.vue'
import UiHelp from '@/components/ui/UiHelp.vue'
import UiInput from '@/components/ui/UiInput.vue'
import UiPill from '@/components/ui/UiPill.vue'
import UiSelect from '@/components/ui/UiSelect.vue'
import { useSubmit } from '@/composables/useSubmit'
import { can } from '@/session'

/**
 * Track & trace of an order (Melding: TAK-0649, TAK-0659): one parcel per link, followed at DHL or set by hand, and the link where the supplier enters its parcels (TAK-0650). Only staff sees carrier, number and link.
 */

const props = defineProps<{ order: Order }>()
const emit = defineEmits<{ changed: [order: Order] }>()

const parcels = computed(() => props.order.parcels ?? [])
const customerOrder = computed(() => props.order.web_order_id != null)
const mayEdit = computed(() => can('inkoop.bewerken'))
const acting = useSubmit()
const saving = useSubmit()
const notice = ref('')

const open = ref(false)
const editing = ref<Parcel | null>(null)
const form = ref({ link: '', number: '', carrier: '', status: '', expected: '' })
/** The number and the carrier come out of the link; they are only asked for when that did not work, or to correct them. */
const askNumber = ref(false)

const carrierOptions = [{ value: '', label: 'Automatisch herkennen' }, ...Object.entries(CARRIERS).map(([value, label]) => ({ value, label }))]

function edit(parcel: Parcel | null): void {
  editing.value = parcel
  form.value = { link: parcel?.url ?? '', number: parcel?.number ?? '', carrier: parcel?.carrier ?? '', status: parcel?.manual_status ?? '', expected: parcel?.manual_expected_on ?? '' }
  askNumber.value = parcel !== null
  saving.error.value = null
  saving.fieldErrors.value = {}
  open.value = true
}

/** Another link is another parcel: what was read from the old one is read again. */
function linkChanged(): void {
  if (editing.value === null || form.value.link === editing.value.url) return
  if (form.value.number === editing.value.number) form.value.number = ''
  if (form.value.carrier === editing.value.carrier) form.value.carrier = ''
}

async function save(): Promise<void> {
  const { link, number, carrier, status, expected } = form.value
  const input: ParcelInput = { link: link.trim(), number: number.trim(), carrier, status: status === '' ? null : status, expected_on: expected === '' ? null : expected }
  const result: { order: Order | null } = { order: null }
  const ok = await saving.run(async () => {
    result.order = await saveParcel(props.order.id, editing.value?.id ?? null, input)
  })
  if (!ok) {
    if (saving.fieldError('number') !== undefined) askNumber.value = true
    return
  }
  open.value = false
  notice.value = customerOrder.value ? 'Het pakket is opgeslagen. De klant krijgt geen mail en ziet alleen de status.' : 'Het pakket is opgeslagen.'
  if (result.order) emit('changed', result.order)
}

async function act(action: () => Promise<Order>, message: string): Promise<void> {
  notice.value = ''
  const result: { order: Order | null } = { order: null }
  const ok = await acting.run(async () => {
    result.order = await action()
  })
  if (!ok || result.order === null) return
  notice.value = message
  emit('changed', result.order)
}

async function remove(parcel: Parcel): Promise<void> {
  if (await askConfirm({ title: 'Pakket verwijderen', text: 'Dit pakket van de inkooporder verwijderen?', confirm: 'Verwijderen', danger: true })) await act(() => removeParcel(props.order.id, parcel.id), 'Het pakket is verwijderd.')
}

async function copyLink(): Promise<void> {
  try {
    await navigator.clipboard.writeText(props.order.supplier_link?.url ?? '')
    notice.value = 'De link is gekopieerd.'
  } catch {
    notice.value = 'Kopiëren lukt hier niet. Selecteer de link en kopieer hem zelf.'
  }
}

async function renew(): Promise<void> {
  if (props.order.supplier_link && !(await askConfirm({ title: 'Nieuwe link maken', text: 'De link die de leverancier nu heeft, werkt dan niet meer.', confirm: 'Nieuwe link maken' }))) return
  await act(() => renewSupplierLink(props.order.id), 'De nieuwe link staat klaar. Kopieer hem en stuur hem naar de leverancier.')
}

async function withdraw(): Promise<void> {
  if (await askConfirm({ title: 'Link intrekken', text: 'De leverancier kan dan geen track & trace meer invullen.', confirm: 'Intrekken', danger: true })) await act(() => withdrawSupplierLink(props.order.id), 'De link is ingetrokken.')
}

const expectedOf = (parcel: Parcel): string | null => parcel.manual_expected_on ?? parcel.expected_on
const tone = (parcel: Parcel): 'success' | 'warning' | 'neutral' => {
  const status = parcel.manual_status ?? parcel.status
  if (status === 'bezorgd') return 'success'
  return parcelProblem(parcel) !== '' || status === 'probleem' || status === 'afhaalpunt' ? 'warning' : 'neutral'
}
const linkOpen = computed(() => props.order.status === 'besteld' || props.order.status === 'deels_ontvangen')
</script>

<template>
  <section class="parcels">
    <h3>
      Track &amp; trace
      <UiHelp :text="customerOrder ? 'De klant ziet bij de bestelling de stappen en de verwachte dag, nooit het nummer of de link.' : 'Aangekomen bij ons? Boek de ontvangst op deze inkooporder; de voorraad verandert niet vanzelf.'" />
    </h3>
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

    <p
      v-if="parcels.length === 0"
      class="muted"
    >
      Nog geen pakketten.
    </p>
    <ul
      v-else
      class="list"
    >
      <li
        v-for="(parcel, index) in parcels"
        :key="parcel.id"
      >
        <div class="parcel">
          <div>
            <strong>Pakket {{ index + 1 }}</strong>
            <UiPill :tone="tone(parcel)">
              {{ parcelStatus(parcel) }}
            </UiPill>
          </div>
          <span v-if="expectedOf(parcel)">Verwacht {{ formatDate(expectedOf(parcel)) }}</span>
          <span class="muted">{{ [parcel.carrier_name, parcel.number].filter(Boolean).join(' · ') || 'Zonder volgnummer' }}{{ parcel.source === 'leverancier' ? ' · ingevuld door de leverancier' : '' }}{{ parcel.manual_status !== null || parcel.manual_expected_on !== null ? ' · met de hand gezet' : '' }}</span>
          <a
            v-if="parcel.url"
            :href="parcel.url"
            target="_blank"
            rel="noopener noreferrer nofollow"
          >{{ parcel.url }}</a>
          <span
            v-if="parcelProblem(parcel)"
            class="problem"
          >{{ parcelProblem(parcel) }}</span>
        </div>
        <div
          v-if="mayEdit"
          class="buttons"
        >
          <UiButton
            :aria-label="`Pakket ${index + 1} wijzigen`"
            @click="edit(parcel)"
          >
            Wijzigen
          </UiButton>
          <UiButton
            :aria-label="`Pakket ${index + 1} verwijderen`"
            :disabled="acting.busy.value"
            @click="remove(parcel)"
          >
            Verwijderen
          </UiButton>
        </div>
      </li>
    </ul>
    <div
      v-if="mayEdit"
      class="buttons"
    >
      <UiButton @click="edit(null)">
        + Pakket toevoegen
      </UiButton>
    </div>

    <div
      v-if="linkOpen"
      class="link"
    >
      <span class="label">Link voor de leverancier
        <UiHelp text="Staat ook in de mail met de inkooporder. De leverancier vult hier zelf track & trace in en ziet alleen het ordernummer." />
      </span>
      <template v-if="order.supplier_link">
        <code>{{ order.supplier_link.url }}</code>
        <span class="muted">Werkt tot {{ formatDate(order.supplier_link.expires_at) }}.</span>
      </template>
      <span
        v-else
        class="muted"
      >Er is nog geen link, of hij is verlopen of ingetrokken.</span>
      <div class="buttons">
        <UiButton
          v-if="order.supplier_link"
          @click="copyLink"
        >
          Link kopiëren
        </UiButton>
        <template v-if="mayEdit">
          <UiButton
            :busy="acting.busy.value"
            @click="renew"
          >
            {{ order.supplier_link ? 'Nieuwe link' : 'Link maken' }}
          </UiButton>
          <UiButton
            v-if="order.supplier_link"
            :disabled="acting.busy.value"
            @click="withdraw"
          >
            Intrekken
          </UiButton>
        </template>
      </div>
    </div>

    <UiDialog
      v-model:open="open"
      :title="editing === null ? 'Pakket toevoegen' : 'Pakket wijzigen'"
    >
      <UiAlert
        v-if="saving.error.value"
        tone="error"
      >
        {{ saving.error.value }}
      </UiAlert>
      <form
        :id="`parcel-${order.id}`"
        novalidate
        @submit.prevent="save"
      >
        <UiFormGrid :columns="2">
          <UiField
            v-slot="{ id, describedBy, invalid }"
            class="full"
            label="Link van track & trace"
            hint="Plak de hele link uit de mail van de leverancier. Het volgnummer en de vervoerder halen we eruit."
            :error="saving.fieldError('link')"
          >
            <UiInput
              :id="id"
              v-model="form.link"
              type="url"
              inputmode="url"
              maxlength="500"
              autocomplete="off"
              :described-by="describedBy"
              :invalid="invalid"
              @change="linkChanged"
            />
          </UiField>
          <template v-if="askNumber">
            <UiField
              v-slot="{ id, describedBy, invalid }"
              label="Volgnummer"
              :error="saving.fieldError('number')"
            >
              <UiInput
                :id="id"
                v-model="form.number"
                maxlength="60"
                autocomplete="off"
                :described-by="describedBy"
                :invalid="invalid"
              />
            </UiField>
            <UiField
              v-slot="{ id, describedBy, invalid }"
              label="Vervoerder"
              :error="saving.fieldError('carrier')"
            >
              <UiSelect
                :id="id"
                v-model="form.carrier"
                :options="carrierOptions"
                :described-by="describedBy"
                :invalid="invalid"
              />
            </UiField>
          </template>
          <UiField
            v-slot="{ id, describedBy, invalid }"
            label="Status"
            hint="Een status die je zelf kiest, gaat voor op wat de vervoerder meldt."
            :error="saving.fieldError('status')"
          >
            <UiSelect
              :id="id"
              v-model="form.status"
              :options="MANUAL_STATUSES"
              :described-by="describedBy"
              :invalid="invalid"
            />
          </UiField>
          <UiField
            v-slot="{ id, describedBy, invalid }"
            label="Verwachte aankomst"
            :hint="customerOrder ? 'Leeg: de datum van de vervoerder. Zonder datum ziet de klant Levertijd volgt.' : 'Leeg: de datum van de vervoerder.'"
            :error="saving.fieldError('expected_on')"
          >
            <UiInput
              :id="id"
              v-model="form.expected"
              type="date"
              :described-by="describedBy"
              :invalid="invalid"
            />
          </UiField>
        </UiFormGrid>
      </form>
      <template #actions>
        <UiButton
          v-if="!askNumber"
          variant="ghost"
          @click="askNumber = true"
        >
          Zonder link invullen
        </UiButton>
        <UiButton @click="open = false">
          Annuleren
        </UiButton>
        <UiButton
          type="submit"
          :form="`parcel-${order.id}`"
          variant="primary"
          :busy="saving.busy.value"
        >
          Opslaan
        </UiButton>
      </template>
    </UiDialog>
  </section>
</template>

<style scoped>
.parcels,
.link {
  display: grid;
  gap: 8px;
  min-width: 0;
}

.parcels h3 {
  display: flex;
  gap: 4px;
  align-items: center;
  margin: 8px 0 0;
  font-size: 1rem;
}

.muted {
  margin: 0;
  color: var(--color-text-muted);
}

.list {
  display: grid;
  gap: 12px;
  margin: 0;
  padding: 0;
  list-style: none;
}

.list li {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
  justify-content: space-between;
  padding-bottom: 12px;
  border-bottom: 1px solid var(--color-border);
}

.parcel {
  display: grid;
  flex: 1 1 240px;
  gap: 4px;
  min-width: 0;
}

.parcel a,
.link code {
  overflow-wrap: anywhere;
}

.problem {
  color: var(--color-danger);
}

.label {
  display: inline-flex;
  gap: 4px;
  align-items: center;
  font-size: 0.85rem;
  color: var(--color-text-muted);
}

.buttons {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
  align-items: center;
}
</style>
