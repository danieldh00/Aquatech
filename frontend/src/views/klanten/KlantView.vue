<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue'
import { RouterLink, useRoute } from 'vue-router'

import { fetchCustomerNotes, type CustomerNote } from '@/api/customerNotes'
import { ApiError } from '@/api/errors'
import {
  anonymizeCustomer,
  archiveCustomer,
  checkCustomerVat,
  downloadPrivacyExport,
  fetchAnonymizePreview,
  disableCustomerLogin,
  enableCustomerLogin,
  fetchCustomer,
  inviteCustomer,
  loginLabel,
  momentLabel,
  percentLabel,
  restoreCustomer,
  updateCustomer,
  type CustomerCard,
} from '@/api/klanten'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiField from '@/components/ui/UiField.vue'
import UiFormGrid from '@/components/ui/UiFormGrid.vue'
import UiInput from '@/components/ui/UiInput.vue'
import UiPageHeader from '@/components/ui/UiPageHeader.vue'
import UiPill from '@/components/ui/UiPill.vue'
import { useSubmit, useRecordLabel } from '@/composables/useSubmit'
import { saveFile } from '@/utils/save-file'
import { can, moduleOn } from '@/session'

import CustomerDocumentsCard from './CustomerDocumentsCard.vue'
import CustomerNotesCard from './CustomerNotesCard.vue'
import CustomerOnAccountCard from './CustomerOnAccountCard.vue'
import CustomerFormFields from './CustomerFormFields.vue'
import { customerToForm, emptyCustomerForm, toCustomerInput } from './customer-form'
import CustomerPriceAgreementsCard from './prijsafspraken/CustomerPriceAgreementsCard.vue'
import UiEditArea from '@/components/ui/UiEditArea.vue'
import { inputToBp, UNREADABLE_NUMBER } from '@/utils/number-input'

/**
 * The customer card (ADR 0022): the data of one customer, the VIES check of the VAT number, the sign-in and the
 * archive, plus the quotes, work orders and invoices of the customer (each only with its right).
 */

const route = useRoute()

const card = ref<CustomerCard | null>(null)
const loadError = ref<string | null>(null)
const notice = ref<string | null>(null)

const form = ref(emptyCustomerForm())
const wholesale = ref(false)
const discount = ref('')
const remindersOff = ref(false)
const autoInvoice = ref(true)

/** Notes about this customer from the mobile app (Melding: TAK-0343); only while the part is on. */
const notes = ref<CustomerNote[]>([])
const openNotes = computed(() => notes.value.filter((note) => note.status === 'nieuw'))
const lastOpenNote = computed(() => openNotes.value[0] ?? null)

const saving = useSubmit()
const acting = useSubmit()
/** Archiving or switching off the sign-in waits for a second click. */
const confirming = ref<'archive' | 'disable' | null>(null)

const customer = computed(() => card.value?.customer ?? null)
useRecordLabel(() => customer.value?.name)
const mayManage = computed(() => card.value?.may_manage === true)
const business = computed(() => form.value.customer_group === 'zakelijk')
const saveGeneralError = computed(() => {
  const field = saving.fieldError('customer')
  if (field !== undefined) return field
  return Object.keys(saving.fieldErrors.value).length > 0 ? null : saving.error.value
})
const actionError = computed(() => acting.fieldError('customer') ?? acting.fieldError('email') ?? acting.fieldError('vat_number') ?? acting.error.value)

const vatTone = computed(() => {
  const status = customer.value?.vat_check?.status
  return status === 'geldig' ? 'success' : status === 'ongeldig' ? 'danger' : 'warning'
})

/** Everything on the form as text, to see whether something typed is not saved yet. */
const formText = computed(() => JSON.stringify([form.value, wholesale.value, discount.value, remindersOff.value, autoInvoice.value]))
let savedText = formText.value

