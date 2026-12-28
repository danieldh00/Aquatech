<script setup lang="ts">
import { fetchPaymentSchedules, requestInstalment, savePaymentPlan, type PaymentSchedules } from '@/api/payment-plans'
import { fetchQuote } from '@/api/quotes'
import PaymentPlanStatus from '@/components/payment-plan/PaymentPlanStatus.vue'
import PaymentRows from '@/components/payment-plan/PaymentRows.vue'
import { asksMuchUpFront, planForm, planProblem, planToSend, rowForm, type PlanForm } from '@/components/payment-plan/payment-rows'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiEditArea from '@/components/ui/UiEditArea.vue'
import UiField from '@/components/ui/UiField.vue'
import UiFormGrid from '@/components/ui/UiFormGrid.vue'
import UiPill from '@/components/ui/UiPill.vue'
import UiSelect from '@/components/ui/UiSelect.vue'
import { useSubmit } from '@/composables/useSubmit'
import { can } from '@/session'
import { computed, onMounted, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'

import QuoteDepositFields from './QuoteDepositFields.vue'
import { useQuoteEditorContext } from './useQuoteEditor'

/**
 * Payment moments (ADR 0176, Melding: TAK-0402). Before the acceptance they save with the quote; after it here, for what
 * is not invoiced yet. A quote from before this block keeps its one deposit until someone chooses a schedule.
 */
const { canInvoice, form, locked, preview, quote } = useQuoteEditorContext()
const route = useRoute()
const router = useRouter()
const saving = useSubmit()
const NONE = ''
const CUSTOM = 'aangepast'
const DEPOSIT = 'aanbetaling-oud'
const METHODS = [{ value: 'overschrijving', label: 'Overschrijving (IBAN en QR-code)' }, { value: 'online', label: 'Online betalen (link)' }]

const settings = ref<PaymentSchedules | null>(null)
const settingsFailed = ref(false)
/** The plan of an accepted quote while it is being changed. */
const editing = ref<PlanForm | null>(null)

onMounted(async () => {
  try {
    settings.value = await fetchPaymentSchedules()
  } catch {
    settingsFailed.value = true
  }
})

const accepted = computed(() => quote.value?.status === 'akkoord')
const saved = computed(() => quote.value?.payment_plan ?? null)
const plan = computed(() => (accepted.value ? editing.value : form.payment_plan))
const moments = computed(() => {
  const list = settings.value?.moments ?? []
  const known = new Set(list.map((moment) => moment.key))
  // A removed own moment keeps the name the quote stored.
  const removed = (saved.value?.rows ?? []).filter((row) => !known.has(row.moment)).map((row) => ({ key: row.moment, name: row.moment_name, own: true }))
  return [...list, ...removed.filter((moment, index) => removed.findIndex((other) => other.key === moment.key) === index)]
})
const amounts = computed(() => (accepted.value || preview.value === null ? (saved.value?.rows ?? []) : preview.value.instalments).map((row) => row.amount_cents))
const fixed = computed(() => (saved.value?.rows ?? []).filter((row) => row.invoices.length > 0).map((row) => row.id))

const options = computed(() => [
  { value: NONE, label: 'Geen betaalmomenten' },
  ...(quote.value?.deposit.on ? [{ value: DEPOSIT, label: 'Eén aanbetaling (oude manier)' }] : []),
  ...(settings.value?.schedules ?? []).map((schedule) => ({ value: schedule.key, label: schedule.name })),
  ...(plan.value !== null && chosen.value === CUSTOM ? [{ value: CUSTOM, label: plan.value.schedule === null ? 'Eigen verdeling' : `${plan.value.schedule} (aangepast)` }] : []),
])

/** The schedule these instalments still are, else a distribution of their own. */
const chosen = computed(() => {
  if (plan.value === null) return form.deposit_on ? DEPOSIT : NONE
  const now = JSON.stringify(planToSend(plan.value)?.rows)
  return settings.value?.schedules.find((schedule) => schedule.name === plan.value?.schedule && JSON.stringify(planToSend({ ...plan.value, rows: schedule.rows.map(rowForm) })?.rows) === now)?.key ?? CUSTOM
})

function choose(key: string): void {
  if (key === CUSTOM) return
  form.deposit_on = key === DEPOSIT
  const schedule = settings.value?.schedules.find((candidate) => candidate.key === key)
  form.payment_plan = schedule === undefined ? null : { schedule: schedule.name, method: form.payment_plan?.method ?? 'overschrijving', rows: schedule.rows.map(rowForm) }
}

/** Another kind of quote takes the default schedule of that kind, unless someone chose something else. */
watch(() => form.kind, (kind, before) => {
  const all = settings.value
  if (all === null || locked.value || quote.value === null || quote.value.kind === kind || form.deposit_on) return
  const standard = all.defaults[before] ?? NONE
  if (chosen.value === standard) choose(all.defaults[kind] ?? NONE)
})

function change(): void {
  const current = saved.value
  if (current !== null) editing.value = planForm(current)
}

async function save(): Promise<void> {
  const current = quote.value
  const changed = planToSend(editing.value, true)
  if (current === null || changed === null) return
  const ok = await saving.run(async () => {
    current.payment_plan = await savePaymentPlan(current.id, changed)
  })
  if (ok) editing.value = null
}

async function request(instalmentId: string): Promise<void> {
  const current = quote.value
  if (current === null) return
  let invoiceId = ''
  const ok = await saving.run(async () => {
    invoiceId = await requestInstalment(current.id, instalmentId)
  })
  // Another quote was opened while this ran: leave that one alone.
  const left = (): boolean => current.id !== String(route.params.id)
  if (left()) return
  if (ok) {
    await router.push({ name: 'invoice', params: { id: invoiceId } })
    return
  }
  const fresh = await fetchQuote(current.id).catch(() => current)
  if (!left()) quote.value = fresh
}
</script>

<template>
  <UiCard
    v-if="!accepted || saved || form.deposit_on"
    title="Betaalmomenten"
  >
    <div>
      <UiPill tone="neutral">
        Alleen intern
      </UiPill>
    </div>
    <UiAlert
      v-if="settingsFailed && !accepted"
      tone="error"
    >
      De betaalschema's konden niet worden geladen. Ververs de pagina om een schema te kiezen.
    </UiAlert>
    <UiAlert
      v-if="saving.error.value"
      tone="error"
    >
      {{ saving.error.value }}
    </UiAlert>

    <template v-if="accepted && editing === null">
      <PaymentPlanStatus
        v-if="saved"
        :rows="saved.rows"
        :may-request="canInvoice"
        :busy="saving.busy.value"
        @request="request"
      />
      <p
        v-else
        class="qt-sub"
      >
        Deze offerte heeft één aanbetaling bij akkoord.
      </p>
      <div v-if="saved?.can_change && settings && can('offertes.bewerken')">
        <UiButton
          variant="secondary"
          @click="change"
        >
          Betaalmomenten wijzigen
        </UiButton>
      </div>
    </template>

    <UiEditArea
      v-else
      right="offertes.bewerken"
    >
      <UiFormGrid :columns="2">
        <UiField
          v-if="!accepted"
          v-slot="{ id, describedBy }"
          label="Schema"
        >
          <UiSelect
            :id="id"
            :model-value="chosen"
            :described-by="describedBy"
            :options="options"
            @update:model-value="choose"
          />
        </UiField>
        <UiField
          v-if="plan"
          v-slot="{ id, describedBy }"
          label="Betaalwijze"
        >
          <UiSelect
            :id="id"
            v-model="plan.method"
            :described-by="describedBy"
            :options="METHODS"
          />
        </UiField>
      </UiFormGrid>
      <QuoteDepositFields v-if="form.deposit_on && !accepted" />
      <template v-if="plan">
        <PaymentRows
          v-model="plan.rows"
          :moments="moments"
          :amounts="amounts"
          :fixed="fixed"
        />
        <UiAlert
          v-if="asksMuchUpFront(plan.rows)"
          tone="warning"
        >
          Je vraagt meer dan de helft bij akkoord. Dat mag, maar bij een particuliere klant is hooguit 50% vooraf gebruikelijk.
        </UiAlert>
      </template>
      <div
        v-if="accepted"
        class="qt-actions"
      >
        <UiButton
          variant="primary"
          :busy="saving.busy.value"
          :disabled="plan !== null && planProblem(plan.rows) !== null"
          @click="save"
        >
          Betaalmomenten opslaan
        </UiButton>
        <UiButton
          variant="secondary"
          @click="editing = null"
        >
          Annuleren
        </UiButton>
      </div>
    </UiEditArea>
  </UiCard>
</template>
