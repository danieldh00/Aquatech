<script setup lang="ts">
import { ApiError } from '@/api/errors'
import { fetchPaymentSchedules, savePaymentSchedules, type PaymentSchedules } from '@/api/payment-plans'
import PaymentRows from '@/components/payment-plan/PaymentRows.vue'
import { newRow, planProblem, rowForm, rowsToSend, validDays, type RowForm } from '@/components/payment-plan/payment-rows'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiEditArea from '@/components/ui/UiEditArea.vue'
import UiField from '@/components/ui/UiField.vue'
import UiFormGrid from '@/components/ui/UiFormGrid.vue'
import UiInput from '@/components/ui/UiInput.vue'
import UiPageHeader from '@/components/ui/UiPageHeader.vue'
import UiSelect from '@/components/ui/UiSelect.vue'
import UnsavedChangesDialog from '@/components/ui/UnsavedChangesDialog.vue'
import { useSubmit } from '@/composables/useSubmit'
import { provideUnsavedGuard, useDirtyBlock } from '@/composables/useUnsavedChanges'
import { computed, onMounted, reactive, ref } from 'vue'
import { RouterLink } from 'vue-router'

/** Beheer > Betaalschema's (ADR 0176): schedules, own payment moments and the default per kind of quote. */

const loaded = ref(false)
const loadError = ref<string | null>(null)
const saved = ref(false)
const submit = useSubmit()
const form = reactive({
  moments: [] as { key: string; name: string; own: boolean }[],
  schedules: [] as { key: string; name: string; rows: RowForm[] }[],
  handel: '',
  installatie: '',
  material_days: '7',
})

const guard = provideUnsavedGuard()
const { markClean } = useDirtyBlock("Betaalschema's", () => toSend())

const ownMoments = computed(() => form.moments.filter((moment) => moment.own))
const scheduleOptions = computed(() => [{ value: '', label: 'Geen betaalmomenten' }, ...form.schedules.map((schedule) => ({ value: schedule.key, label: schedule.name || 'Zonder naam' }))])
const problem = computed(() => {
  if (form.schedules.some((schedule) => schedule.name.trim() === '')) return 'Geef elk schema een naam.'
  if (ownMoments.value.some((moment) => moment.name.trim() === '')) return 'Geef elk eigen betaalmoment een naam.'
  if (form.material_days !== '0' && !validDays(form.material_days)) return 'Vul bij het materiaal 0 tot en met 90 dagen in.'
  const wrong = form.schedules.find((schedule) => schedule.rows.length === 0 || planProblem(schedule.rows, false) !== null)
  return wrong === undefined ? null : `Schema "${wrong.name}": ${planProblem(wrong.rows, false) ?? 'voeg een termijn toe.'}`
})

function toSend(): PaymentSchedules {
  return {
    moments: form.moments.map((moment) => ({ ...moment, name: moment.name.trim() })),
    schedules: form.schedules.map((schedule) => ({ key: schedule.key, name: schedule.name.trim(), rows: rowsToSend(schedule.rows) })),
    defaults: { handel: form.handel || null, installatie: form.installatie || null },
    material_days: Number(form.material_days) || 0,
  }
}

function fill(source: PaymentSchedules): void {
  form.moments = source.moments.map((moment) => ({ ...moment }))
  form.schedules = source.schedules.map((schedule) => ({ key: schedule.key, name: schedule.name, rows: schedule.rows.map(rowForm) }))
  form.handel = source.defaults.handel ?? ''
  form.installatie = source.defaults.installatie ?? ''
  form.material_days = String(source.material_days)
  loaded.value = true
  markClean()
}

onMounted(async () => {
  try {
    fill(await fetchPaymentSchedules())
  } catch (error) {
    loadError.value = error instanceof ApiError ? error.userMessage : 'Onbekende fout'
  }
})

/** A key of its own, so renaming never loosens what refers to it. */
function newKey(prefix: string): string {
  return `${prefix}-${crypto.randomUUID().slice(0, 13)}`
}

function addSchedule(): void {
  form.schedules.push({ key: newKey('schema'), name: '', rows: [newRow([])] })
}

function removeSchedule(index: number): void {
  const key = form.schedules[index]?.key
  form.schedules.splice(index, 1)
  if (form.handel === key) form.handel = ''
  if (form.installatie === key) form.installatie = ''
}

function addMoment(): void {
  form.moments.push({ key: newKey('moment'), name: '', own: true })
}

/** The schedules that use a moment: it can only go when there are none. */
function usedIn(key: string): string[] {
  return form.schedules.filter((schedule) => schedule.rows.some((row) => row.moment === key)).map((schedule) => schedule.name)
}

function removeMoment(key: string): void {
  form.moments = form.moments.filter((moment) => moment.key !== key)
}

async function save(): Promise<void> {
  saved.value = false
  if (problem.value !== null) return
  saved.value = await submit.run(async () => {
    fill(await savePaymentSchedules(toSend()))
  })
}
</script>