/** Shows a card from the API and fills the form with it. */
function show(next: CustomerCard): void {
  card.value = next
  form.value = customerToForm(next.customer)
  wholesale.value = next.customer.wholesale
  discount.value = next.customer.wholesale_discount_bp === 0 ? '' : String(next.customer.wholesale_discount_bp / 100).replace('.', ',')
  remindersOff.value = next.customer.reminders_off
  autoInvoice.value = next.customer.auto_invoice
  savedText = formText.value
  confirming.value = null
}

async function load(id: string): Promise<void> {
  loadError.value = null
  try {
    show(await fetchCustomer(id))
    notes.value = moduleOn('pwa-klantnotities') ? await fetchCustomerNotes(id).catch(() => []) : []
  } catch (error) {
    card.value = null
    loadError.value = error instanceof ApiError && error.status === 404 ? 'Deze klant bestaat niet (meer).' : error instanceof ApiError ? error.userMessage : 'Onbekende fout'
  }
}

onMounted(() => {
  void load(String(route.params.id))
})
watch(
  () => route.params.id,
  (id) => {
    if (typeof id === 'string') void load(id)
  },
)

async function save(decision?: 'approve' | 'reject'): Promise<void> {
  const current = customer.value
  if (current === null) return
  if (decision !== undefined) form.value.customer_group = decision === 'approve' ? 'zakelijk' : 'particulier'
  const isWholesale = business.value && wholesale.value
  const discountBp = isWholesale ? inputToBp(discount.value) : 0
  if (saving.refuse({ wholesale_discount_bp: discountBp === undefined && UNREADABLE_NUMBER })) return
  const ok = await saving.run(async () => {
    show(
      await updateCustomer(current.id, {
        ...toCustomerInput(form.value),
        wholesale: isWholesale,
        wholesale_discount_bp: discountBp ?? 0,
        reminders_off: remindersOff.value,
        auto_invoice: autoInvoice.value,
        ...(decision === undefined ? {} : { business_decision: decision }),
      }),
    )
  })
  notice.value = ok ? (decision === 'approve' ? 'Zakelijk account goedgekeurd: prijzen excl. btw.' : decision === 'reject' ? 'Aanvraag afgewezen: de klant blijft particulier.' : 'De klant is opgeslagen.') : null
}

/** Runs an action on the card and shows the answer; typed fields that are not saved yet stay (Melding: TAK-0394). */
async function act(action: (id: string) => Promise<CustomerCard>, message: string): Promise<void> {
  const current = customer.value
  if (current === null) return
  const result: { next: CustomerCard | null } = { next: null }
  const ok = await acting.run(async () => {
    result.next = await action(current.id)
  })
  confirming.value = null
  if (!ok || result.next === null) return
  if (formText.value === savedText) show(result.next)
  else card.value = result.next
  notice.value = message
}

async function invite(): Promise<void> {
  const current = customer.value
  if (current === null) return
  const result = { message: '' }
  await act(async (id) => {
    const answer = await inviteCustomer(id)
    result.message = answer.message
    return answer
  }, '')
  if (result.message !== '') notice.value = result.message
}

function onArchive(): void {
  if (confirming.value !== 'archive') {
    confirming.value = 'archive'
    return
  }
  void act(archiveCustomer, 'De klant staat in het archief.')
}

function onDisable(): void {
  if (confirming.value !== 'disable') {
    confirming.value = 'disable'
    return
  }
  void act(disableCustomerLogin, 'De inlog is uitgeschakeld. Openstaande sessies zijn beëindigd.')
}

// Privacy (AVG): export all personal data, or erase it for good. Erasing is for administrators and asks for the exact
// name and the password of the administrator; the server says what blocks it (for example an open order).
const privacyOpen = ref(false)
const blockers = ref<string[]>([])
const eraseWarnings = ref<string[]>([])
const eraseName = ref('')
const erasePassword = ref('')
const privacyError = ref<string | null>(null)
const privacyBusy = ref(false)
const erasing = useSubmit()

