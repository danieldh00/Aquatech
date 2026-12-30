<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { RouterLink, useRoute } from 'vue-router'

import { ApiError } from '@/api/errors'
import { orderMoment, paymentLabel } from '@/api/webshop'
import {
  completeReturn,
  decideReturn,
  fetchReturn,
  reasonLabel,
  refundStatusLabel,
  RETURN_STATUS_LABELS,
  returnStatusTone,
  type ReturnDetail,
} from '@/api/webshop-returns'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiField from '@/components/ui/UiField.vue'
import UiFormGrid from '@/components/ui/UiFormGrid.vue'
import UiInput from '@/components/ui/UiInput.vue'
import UiPageHeader from '@/components/ui/UiPageHeader.vue'
import UiPill from '@/components/ui/UiPill.vue'
import UiSelect from '@/components/ui/UiSelect.vue'
import UiTable from '@/components/ui/UiTable.vue'
import UiTextarea from '@/components/ui/UiTextarea.vue'
import { useSubmit, useRecordLabel } from '@/composables/useSubmit'
import { can } from '@/session'
import { centsToInput, formatCents, inputToCents } from '@/utils/money'
import UiEditArea from '@/components/ui/UiEditArea.vue'

import './web-orders.css'

/**
 * One return (ADR 0057): its lines and order, and the two steps for staff. A requested return is approved (all, or
 * fewer pieces per line) or refused; refusing or approving less needs a note for the customer. An approved return is
 * completed when the goods are in: back on stock or not, and an online payment refunded with the amount the API
 * suggests (never more than it says can still be refunded).
 */

const route = useRoute()

const detail = ref<ReturnDetail | null>(null)
useRecordLabel(() => detail.value?.return.number)
const loading = ref(true)
const loadError = ref<string | null>(null)

const webReturn = computed(() => detail.value?.return ?? null)

/** Typed approved pieces per line id, as text so an empty or wrong field can be reported. */
const approvedQty = ref<Record<string, string>>({})
const decisionNote = ref('')
const restock = ref('ja')
const refundAmount = ref('')
/** Without this right the return is completed without a refund; a colleague pays back on the order. */
const mayRefund = can('verkooporders.terugbetalen')
const formError = ref<string | null>(null)

const lineColumns = computed(() => [
  { key: 'code', label: 'Code' },
  { key: 'name', label: 'Omschrijving' },
  { key: 'requested', label: 'Gevraagd', sortKey: 'requested_qty', align: 'right' as const },
  { key: 'approved', label: webReturn.value?.status === 'aangevraagd' ? 'Goedkeuren' : 'Goedgekeurd', align: 'right' as const },
])

const refundColumns = [
  { key: 'created', label: 'Datum' },
  { key: 'status', label: 'Status' },
  { key: 'note', label: 'Toelichting' },
  { key: 'amount', label: 'Bedrag', right: 'gegevens.projectbedragen', sortKey: 'amount_cents', align: 'right' as const },
]

const restockOptions = [
  { value: 'ja', label: 'Ja, terug op voorraad' },
  { value: 'nee', label: 'Nee, niet terug op voorraad' },
]

/** Fills the forms from a freshly loaded return. */
function fillForms(loaded: ReturnDetail): void {
  approvedQty.value = Object.fromEntries(loaded.return.lines.map((line) => [line.line_id, String(line.requested_qty)]))
  decisionNote.value = ''
  restock.value = 'ja'
  refundAmount.value = loaded.refundable_cents > 0 ? centsToInput(loaded.suggested_refund_cents) : ''
  formError.value = null
}

async function load(id: string): Promise<void> {
  loading.value = true
  try {
    const loaded = await fetchReturn(id)
    detail.value = loaded
    fillForms(loaded)
    loadError.value = null
  } catch (error) {
    detail.value = null
    loadError.value = error instanceof ApiError ? error.userMessage : 'Onbekende fout'
  } finally {
    loading.value = false
  }
}

watch(
  () => route.params.id,
  (id) => {
    if (typeof id === 'string') void load(id)
  },
  { immediate: true },
)

const deciding = useSubmit()
const completing = useSubmit()

/** The approved pieces as whole numbers, or null when a field is not a whole number within what was asked. */
function approvedLines(current: ReturnDetail['return']): { line_id: string; qty: number }[] | null {
  const lines: { line_id: string; qty: number }[] = []
  for (const line of current.lines) {
    const text = (approvedQty.value[line.line_id] ?? '').trim()
    if (!/^\d+$/.test(text)) return null
    const qty = Number(text)
    if (qty > line.requested_qty) return null
    lines.push({ line_id: line.line_id, qty })
  }
  return lines
}

