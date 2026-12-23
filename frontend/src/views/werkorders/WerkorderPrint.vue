<script setup lang="ts">
/* The work order (werkbon) as it prints: one clean sheet with customer, planning, instructions, zones, nozzle settings, steps with a tick box, material and the delivery with signature lines. Only shown when printing. */
import { computed } from 'vue'

import { formatHundredths, workOrderDate, type WorkOrder } from '@/api/workorders'

const props = defineProps<{ workOrder: WorkOrder }>()

const PHASES = [
  { key: 'voorbereiding', label: 'Voorbereiding' },
  { key: 'uitvoering', label: 'Uitvoering' },
  { key: 'oplevering', label: 'Oplevering' },
]

const customerLines = computed(() => {
  const customer = props.workOrder.customer
  const contact = customer.contact ?? ''
  const phone = customer.phone ?? ''
  return [customer.name ?? '', contact !== '' ? `T.a.v. ${contact}` : '', (customer.address ?? '') === '' ? '' : `Werkadres: ${customer.address ?? ''}`, phone !== '' ? `Tel. ${phone}` : ''].filter((line) => line !== '')
})

const designLine = computed(() => {
  const design = props.workOrder.data.design
  if (!design) return ''
  const parts = [
    design.lawn_m2 > 0 ? `${String(design.lawn_m2)} m² gazon` : '',
    design.sprinklers > 0 ? `${String(design.sprinklers)} sproeiers` : '',
    design.zones > 0 ? `${String(design.zones)} zones` : '',
    design.pressure_bar > 0 ? `${String(design.pressure_bar)} bar` : '',
    design.flow_m3h > 0 ? `${String(design.flow_m3h)} m³/u` : '',
    design.main_pipe,
  ]
  return parts.filter((part) => part !== '').join(' · ')
})

/** Behind an installation post stands what the customer who signs this sheet never sees: material, situation and hours (ADR 0172). */
const materials = computed(() => props.workOrder.data.materials.filter((material) => material.post_id === ''))
const hasPosts = computed(() => props.workOrder.data.posts.length > 0)

const plannedHours = computed(() => props.workOrder.data.steps.reduce((sum, step) => sum + step.hours, 0))

/** The steps of one phase. */
function stepsOf(phase: string): WorkOrder['data']['steps'] {
  return props.workOrder.data.steps.filter((step) => step.phase === phase)
}

/** A number of hours as text, empty for none. */
function hoursText(value: number | null): string {
  return value === null || value === 0 ? '' : `${value.toLocaleString('nl-NL')} u`
}
</script>