async function exportData(): Promise<void> {
  const current = customer.value
  if (current === null) return
  privacyBusy.value = true
  privacyError.value = null
  try {
    const file = await downloadPrivacyExport(current.id)
    saveFile(file.blob, file.filename)
  } catch (error) {
    privacyError.value = error instanceof ApiError ? error.userMessage : 'Onbekende fout'
  } finally {
    privacyBusy.value = false
  }
}

async function openErase(): Promise<void> {
  const current = customer.value
  if (current === null) return
  privacyBusy.value = true
  privacyError.value = null
  try {
    const preview = await fetchAnonymizePreview(current.id)
    blockers.value = preview.blockers
    eraseWarnings.value = preview.warnings
    eraseName.value = ''
    erasePassword.value = ''
    erasing.error.value = null
    erasing.fieldErrors.value = {}
    privacyOpen.value = true
  } catch (error) {
    privacyError.value = error instanceof ApiError ? error.userMessage : 'Onbekende fout'
  } finally {
    privacyBusy.value = false
  }
}

async function erase(): Promise<void> {
  const current = customer.value
  if (current === null) return
  const result: { next: CustomerCard | null } = { next: null }
  const ok = await erasing.run(async () => {
    result.next = await anonymizeCustomer(current.id, eraseName.value, erasePassword.value)
  })
  if (!ok || result.next === null) return
  privacyOpen.value = false
  show(result.next)
  notice.value = 'De persoonsgegevens zijn gewist.'
}
</script>