async function decide(approve: boolean): Promise<void> {
  const current = webReturn.value
  if (current === null) return
  formError.value = null
  let lines: { line_id: string; qty: number }[] | undefined
  if (approve) {
    const typed = approvedLines(current)
    if (typed === null) {
      formError.value = 'Vul per regel een heel aantal in, hoogstens het gevraagde aantal.'
      return
    }
    lines = typed
  }
  const ok = await deciding.run(() => decideReturn(current.id, { approve, note: decisionNote.value.trim(), lines }))
  if (ok) await load(current.id)
}

async function complete(): Promise<void> {
  const current = webReturn.value
  if (current === null || detail.value === null) return
  formError.value = null
  let refundCents = 0
  if (mayRefund && detail.value.refundable_cents > 0) {
    const cents = inputToCents(refundAmount.value)
    if (cents === undefined) {
      formError.value = 'Vul een geldig bedrag in, bijvoorbeeld 12,50.'
      return
    }
    refundCents = cents ?? 0
    if (refundCents > detail.value.refundable_cents) {
      formError.value = `Er kan hoogstens ${formatCents(detail.value.refundable_cents)} worden terugbetaald.`
      return
    }
  }
  const ok = await completing.run(() => completeReturn(current.id, { restock: restock.value === 'ja', refund_cents: refundCents }))
  if (ok) await load(current.id)
}
</script>