<template>
  <section
    class="wo-print"
    aria-hidden="true"
  >
    <header class="wo-print__head">
      <div>
        <h1>Werkbon</h1>
        <p>{{ workOrder.title }}</p>
      </div>
      <table class="wo-print__info">
        <tbody>
          <tr>
            <td>Werkorder</td>
            <td><strong>{{ workOrder.number }}</strong></td>
          </tr>
          <tr v-if="workOrder.quote_number">
            <td>Offerte</td>
            <td>{{ workOrder.quote_number }}</td>
          </tr>
          <tr>
            <td>Datum</td>
            <td>{{ workOrder.planned_date ? workOrderDate(workOrder.planned_date) : '–' }}{{ workOrder.start_time ? `, ${workOrder.start_time} uur` : '' }}</td>
          </tr>
          <tr>
            <td>Uitvoerder</td>
            <td>{{ workOrder.assignee_name ?? '–' }}</td>
          </tr>
          <tr v-if="workOrder.crew">
            <td>Ploeg</td>
            <td>{{ workOrder.crew }}</td>
          </tr>
          <tr v-if="!hasPosts">
            <td>Geplande uren</td>
            <td>{{ plannedHours.toLocaleString('nl-NL') }} u</td>
          </tr>
        </tbody>
      </table>
    </header>

    <h2>Klant en werkadres</h2>
    <p class="wo-print__text">
      {{ customerLines.length > 0 ? customerLines.join('\n') : '–' }}
    </p>
    <p v-if="designLine !== ''">
      <strong>Ontwerp{{ workOrder.plan_title ? ` ${workOrder.plan_title}` : '' }}:</strong> {{ designLine }}
    </p>
    <template v-if="workOrder.instructions">
      <h2>Werkinstructies</h2>
      <p class="wo-print__text">
        {{ workOrder.instructions }}
      </p>
    </template>
    <template v-if="workOrder.site_notes">
      <h2>Bijzonderheden locatie</h2>
      <p class="wo-print__text">
        {{ workOrder.site_notes }}
      </p>
    </template>

    <template v-if="(workOrder.data.zones ?? []).length > 0">
      <h2>Zone-indeling</h2>
      <table class="wo-print__lines">
        <thead>
          <tr>
            <th>Zone</th>
            <th>Bestaat uit</th>
            <th class="num">
              Debiet
            </th>
            <th class="num">
              Leiding
            </th>
            <th class="num">
              Druk
            </th>
          </tr>
        </thead>
        <tbody>
          <tr
            v-for="zone in workOrder.data.zones"
            :key="zone.name"
          >
            <td>{{ zone.name }}</td>
            <td>{{ zone.parts }}</td>
            <td class="num">
              {{ zone.flow_lph }} l/u
            </td>
            <td class="num">
              {{ zone.pipe_m }} m
            </td>
            <td class="num">
              {{ zone.pressure_bar }} / {{ zone.required_bar }} bar
            </td>
          </tr>
        </tbody>
      </table>
    </template>

    <template v-if="(workOrder.data.heads ?? []).length > 0">
      <h2>Afstelling sproeikoppen</h2>
      <p class="wo-print__note">
        Linkerrand = begin van de sproeihoek op de tekening (0° = rechts, met de klok mee).
      </p>
      <table class="wo-print__lines">
        <thead>
          <tr>
            <th>Nr</th>
            <th>Zone</th>
            <th>Kop</th>
            <th>Sector</th>
            <th class="num">
              Sproeihoek
            </th>
            <th class="num">
              Worp
            </th>
            <th>Linkerrand</th>
          </tr>
        </thead>
        <tbody>
          <tr
            v-for="head in workOrder.data.heads"
            :key="head.nr"
          >
            <td>{{ head.nr }}</td>
            <td>{{ head.zone }}</td>
            <td>{{ head.nozzle || head.kind }}{{ head.body ? ` · ${head.body}` : '' }}</td>
            <td>{{ head.sector }}</td>
            <td class="num">
              {{ head.arc }}°
            </td>
            <td class="num">
              {{ head.r }} m
            </td>
            <td>{{ head.left_text }}</td>
          </tr>
        </tbody>
      </table>
    </template>

    <h2>Werkstappen</h2>
    <table class="wo-print__lines">
      <thead>
        <tr>
          <th />
          <th>Werkstap</th>
          <th class="num">
            Gepland
          </th>
          <th class="num">
            Werkelijk
          </th>
        </tr>
      </thead>
      <tbody
        v-for="phase in PHASES"
        :key="phase.key"
      >
        <template v-if="stepsOf(phase.key).length > 0">
          <tr class="wo-print__section">
            <td colspan="4">
              {{ phase.label }}
            </td>
          </tr>
          <tr
            v-for="step in stepsOf(phase.key)"
            :key="step.id"
          >
            <td class="wo-print__box">
              <span>{{ step.done ? '✓' : '' }}</span>
            </td>
            <td>
              {{ step.title }}
              <div
                v-if="step.details && step.post_id === ''"
                class="wo-print__note"
              >
                {{ step.details }}
              </div>
            </td>
            <td class="num">
              {{ step.post_id === '' ? hoursText(step.hours) : '' }}
            </td>
            <td class="num">
              {{ step.post_id === '' ? hoursText(step.actual_hours) : '' }}
            </td>
          </tr>
        </template>
      </tbody>
    </table>

    <template v-if="!hasPosts || materials.length > 0">
      <h2>Materialen</h2>
      <table class="wo-print__lines">
        <thead>
          <tr>
            <th />
            <th>Omschrijving</th>
            <th class="num">
              Aantal
            </th>
            <th>Eenh.</th>
          </tr>
        </thead>
        <tbody>
          <tr
            v-for="material in materials"
            :key="material.id"
          >
            <td class="wo-print__box">
              <span>{{ material.picked ? '✓' : '' }}</span>
            </td>
            <td>
              {{ material.description }}
              <span
                v-if="material.code"
                class="wo-print__note"
              >{{ material.code }}</span>
            </td>
            <td class="num">
              {{ formatHundredths(material.quantity_hundredths) }}
            </td>
            <td>{{ material.unit }}</td>
          </tr>
          <tr v-if="materials.length === 0">
            <td colspan="4">
              Geen materialen.
            </td>
          </tr>
        </tbody>
      </table>
    </template>

    <div class="wo-print__end">
      <h2>Oplevering</h2>
      <p class="wo-print__text wo-print__notes">
        {{ workOrder.data.report.notes }}
      </p>
      <div class="wo-print__sign">
        <div>Uitvoerder (naam, datum)</div>
        <div>
          Klant voor gezien{{ workOrder.data.report.signed_by ? `: ${workOrder.data.report.signed_by}` : '' }}{{ workOrder.data.report.completed_on ? `, ${workOrderDate(workOrder.data.report.completed_on)}` : '' }}
        </div>
      </div>
    </div>
  </section>
</template>