<template>
  <UiPageHeader
    :title="customer?.name ?? 'Klant'"
    :subtitle="customer?.company_name ?? undefined"
  >
    <template
      v-if="openNotes.length > 0"
      #actions
    >
      <UiPill tone="danger">
        {{ openNotes.length }} {{ openNotes.length === 1 ? 'notitie' : 'notities' }}
      </UiPill>
    </template>
  </UiPageHeader>

  <UiAlert
    v-if="loadError"
    tone="error"
  >
    {{ loadError }}
  </UiAlert>

  <div
    v-else-if="customer && card"
    class="layout"
  >
    <div class="stack">
      <UiAlert
        v-if="notice"
        tone="success"
      >
        {{ notice }}
      </UiAlert>
      <UiAlert
        v-if="lastOpenNote"
        tone="warning"
      >
        <span class="note-banner"><strong>{{ openNotes.length }} open klantnotitie{{ openNotes.length === 1 ? '' : 's' }}</strong> – laatste: "{{ lastOpenNote.body }}" ({{ lastOpenNote.kind_label }}, {{ lastOpenNote.author_name ?? 'onbekend' }}, {{ momentLabel(lastOpenNote.created_at) }})</span>
      </UiAlert>
      <UiAlert
        v-if="customer.anonymized"
        tone="warning"
      >
        De persoonsgegevens van deze klant zijn gewist. De kaart blijft bestaan voor facturen en kan niet worden teruggehaald.
      </UiAlert>
      <UiAlert
        v-else-if="customer.archived"
        tone="warning"
      >
        Deze klant staat in het archief. Haal hem terug om hem te wijzigen.
      </UiAlert>

      <UiAlert
        v-if="customer.business_requested && !customer.archived"
        tone="warning"
      >
        <span class="request">
          <UiPill tone="warning">
            Aanvraag zakelijk
          </UiPill>
          <span>De klant vroeg een zakelijk account aan.</span>
          <span
            v-if="mayManage"
            class="request-actions"
          >
            <UiButton
              variant="primary"
              :busy="saving.busy.value"
              @click="save('approve')"
            >
              Goedkeuren
            </UiButton>
            <UiButton
              :busy="saving.busy.value"
              @click="save('reject')"
            >
              Afwijzen
            </UiButton>
          </span>
        </span>
      </UiAlert>

      <UiEditArea right="klanten.bewerken" note>
        <UiCard title="Gegevens">
          <form
            id="customer-form"
            novalidate
            @submit.prevent="save()"
          >
            <fieldset
              class="plain"
              :disabled="customer.archived"
            >
              <UiFormGrid>
                <CustomerFormFields
                  v-model="form"
                  id-prefix="card"
                  :may-manage="mayManage"
                  :field-error="saving.fieldError"
                />
                <label
                  v-if="business"
                  class="check full"
                >
                  <input
                    v-model="wholesale"
                    type="checkbox"
                    :disabled="!mayManage"
                  >
                  <span>Groothandelsklant (snelbestellijst en staffelprijzen in de webshop)</span>
                </label>
                <UiField
                  v-if="business && wholesale"
                  v-slot="{ id, describedBy, invalid }"
                  label="Vaste groothandelskorting (%)"
                  hint="0 tot en met 50. Telt niet op bij staffel- of categoriekorting; de hoogste geldt."
                  :error="saving.fieldError('wholesale_discount_bp') ?? saving.fieldError('wholesale')"
                >
                  <UiInput
                    :id="id"
                    v-model="discount"
                    inputmode="decimal"
                    :described-by="describedBy"
                    :invalid="invalid"
                    :disabled="!mayManage"
                    autocomplete="off"
                  />
                </UiField>
                <label class="check full">
                  <input
                    v-model="remindersOff"
                    type="checkbox"
                  >
                  <span>Geen betalingsherinneringen sturen</span>
                </label>
                <label class="check full">
                  <input
                    v-model="autoInvoice"
                    type="checkbox"
                  >
                  <span>Facturen automatisch maken en versturen (uit = concept om eerst te controleren)</span>
                </label>
                <UiAlert
                  v-if="saveGeneralError"
                  class="full"
                  tone="error"
                >
                  {{ saveGeneralError }}
                </UiAlert>
              </UiFormGrid>
            </fieldset>
            <div class="actions">
              <UiButton
                variant="primary"
                type="submit"
                :busy="saving.busy.value"
                :disabled="customer.archived"
              >
                Opslaan
              </UiButton>
            </div>
          </form>
        </UiCard>
      </UiEditArea>

      <CustomerOnAccountCard
        v-if="mayManage && !customer.anonymized"
        :key="customer.id"
        :customer-id="customer.id"
        :disabled="customer.archived"
      />

      <UiEditArea v-if="customer.customer_group === 'zakelijk' && can('instellingen.inzien')" right="instellingen.bewerken">
        <CustomerPriceAgreementsCard
          :key="customer.id"
          :customer-id="customer.id"
        />
      </UiEditArea>
    </div>

    <div class="stack">
      <UiAlert
        v-if="actionError"
        tone="error"
      >
        {{ actionError }}
      </UiAlert>

      <UiEditArea right="klanten.bewerken">
        <UiCard title="Inlog">
          <p>
            <UiPill :tone="loginLabel(customer.login).tone">
              {{ loginLabel(customer.login).label }}
            </UiPill>
          </p>
          <p class="hint">
            Met een inlog ziet de klant de eigen offertes en afspraken en kan in de webshop bestellen.
          </p>
          <UiAlert
            v-if="confirming === 'disable'"
            tone="warning"
          >
            De klant kan dan niet meer inloggen en open sessies worden beëindigd. Klik nogmaals om te bevestigen.
          </UiAlert>
          <div
            v-if="mayManage && !customer.archived"
            class="buttons"
          >
            <UiButton
              v-if="customer.login !== 'uitgeschakeld'"
              :busy="acting.busy.value"
              :disabled="!customer.email"
              @click="invite"
            >
              {{ customer.login === 'geen' ? 'Uitnodigen' : 'Uitnodiging opnieuw sturen' }}
            </UiButton>
            <UiButton
              v-if="customer.login === 'uitgeschakeld'"
              :busy="acting.busy.value"
              @click="act(enableCustomerLogin, 'De inlog is weer ingeschakeld.')"
            >
              Inlog inschakelen
            </UiButton>
            <UiButton
              v-else-if="customer.login !== 'geen'"
              :variant="confirming === 'disable' ? 'danger' : 'secondary'"
              :busy="acting.busy.value"
              @click="onDisable"
            >
              {{ confirming === 'disable' ? 'Ja, uitschakelen' : 'Inlog uitschakelen' }}
            </UiButton>
          </div>
          <p
            v-if="mayManage && !customer.email && customer.login === 'geen'"
            class="hint"
          >
            Vul eerst een e-mailadres in om de klant uit te nodigen.
          </p>
          <p
            v-if="!mayManage"
            class="hint"
          >
            Alleen een beheerder geeft een klant een inlog.
          </p>
        </UiCard>
      </UiEditArea>

      <UiCard
        v-if="customer.vat_number"
        title="Btw-nummer"
      >
        <p class="vat-number">
          {{ customer.vat_number }}
        </p>
        <p v-if="customer.vat_check">
          <UiPill :tone="vatTone">
            VIES: {{ customer.vat_check.status }}
          </UiPill>
          <span class="hint block">
            Gecontroleerd op {{ momentLabel(customer.vat_check.checked_at) }}<template v-if="customer.vat_check.name">, op naam van {{ customer.vat_check.name }}</template>.
          </span>
        </p>
        <UiButton
          v-if="can('klanten.bewerken')"
          :busy="acting.busy.value"
          @click="act(checkCustomerVat, 'Het btw-nummer is opnieuw gecontroleerd bij VIES.')"
        >
          Opnieuw controleren
        </UiButton>
      </UiCard>

      <UiCard
        v-if="customer.wholesale"
        title="Groothandel"
      >
        <p>Vaste korting: {{ percentLabel(customer.wholesale_discount_bp) }}</p>
      </UiCard>

      <UiCard
        v-if="card.debtor && can('facturen.inzien')"
        title="Debiteur"
      >
        <p>
          Debiteurnummer
          <RouterLink :to="{ name: 'debtors', query: { zoek: String(card.debtor.number) } }">
            {{ card.debtor.number }}
          </RouterLink>
        </p>
      </UiCard>

      <CustomerNotesCard
        v-if="moduleOn('pwa-klantnotities')"
        :notes="notes"
        @handled="(note) => (notes = notes.map((item) => (item.id === note.id ? note : item)))"
      />

      <CustomerDocumentsCard
        :quotes="card.quotes"
        :orders="card.orders"
        :work-orders="card.work_orders"
        :invoices="card.invoices"
      />

      <UiEditArea right="klanten.bewerken">
        <UiCard title="Archief">
          <p class="hint">
            Een klant in het archief staat niet meer in de lijst en de keuzelijsten. Er wordt niets verwijderd.
          </p>
          <UiAlert
            v-if="confirming === 'archive'"
            tone="warning"
          >
            Klik nogmaals om {{ customer.name }} te archiveren.
          </UiAlert>
          <UiButton
            v-if="customer.archived"
            :busy="acting.busy.value"
            :disabled="customer.anonymized"
            @click="act(restoreCustomer, 'De klant is teruggehaald uit het archief.')"
          >
            Terughalen uit archief
          </UiButton>
          <UiButton
            v-else
            :variant="confirming === 'archive' ? 'danger' : 'secondary'"
            :busy="acting.busy.value"
            @click="onArchive"
          >
            {{ confirming === 'archive' ? 'Ja, archiveren' : 'Archiveren' }}
          </UiButton>
        </UiCard>
      </UiEditArea>

      <UiCard title="Privacy">
        <p class="hint">
          Alle persoonsgegevens van deze klant als Excel-bestand, voor een inzageverzoek. Wissen kan alleen een beheerder.
        </p>
        <UiAlert
          v-if="privacyError"
          tone="error"
        >
          {{ privacyError }}
        </UiAlert>
        <div class="buttons">
          <UiButton
            :busy="privacyBusy"
            @click="exportData"
          >
            Gegevens exporteren
          </UiButton>
          <UiButton
            v-if="mayManage && !customer.anonymized"
            variant="danger"
            :busy="privacyBusy"
            @click="openErase"
          >
            Persoonsgegevens wissen
          </UiButton>
        </div>
        <form
          v-if="privacyOpen"
          class="erase"
          novalidate
          @submit.prevent="erase"
        >
          <UiAlert
            v-if="blockers.length > 0"
            tone="warning"
          >
            Wissen kan nu niet:
            <ul>
              <li
                v-for="blocker in blockers"
                :key="blocker"
              >
                {{ blocker }}
              </li>
            </ul>
          </UiAlert>
          <template v-else>
            <UiAlert tone="warning">
              Dit kan niet ongedaan worden. Naam, contactgegevens, adres en inlog worden gewist; de klant en zijn facturen
              blijven als &quot;Verwijderde persoon&quot; bestaan. Het beveiligingslogboek blijft bewaard.
            </UiAlert>
            <UiAlert
              v-if="eraseWarnings.length > 0"
              tone="warning"
            >
              Let op, deze klant heeft nog openstaande facturen. Ze blijven staan met naam en adres:
              <ul>
                <li
                  v-for="warning in eraseWarnings"
                  :key="warning"
                >
                  {{ warning }}
                </li>
              </ul>
            </UiAlert>
            <UiField
              v-slot="{ id, describedBy, invalid }"
              :label="`Typ de naam: ${customer.name}`"
              :error="erasing.fieldError('confirm')"
            >
              <UiInput
                :id="id"
                v-model="eraseName"
                :described-by="describedBy"
                :invalid="invalid"
                autocomplete="off"
              />
            </UiField>
            <UiField
              v-slot="{ id, describedBy, invalid }"
              label="Uw wachtwoord"
              :error="erasing.fieldError('password')"
            >
              <UiInput
                :id="id"
                v-model="erasePassword"
                type="password"
                :described-by="describedBy"
                :invalid="invalid"
                autocomplete="current-password"
              />
            </UiField>
            <UiAlert
              v-if="erasing.fieldError('customer') ?? (Object.keys(erasing.fieldErrors.value).length > 0 ? null : erasing.error.value)"
              tone="error"
            >
              {{ erasing.fieldError('customer') ?? erasing.error.value }}
            </UiAlert>
            <div class="buttons">
              <UiButton @click="privacyOpen = false">
                Annuleren
              </UiButton>
              <UiButton
                variant="danger"
                type="submit"
                :busy="erasing.busy.value"
              >
                Definitief wissen
              </UiButton>
            </div>
          </template>
        </form>
      </UiCard>
    </div>
  </div>

  <p
    v-else
    aria-busy="true"
  >
    Klant laden…
  </p>