<template>
  <UiPageHeader
    :title="webReturn ? `Retour ${webReturn.number}` : 'Retour'"
    :subtitle="webReturn ? orderMoment(webReturn.created_at) : undefined"
  />

  <UiAlert
    v-if="loadError"
    tone="error"
  >
    De retour kon niet worden geladen: {{ loadError }}
  </UiAlert>
  <p
    v-else-if="loading && !detail"
    aria-busy="true"
  >
    Retour laden…
  </p>

  <div
    v-if="detail && webReturn"
    class="wo-stack"
  >
    <div class="wo-cards">
      <UiCard title="Retour">
        <p>
          <UiPill :tone="returnStatusTone(webReturn.status)">
            {{ RETURN_STATUS_LABELS[webReturn.status] }}
          </UiPill>
        </p>
        <p>Reden: {{ reasonLabel(webReturn.reason) }}</p>
        <p v-if="webReturn.entered_by">
          Ingevoerd door {{ webReturn.entered_by }}
        </p>
        <p v-if="webReturn.note">
          {{ webReturn.entered_by ? 'Toelichting' : 'Toelichting klant' }}: {{ webReturn.note }}
        </p>
        <p
          v-if="webReturn.decision_note"
          class="wo-muted"
        >
          Onze toelichting: {{ webReturn.decision_note }}
        </p>
        <p
          v-if="webReturn.decided_at"
          class="wo-muted"
        >
          Beslist op {{ orderMoment(webReturn.decided_at) }}
        </p>
        <p
          v-if="webReturn.completed_at"
          class="wo-muted"
        >
          Afgerond op {{ orderMoment(webReturn.completed_at) }}{{ webReturn.restocked ? ', terug op voorraad' : webReturn.restocked === false ? ', niet terug op voorraad' : '' }}
        </p>
      </UiCard>
      <UiCard title="Bestelling">
        <p class="wo-strong">
          <RouterLink :to="{ name: 'order', params: { id: detail.order.id } }">
            {{ detail.order.number }}
          </RouterLink>
        </p>
        <p>{{ detail.order.name }}</p>
        <p>{{ detail.order.email }}</p>
        <p class="wo-muted">
          {{ paymentLabel(detail.order) }} · {{ formatCents(detail.order.total_incl_cents) }}
        </p>
      </UiCard>
    </div>

    <UiCard title="Regels">
      <UiTable
        :columns="lineColumns"
        :rows="webReturn.lines"
        :row-key="(line) => line.line_id"
        caption="Regels van de retour"
      >
        <template #cell-code="{ row }">
          {{ row.code ?? '–' }}
        </template>
        <template #cell-name="{ row }">
          {{ row.name ?? 'Onbekend artikel' }}
        </template>
        <template #cell-requested="{ row }">
          {{ row.requested_qty }} {{ row.unit ?? '' }}
        </template>
        <template #cell-approved="{ row }">
          <UiInput
            v-if="webReturn.status === 'aangevraagd'"
            v-model="approvedQty[row.line_id]"
            class="wo-qty"
            inputmode="numeric"
            autocomplete="off"
            :aria-label="`Goed te keuren aantal ${row.name ?? row.code ?? ''}`"
          />
          <template v-else>
            {{ row.qty }} {{ row.unit ?? '' }}
          </template>
        </template>
      </UiTable>
    </UiCard>

    <UiEditArea v-if="webReturn.status === 'aangevraagd'" right="verkooporders.retour" note>
      <UiCard
        title="Beslissen"
      >
        <UiFormGrid>
          <UiField
            v-slot="{ id, describedBy, invalid }"
            class="full"
            label="Toelichting voor de klant"
            hint="Verplicht als je afwijst of minder goedkeurt dan gevraagd."
            :error="deciding.fieldError('note')"
          >
            <UiTextarea
              :id="id"
              v-model="decisionNote"
              :described-by="describedBy"
              :invalid="invalid"
              :rows="3"
              :maxlength="1000"
            />
          </UiField>
        </UiFormGrid>
        <UiAlert
          v-if="formError || deciding.error.value"
          tone="error"
        >
          {{ formError ?? deciding.error.value }}
        </UiAlert>
        <div class="wo-actions">
          <UiButton
            variant="primary"
            :busy="deciding.busy.value"
            @click="decide(true)"
          >
            Goedkeuren
          </UiButton>
          <UiButton
            variant="danger"
            :busy="deciding.busy.value"
            @click="decide(false)"
          >
            Afwijzen
          </UiButton>
        </div>
      </UiCard>
    </UiEditArea>

    <UiEditArea v-if="webReturn.status === 'goedgekeurd'" right="verkooporders.retour">
      <UiCard
        title="Afronden"
      >
        <p class="wo-muted">
          Rond de retour af als de artikelen binnen zijn.
        </p>
        <UiFormGrid>
          <UiField
            v-slot="{ id, describedBy, invalid }"
            label="Voorraad"
            :error="completing.fieldError('restock')"
          >
            <UiSelect
              :id="id"
              v-model="restock"
              :described-by="describedBy"
              :invalid="invalid"
              :options="restockOptions"
            />
          </UiField>
          <UiField
            v-if="mayRefund && detail.refundable_cents > 0"
            v-slot="{ id, describedBy, invalid }"
            label="Terug te betalen (incl. btw)"
            :status="`Voorstel ${formatCents(detail.suggested_refund_cents)}, hoogstens ${formatCents(detail.refundable_cents)}. Leeg of 0 betaalt niets terug.`"
            :error="completing.fieldError('refund_cents')"
          >
            <UiInput
              :id="id"
              v-model="refundAmount"
              :described-by="describedBy"
              :invalid="invalid"
              inputmode="decimal"
              autocomplete="off"
            />
          </UiField>
        </UiFormGrid>
        <p
          v-if="detail.refundable_cents === 0"
          class="wo-muted"
        >
          Er is geen online betaling om terug te betalen.
        </p>
        <p
          v-else-if="!mayRefund"
          class="wo-muted"
        >
          Terugbetalen mag jij niet. Een collega met het recht Terugbetalen doet dat op de bestelling.
        </p>
        <p
          v-else-if="Number.isNaN(detail.refundable_cents)"
          class="wo-muted"
        >
          Je mag geen bedragen zien, dus terugbetalen kan hier niet. Een collega die de bedragen wel ziet doet dat op de bestelling.
        </p>
        <UiAlert
          v-if="formError || completing.error.value"
          tone="error"
        >
          {{ formError ?? completing.error.value }}
        </UiAlert>
        <div class="wo-actions">
          <UiButton
            variant="primary"
            :busy="completing.busy.value"
            @click="complete"
          >
            Afronden
          </UiButton>
        </div>
      </UiCard>
    </UiEditArea>

    <UiCard
      v-if="detail.refunds.length > 0"
      title="Terugbetalingen van de bestelling"
    >
      <UiTable
        :columns="refundColumns"
        :rows="detail.refunds"
        :row-key="(refund) => refund.id"
        caption="Terugbetalingen"
      >
        <template #cell-created="{ row }">
          {{ orderMoment(row.created_at) }}
        </template>
        <template #cell-status="{ row }">
          {{ refundStatusLabel(row.status) }}
          <span
            v-if="row.error"
            class="wo-sub"
          >{{ row.error }}</span>
        </template>
        <template #cell-note="{ row }">
          {{ row.note ?? '' }}
        </template>
        <template #cell-amount="{ row }">
          {{ formatCents(row.amount_cents) }}
        </template>
      </UiTable>
    </UiCard>
  </div>
</template>
