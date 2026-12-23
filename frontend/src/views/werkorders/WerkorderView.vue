<script setup lang="ts">
import { defineAsyncComponent, provide, ref } from 'vue'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiField from '@/components/ui/UiField.vue'
import UiFormGrid from '@/components/ui/UiFormGrid.vue'
import UiInput from '@/components/ui/UiInput.vue'
import UiPill from '@/components/ui/UiPill.vue'
import UiSelect from '@/components/ui/UiSelect.vue'
import UiTable from '@/components/ui/UiTable.vue'
import UiTextarea from '@/components/ui/UiTextarea.vue'
import WerkorderFotos from './WerkorderFotos.vue'
import { RouterLink } from 'vue-router'
import { formatCents } from '@/utils/money'
import WorkOrderCustomerCard from './WorkOrderCustomerCard.vue'
import WorkOrderPlanningCard from './WorkOrderPlanningCard.vue'
import WorkOrderTimeCard from './WorkOrderTimeCard.vue'
import WorkOrderStepsCard from './WorkOrderStepsCard.vue'
import WorkOrderMaterialsCard from './WorkOrderMaterialsCard.vue'
import WorkOrderExtrasCard from './WorkOrderExtrasCard.vue'
import WorkOrderOtherCostsCard from './WorkOrderOtherCostsCard.vue'
import WorkOrderSourceCard from './WorkOrderSourceCard.vue'
import WorkOrderCrewCard from './WorkOrderCrewCard.vue'
import WorkOrderStockCard from './WorkOrderStockCard.vue'
import WorkOrderBookingsCard from './WorkOrderBookingsCard.vue'
import UnsavedChangesDialog from '@/components/ui/UnsavedChangesDialog.vue'
import { provideUnsavedGuard } from '@/composables/useUnsavedChanges'
import WorkOrderDialogs from './WorkOrderDialogs.vue'
import { useWorkOrderEditor, WORK_ORDER_EDITOR } from './useWorkOrderEditor'
import UiEditArea from '@/components/ui/UiEditArea.vue'
import { can } from '@/session'
import './workorders.css'

/** The document chain loads on its own, so its chunk stays out of the main bundle's preload map. */
const PaymentPlanCard = defineAsyncComponent(() => import('@/components/payment-plan/PaymentPlanCard.vue'))
const DocumentChain = defineAsyncComponent(() => import('@/components/sales/DocumentChain.vue'))
// Costing has its own data and is only for the right `nacalculatie`: its own chunk, loaded when shown.
const WerkorderPrint = defineAsyncComponent(() => import('./WerkorderPrint.vue'))
const PlanDrawing = defineAsyncComponent(() => import('@/components/plan/PlanDrawing.vue'))
const WerkorderNacalculatie = defineAsyncComponent(() => import('./WerkorderNacalculatie.vue'))

/** One work order (ADR 0080); the state lives in useWorkOrderEditor, the big blocks are their own components. */
const guard = provideUnsavedGuard()
const editor = useWorkOrderEditor()
provide(WORK_ORDER_EDITOR, editor)
const { acting, askNumber, canCost, canInvoice, canWipe, confirmDelete, confirmMaterials, confirmWipe, costingFinalized, describe, discard, exportExcel, extrasChanged, extrasVersion, form, headColumns, invoicing, isConflict, isNew, loadError, loading, makeInvoice, menuOpen, offlineSince, offlineText, openPlanner, planWarnings, printWorkOrder, queued, reZones, reload, reportForm, router, save, saved, saving, statusOptions, typedNumber, workOrder, zoneColumns } = editor

/** Where a new work order comes from; only an empty one has a form to fill in. */
const source = ref<'quotes' | 'orders' | 'empty'>(can('offertes.inzien') ? 'quotes' : can('verkooporders.inzien') ? 'orders' : 'empty')
</script>