<template>
  <UiPageHeader
    title="Betaalschema's"
    subtitle="Wanneer je welk deel van een offerte vraagt. Alleen intern: de klant ziet het schema niet."
  />
  <UnsavedChangesDialog
    :labels="guard.asking.value"
    @stay="guard.stay"
    @leave="guard.leave"
  />

  <div class="stack">
    <UiAlert
      v-if="loadError"
      tone="error"
    >
      De betaalschema's konden niet worden geladen: {{ loadError }}
    </UiAlert>
    <p v-else-if="!loaded">
      Laden…
    </p>
    <form
      v-if="loaded"
      class="stack"
      novalidate
      @submit.prevent="save"
    >
      <UiAlert
        v-if="submit.error.value"
        tone="error"
      >
        {{ submit.error.value }}
      </UiAlert>
      <UiAlert
        v-if="saved"
        tone="success"
      >
        De betaalschema's zijn opgeslagen. Bestaande offertes veranderen niet.
      </UiAlert>
      <UiEditArea
        right="instellingen.bewerken"
        note
      >
        <UiCard title="Standaard op een nieuwe offerte">
          <UiFormGrid>
            <UiField
              v-slot="{ id, describedBy }"
              label="Handel"
            >
              <UiSelect
                :id="id"
                v-model="form.handel"
                :described-by="describedBy"
                :options="scheduleOptions"
              />
            </UiField>
            <UiField
              v-slot="{ id, describedBy }"
              label="Installatie"
            >
              <UiSelect
                :id="id"
                v-model="form.installatie"
                :described-by="describedBy"
                :options="scheduleOptions"
              />
            </UiField>
            <UiField
              v-slot="{ id, describedBy }"
              label="Vóór levering materiaal: dagen voor de geplande datum"
            >
              <UiInput
                :id="id"
                v-model="form.material_days"
                inputmode="numeric"
                :described-by="describedBy"
              />
            </UiField>
          </UiFormGrid>
          <p class="muted">
            De teksten van het betaalverzoek en de herinnering pas je aan bij
            <RouterLink :to="{ name: 'mail-layout' }">Huisstijl > Mail-opmaak</RouterLink>.
          </p>
        </UiCard>

        <UiCard
          v-for="(schedule, index) in form.schedules"
          :key="schedule.key"
          :title="schedule.name || 'Nieuw schema'"
        >
          <UiField
            v-slot="{ id, describedBy }"
            label="Naam van het schema"
          >
            <UiInput
              :id="id"
              v-model="schedule.name"
              :described-by="describedBy"
            />
          </UiField>
          <PaymentRows
            v-model="schedule.rows"
            :moments="form.moments"
            :dates="false"
          />
          <div>
            <UiButton
              variant="danger"
              @click="removeSchedule(index)"
            >
              Schema verwijderen
            </UiButton>
          </div>
        </UiCard>
        <div>
          <UiButton
            variant="secondary"
            @click="addSchedule"
          >
            + Schema
          </UiButton>
        </div>

        <UiCard title="Eigen betaalmomenten">
          <p class="muted">
            De vaste momenten (zoals Bij akkoord en Na oplevering) volgen de offerte, werkorder en bestelling vanzelf. Een eigen moment
            komt niet vanzelf aan de beurt: je zet de factuur klaar met de knop op de offerte.
          </p>
          <ul class="moments">
            <li
              v-for="moment in ownMoments"
              :key="moment.key"
            >
              <UiInput
                v-model="moment.name"
                aria-label="Naam van het betaalmoment"
              />
              <UiButton
                variant="danger"
                :disabled="usedIn(moment.key).length > 0"
                @click="removeMoment(moment.key)"
              >
                Verwijderen
              </UiButton>
              <span
                v-if="usedIn(moment.key).length > 0"
                class="muted"
              >Gebruikt in {{ usedIn(moment.key).join(', ') }}</span>
            </li>
          </ul>
          <div>
            <UiButton
              variant="secondary"
              @click="addMoment"
            >
              + Betaalmoment
            </UiButton>
          </div>
        </UiCard>

        <p
          v-if="problem"
          class="problem"
          role="alert"
        >
          {{ problem }}
        </p>
        <div>
          <UiButton
            type="submit"
            variant="primary"
            :busy="submit.busy.value"
            :disabled="problem !== null"
          >
            Opslaan
          </UiButton>
        </div>
      </UiEditArea>
    </form>
  </div>
</template>

<style scoped>
.stack {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 16px;
}

.muted {
  margin: 0;
  color: var(--color-text-muted);
}

.moments {
  display: grid;
  gap: 8px;
  margin: 0;
  padding: 0;
  list-style: none;
}

.moments li {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 8px;
}

.moments li > :first-child {
  flex: 1 1 200px;
  max-width: 360px;
}

.problem {
  margin: 0;
  color: var(--color-danger);
}
</style>
