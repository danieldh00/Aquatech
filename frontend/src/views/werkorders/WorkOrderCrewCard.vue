<script setup lang="ts">
import { computed } from 'vue'

import { type CrewMember } from '@/api/workorders'
import UiButton from '@/components/ui/UiButton.vue'
import UiFoldCard from '@/components/ui/UiFoldCard.vue'
import UiField from '@/components/ui/UiField.vue'
import UiInput from '@/components/ui/UiInput.vue'

import { useWorkOrderEditorContext } from './useWorkOrderEditor'
import WorkOrderNumber from './WorkOrderNumber.vue'

/**
 * Block Ploeg per dag (Melding: TAK-0365): who comes along on which working day, and a hired company. Only for whoever
 * sees the nacalculatie: it changes the planning, the cost and the margin, never what the customer pays.
 */
const { canCost, crewList, form, isChangedPart, isWrongPart, workOrder } = useWorkOrderEditorContext()

const days = computed(() => Math.max(1, Math.min(20, Number(form.days) || 1)))
const helpers = computed(() => crewList.value.filter((member) => member.kind === 'hulp'))
const companies = computed(() => crewList.value.filter((member) => member.kind === 'bedrijf'))

const summary = computed(() => crewList.value.map((member) => member.name || (member.kind === 'hulp' ? 'Hulp' : 'Ingehuurd bedrijf')).join(', ') || 'Alleen de uitvoerder')

const textOf = (event: Event): string => (event.target as HTMLInputElement).value

function toggleDay(member: CrewMember, day: number): void {
  member.days = member.days.includes(day) ? member.days.filter((present) => present !== day) : [...member.days, day].sort((left, right) => left - right)
}

function add(kind: CrewMember['kind']): void {
  crewList.value.push({ id: crypto.randomUUID().slice(0, 8), kind, name: '', days: [], tempo_pct: 50, cost_rate_cents: 0, hours_hundredths: 0, hired_cents: 0 })
}

function remove(id: string): void {
  crewList.value = crewList.value.filter((member) => member.id !== id)
}
</script>

<template>
  <UiFoldCard
    v-if="canCost && workOrder?.data.travel"
    part="ploeg"
    title="Ploeg per dag"
    :summary="summary"
    :changed="isChangedPart('ploeg')"
    :error="isWrongPart('ploeg')"
    right="werkorders.bewerken"
  >
    <p class="wo-sub">
      Alleen voor planning, kosten en marge. De klant betaalt hetzelfde.
    </p>
    <div
      class="wo-crew__scroll"
      tabindex="0"
      role="region"
      aria-label="Aanwezig per dag"
    >
      <table class="wo-crew__days">
        <thead>
          <tr>
            <th scope="col">
              Dag
            </th>
            <th
              v-for="day in days"
              :key="day"
              scope="col"
            >
              {{ day }}
            </th>
          </tr>
        </thead>
        <tbody>
          <tr>
            <th scope="row">
              {{ workOrder.assignee_name ?? 'Hoofdmonteur' }}
            </th>
            <td
              v-for="day in days"
              :key="day"
            >
              ✓
            </td>
          </tr>
          <tr
            v-for="member in helpers"
            :key="member.id"
          >
            <th scope="row">
              {{ member.name || 'Hulp' }}
            </th>
            <td
              v-for="day in days"
              :key="day"
            >
              <input
                type="checkbox"
                :checked="member.days.includes(day)"
                :aria-label="`${member.name || 'Hulp'} op dag ${day}`"
                @change="toggleDay(member, day)"
              >
            </td>
          </tr>
        </tbody>
      </table>
    </div>
    <div
      v-for="member in helpers"
      :key="member.id"
      class="wo-crew"
    >
      <UiField
        v-slot="{ id }"
        label="Hulp"
      >
        <UiInput
          :id="id"
          v-model="member.name"
        />
      </UiField>
      <UiField
        v-slot="{ id }"
        label="Kosten per uur"
      >
        <WorkOrderNumber
          :id="id"
          :model-value="member.cost_rate_cents"
          money
          @update:model-value="member.cost_rate_cents = $event ?? 0"
        />
      </UiField>
      <UiField
        v-slot="{ id }"
        label="Tempo (%)"
      >
        <UiInput
          :id="id"
          :model-value="String(member.tempo_pct)"
          inputmode="numeric"
          @change="member.tempo_pct = Math.max(0, Math.min(100, Math.round(Number(textOf($event)) || 0)))"
        />
      </UiField>
      <UiButton
        variant="ghost"
        :aria-label="`${member.name || 'Hulp'} verwijderen`"
        @click="remove(member.id)"
      >
        ×
      </UiButton>
    </div>
    <div
      v-for="member in companies"
      :key="member.id"
      class="wo-crew"
    >
      <UiField
        v-slot="{ id }"
        label="Ingehuurd bedrijf"
      >
        <UiInput
          :id="id"
          v-model="member.name"
        />
      </UiField>
      <UiField
        v-slot="{ id }"
        label="Bedrag excl."
      >
        <WorkOrderNumber
          :id="id"
          :model-value="member.hired_cents"
          money
          @update:model-value="member.hired_cents = $event ?? 0"
        />
      </UiField>
      <UiField
        v-slot="{ id }"
        label="Uren overgenomen"
      >
        <WorkOrderNumber
          :id="id"
          :model-value="member.hours_hundredths"
          @update:model-value="member.hours_hundredths = $event ?? 0"
        />
      </UiField>
      <UiButton
        variant="ghost"
        :aria-label="`${member.name || 'Bedrijf'} verwijderen`"
        @click="remove(member.id)"
      >
        ×
      </UiButton>
    </div>
    <div class="wo-actions">
      <UiButton @click="add('hulp')">
        + Hulp
      </UiButton>
      <UiButton @click="add('bedrijf')">
        + Bedrijf inhuren
      </UiButton>
    </div>
  </UiFoldCard>
</template>