<template>
  <div class="wo-head">
    <h1>{{ isNew ? 'Nieuwe werkorder' : `Werkorder ${workOrder?.number ?? ''}` }}</h1>
    <span
      v-if="saved"
      class="wo-sub"
    >{{ saved }}</span>
    <span class="wo-head__spacer" />
    <label
      v-if="workOrder"
      class="wo-head__status"
    >
      <span>Status</span>
      <UiSelect
        v-model="form.status"
        aria-label="Status"
        :options="statusOptions"
        :disabled="!can('werkorders.bewerken')"
      />
    </label>
    <UiButton
      v-if="workOrder"
      variant="primary"
      @click="printWorkOrder"
    >
      Werkbon / PDF
    </UiButton>
    <div
      v-if="workOrder"
      class="wo-menu"
    >
      <UiButton
        aria-haspopup="true"
        :aria-expanded="menuOpen"
        aria-label="Meer acties"
        @click="menuOpen = !menuOpen"
      >
        ⋯
      </UiButton>
      <ul
        v-if="menuOpen"
        class="wo-menu__list"
      >
        <li v-if="canInvoice && workOrder.status !== 'geannuleerd'">
          <button
            type="button"
            @click="menuOpen = false; makeInvoice()"
          >
            Factuur maken
          </button>
        </li>
        <li>
          <button
            type="button"
            @click="menuOpen = false; exportExcel()"
          >
            Exporteer naar Excel
          </button>
        </li>
        <li v-if="workOrder.plan_id">
          <button
            type="button"
            @click="menuOpen = false; openPlanner()"
          >
            Plan openen in de planner
          </button>
        </li>
        <li v-if="workOrder.plan_id && can('werkorders.bewerken')">
          <button
            type="button"
            @click="menuOpen = false; reZones()"
          >
            Zones en afstelling opnieuw uit het plan
          </button>
        </li>
        <li v-if="workOrder.quote_id && can('werkorders.bewerken')">
          <button
            type="button"
            @click="menuOpen = false; confirmMaterials = true"
          >
            Materialen opnieuw uit de offerte
          </button>
        </li>
        <li v-if="workOrder.quote_id">
          <button
            type="button"
            @click="menuOpen = false; router.push({ name: 'quote', params: { id: workOrder?.quote_id ?? '' } })"
          >
            Offerte openen
          </button>
        </li>
        <li v-if="can('werkorders.volledig')">
          <button
            type="button"
            class="wo-menu__danger"
            @click="menuOpen = false; askNumber = false; typedNumber = ''; confirmDelete = true"
          >
            Verwijderen
          </button>
        </li>
        <li v-if="canWipe">
          <button
            type="button"
            class="wo-menu__danger"
            @click="menuOpen = false; confirmWipe = true"
          >
            Definitief wissen
          </button>
        </li>
      </ul>
    </div>
  </div>

  <DocumentChain
    v-if="workOrder && !isNew"
    :id="workOrder.id"
    kind="work_order"
  />

  <PaymentPlanCard
    v-if="workOrder?.quote_id && !isNew && can('offertes.inzien')"
    :quote-id="workOrder.quote_id"
  />

  <div class="wo-stack">
    <UiAlert
      v-if="loadError"
      tone="error"
    >
      De werkorder kon niet worden geladen: {{ loadError }}
    </UiAlert>

    <UiAlert
      v-if="acting.error.value && !confirmDelete"
      tone="error"
    >
      {{ acting.error.value }}
    </UiAlert>

    <UiAlert
      v-if="planWarnings.length > 0"
      tone="warning"
    >
      Aandachtspunten van het plan: {{ planWarnings.join(' ') }}
    </UiAlert>

    <UiAlert
      v-if="offlineSince"
      tone="warning"
    >
      Geen verbinding: je ziet de versie van {{ offlineText }}. Uren en materiaal boeken kan wel; ze gaan mee zodra er weer verbinding is.
    </UiAlert>

    <UiCard
      v-if="queued.length > 0"
      title="Wacht op verbinding"
    >
      <ul class="wo-steps">
        <li
          v-for="item in queued"
          :key="item.clientId"
          class="wo-queued"
        >
          <span>{{ describe(item) }}</span>
          <span
            v-if="item.error"
            class="wo-error"
          >Niet geboekt: {{ item.error }}</span>
          <UiButton
            v-if="item.error"
            variant="secondary"
            @click="discard(item.clientId)"
          >
            Weggooien
          </UiButton>
        </li>
      </ul>
    </UiCard>

    <p v-if="loading">
      Werkorder laden…
    </p>

    <template v-else-if="isNew || workOrder">
      <UiEditArea
        v-if="isNew"
        right="werkorders.bewerken"
        note
      >
        <WorkOrderSourceCard v-model="source" />
      </UiEditArea>
      <UiEditArea
        v-if="!isNew || source === 'empty'"
        right="werkorders.bewerken"
        :note="!isNew"
      >
        <div class="wo-cols">
          <WorkOrderCustomerCard />
          <WorkOrderPlanningCard />
        </div>

        <div class="wo-cols">
          <UiCard title="Werkinstructies">
            <UiTextarea
              v-model="form.instructions"
              aria-label="Werkinstructies"
              :rows="4"
              :maxlength="4000"
              placeholder="Wat moet de ploeg weten over de uitvoering: afwijkingen van het plan, afspraken met de klant, volgorde."
            />
          </UiCard>
          <UiCard title="Bijzonderheden locatie">
            <UiTextarea
              v-model="form.siteNotes"
              aria-label="Bijzonderheden locatie"
              :rows="4"
              :maxlength="2000"
              placeholder="Bereikbaarheid, parkeren, sleutel, honden, kabels en leidingen, grondsoort."
            />
          </UiCard>
        </div>

        <UiCard title="Interne notitie">
          <UiTextarea
            v-model="form.internalNote"
            aria-label="Interne notitie"
            :rows="3"
            :maxlength="2000"
            placeholder="Alleen voor het kantoor (nooit zichtbaar voor de klant)."
          />
          <UiAlert
            v-if="saving.error.value"
            tone="error"
          >
            {{ saving.error.value }}
            <UiButton
              v-if="isConflict"
              variant="ghost"
              @click="reload"
            >
              Opnieuw laden
            </UiButton>
          </UiAlert>
          <div class="wo-actions">
            <UiButton
              variant="primary"
              :busy="saving.busy.value"
              @click="save"
            >
              {{ isNew ? 'Werkorder maken' : 'Opslaan' }}
            </UiButton>
          </div>
        </UiCard>
      </UiEditArea>

      <template v-if="workOrder">
        <UiCard
          v-if="workOrder.drawing"
          title="Tekening"
        >
          <PlanDrawing :drawing="workOrder.drawing" />
        </UiCard>

        <UiCard
          v-if="(workOrder.data.zones ?? []).length > 0 || workOrder.data.design"
          title="Omzetting en zone-indeling"
        >
          <p
            v-if="workOrder.data.design"
            class="wo-sub"
          >
            {{ workOrder.data.design.lawn_m2 }} m² gazon · {{ workOrder.data.design.sprinklers }} sproeiers · {{ workOrder.data.design.zones }} zones ·
            {{ workOrder.data.design.pressure_bar }} bar · {{ workOrder.data.design.flow_m3h }} m³/u<template v-if="workOrder.data.design.main_pipe"> · hoofdleiding {{ workOrder.data.design.main_pipe }}</template>
          </p>
          <UiTable
            :columns="zoneColumns"
            :rows="workOrder.data.zones ?? []"
            :row-key="(zone) => zone.name"
            caption="Zone-indeling"
          >
            <template #cell-zone="{ row }">
              <span class="wo-name">{{ row.name }}</span>
              <span class="wo-sub">{{ row.kind }}</span>
            </template>
            <template #cell-state="{ row }">
              <UiPill :tone="row.ok ? 'success' : 'warning'">
                {{ row.ok ? 'Druk is genoeg' : 'Te weinig druk' }}
              </UiPill>
            </template>
          </UiTable>
        </UiCard>

        <UiCard
          v-if="(workOrder.data.heads ?? []).length > 0"
          title="Afstelling koppen"
        >
          <UiTable
            :columns="headColumns"
            :rows="workOrder.data.heads ?? []"
            :row-key="(head) => String(head.nr)"
            caption="Afstelling van de sproeikoppen"
          >
            <template #cell-nozzle="{ row }">
              {{ row.nozzle || row.kind }}
              <span
                v-if="row.body"
                class="wo-sub"
              >{{ row.body }}</span>
            </template>
            <template #cell-position="{ row }">
              {{ row.x }} ; {{ row.y }}
            </template>
          </UiTable>
        </UiCard>

        <UiEditArea right="werkorders.bewerken">
          <WorkOrderTimeCard />

          <WorkOrderStepsCard />

          <WorkOrderMaterialsCard />

          <WorkOrderOtherCostsCard />

          <WorkOrderCrewCard />

          <WorkOrderStockCard />

          <WorkOrderBookingsCard />

          <WorkOrderExtrasCard
            v-if="offlineSince === null"
            :work-order="workOrder"
            @changed="extrasChanged"
          />

          <UiCard title="Oplevering">
            <UiFormGrid :columns="2">
              <UiField
                v-slot="{ id: fieldId, describedBy }"
                label="Opmerkingen na uitvoering"
                class="full"
              >
                <UiTextarea
                  :id="fieldId"
                  v-model="reportForm.notes"
                  :described-by="describedBy"
                  :rows="3"
                />
              </UiField>
              <UiField
                v-slot="{ id: fieldId, describedBy }"
                label="Opgeleverd op"
              >
                <UiInput
                  :id="fieldId"
                  v-model="reportForm.completedOn"
                  type="date"
                  :described-by="describedBy"
                />
              </UiField>
              <UiField
                v-slot="{ id: fieldId, describedBy }"
                label="Afgetekend door (klant)"
              >
                <UiInput
                  :id="fieldId"
                  v-model="reportForm.signedBy"
                  :described-by="describedBy"
                />
              </UiField>
            </UiFormGrid>
          </UiCard>
        </UiEditArea>

        <WerkorderFotos :work-order-id="workOrder.id" />

        <WerkorderNacalculatie
          v-if="canCost && offlineSince === null && workOrder.id"
          :key="workOrder.id"
          :work-order-id="workOrder.id"
          :version="JSON.stringify([workOrder.revision, workOrder.status, workOrder.hours.map((hour) => [hour.id, hour.minutes]), workOrder.materials.map((line) => [line.id, line.quantity_hundredths, line.article_id]), extrasVersion])"
          @finalized="costingFinalized"
        />

        <UiCard
          v-if="canInvoice && workOrder.invoices !== null"
          title="Facturen"
        >
          <p
            v-if="workOrder.invoices.length === 0"
            class="wo-sub"
          >
            Nog geen factuur. Een concept volgt vanzelf als de werkorder gereed is, of maak hem nu.
          </p>
          <ul
            v-else
            class="wo-steps"
          >
            <li
              v-for="invoice in workOrder.invoices"
              :key="invoice.id"
            >
              <RouterLink :to="{ name: 'invoice', params: { id: invoice.id } }">
                {{ invoice.number ?? 'Concept' }}
              </RouterLink>
              <span class="wo-sub">{{ formatCents(invoice.total_cents) }}<template v-if="invoice.credited"> · gecrediteerd</template></span>
            </li>
          </ul>
          <UiAlert
            v-if="invoicing.error.value"
            tone="error"
          >
            {{ invoicing.error.value }}
          </UiAlert>
          <div class="wo-actions">
            <UiButton
              :busy="invoicing.busy.value"
              @click="makeInvoice(invoicing)"
            >
              Factuur maken
            </UiButton>
          </div>
        </UiCard>
      </template>
    </template>
  </div>

  <WerkorderPrint
    v-if="workOrder"
    :work-order="workOrder"
  />

  <WorkOrderDialogs />

  <UnsavedChangesDialog
    :labels="guard.asking.value"
    @stay="guard.stay"
    @leave="guard.leave"
  />
</template>