</template>

<style scoped>
.note-banner {
  overflow-wrap: anywhere;
}

.layout {
  display: grid;
  gap: 16px;
  grid-template-columns: minmax(0, 1fr);
  align-items: start;
}

@media (min-width: 1100px) {
  .layout {
    grid-template-columns: minmax(0, 2fr) minmax(0, 1fr);
  }
}

.stack {
  display: grid;
  gap: 16px;
  min-width: 0;
}

.request {
  display: flex;
  flex-wrap: wrap;
  gap: 8px 12px;
  align-items: center;
}

.request-actions {
  display: flex;
  gap: 8px;
  margin-left: auto;
}

.plain {
  min-width: 0;
  margin: 0;
  padding: 0;
  border: 0;
}

.check {
  display: flex;
  gap: 10px;
  align-items: center;
  min-height: var(--target-min);
  cursor: pointer;
}

/* 24px: minimum target size (WCAG 2.5.8), checked by the e2e layout test. */
.check input {
  flex: none;
  width: 24px;
  height: 24px;
  margin: 0;
  accent-color: var(--color-accent);
}

.actions {
  display: flex;
  justify-content: flex-end;
  margin-top: 16px;
}

.buttons {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
}

.hint {
  color: var(--color-text-muted);
  font-size: 0.875rem;
}

.block {
  display: block;
  margin-top: 4px;
}

.vat-number {
  margin: 0 0 8px;
  font-weight: 600;
  overflow-wrap: anywhere;
}

.erase {
  display: grid;
  gap: 12px;
  margin-top: 16px;
}
</style>
