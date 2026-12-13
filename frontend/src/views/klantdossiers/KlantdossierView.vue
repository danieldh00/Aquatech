<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { RouterLink, useRoute } from 'vue-router'

import { ApiError } from '@/api/errors'
import { meldingMoment } from '@/api/meldingen'
import { fetchLocation, type LocationDossier } from '@/api/klantdossiers'
import { QUOTE_STATUS_LABELS } from '@/api/portal'
import { formatHundredths, PHOTO_KINDS, photoUrl, workOrderDate } from '@/api/workorders'
import { formatCents } from '@/utils/money'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiPill from '@/components/ui/UiPill.vue'

import './klantdossier.css'

/**
 * Installatiedossier of one address for staff (ADR 0101): every installation there with delivery report, design, zones
 * and photos, the meldingen, the quotes (with total) and the placed material.
 */
const route = useRoute()
const key = computed(() => String(route.params.key))
const location = ref<LocationDossier | null>(null)
const loadError = ref<string | null>(null)
const withInternal = ref(true)
const number = new Intl.NumberFormat('nl-NL', { maximumFractionDigits: 1 })
const LOGO = '/app/logo-white.png'

type Installation = LocationDossier['installations'][number]

/** Photos grouped per phase; internal ones only when the checkbox is on. */
function photoGroups(installation: Installation): { kind: string; label: string; photos: Installation['photos'] }[] {
  const visible = installation.photos.filter((photo) => withInternal.value || photo.customer_visible)
  const known = Object.entries(PHOTO_KINDS).map(([kind, label]) => ({ kind, label, photos: visible.filter((photo) => photo.kind === kind) }))
  const other = { kind: 'overig', label: 'Overig', photos: visible.filter((photo) => !(photo.kind in PHOTO_KINDS)) }
  return [...known, other].filter((group) => group.photos.length > 0)
}

const photoTotal = computed(() => (location.value?.installations ?? []).reduce((sum, installation) => sum + installation.photos.filter((photo) => withInternal.value || photo.customer_visible).length, 0))
const doneTotal = computed(() => (location.value?.installations ?? []).filter((installation) => installation.status === 'gereed').length)

/** The design in one line: lawn, sprinklers, zones, pressure, flow, main pipe. */
function designLine(design: NonNullable<Installation['design']>): string {
  return [
    design.lawn_m2 > 0 ? `${number.format(design.lawn_m2)} m² gazon` : '',
    design.sprinklers > 0 ? `${String(design.sprinklers)} sproeiers` : '',
    design.zones > 0 ? `${String(design.zones)} zones` : '',
    design.pressure_bar > 0 ? `${number.format(design.pressure_bar)} bar` : '',
    design.flow_m3h > 0 ? `${number.format(design.flow_m3h)} m³/u` : '',
    design.main_pipe !== '' ? `hoofdleiding ${design.main_pipe}` : '',
  ].filter(Boolean).join(' · ')
}

function executedBy(installation: Installation): string {
  return [...new Set([installation.assignee_name, installation.installer].filter((name) => name !== ''))].join(', ')
}

function plannerUrl(planId: string): string {
  return `/app/beregening/?plan=${encodeURIComponent(planId)}`
}

const today = new Intl.DateTimeFormat('nl-NL', { day: 'numeric', month: 'long', year: 'numeric', timeZone: 'Europe/Amsterdam' }).format(new Date())

onMounted(async () => {
  try {
    location.value = await fetchLocation(key.value)
  } catch (error) {
    loadError.value = error instanceof ApiError && error.status === 404 ? 'Voor dit adres is geen dossier gevonden.' : error instanceof ApiError ? error.userMessage : 'Onbekende fout'
  }
})

/** The kind of photo in words, for the caption and the alt text. */
function photoLabel(photo: { kind: string; caption: string }): string {
  return photo.caption || PHOTO_KINDS[photo.kind as keyof typeof PHOTO_KINDS] || 'Foto'
}

/** The browser prints the dossier as a delivery report; "Save as PDF" gives the PDF (like the old app). */
function printReport(): void {
  window.print()
}
</script>

<template>
  <div class="kd-bar no-print">
    <RouterLink
      class="kd-back"
      :to="{ name: 'klantdossiers' }"
    >
      ← Overzicht
    </RouterLink>
    <span class="kd-bar__spacer" />
    <label class="kd-check"><input
      v-model="withInternal"
      type="checkbox"
    > Ook interne foto's</label>
    <UiButton
      :disabled="location === null"
      @click="printReport"
    >
      Opleverrapport / PDF
    </UiButton>
  </div>

  <UiAlert
    v-if="loadError"
    tone="error"
  >
    {{ loadError }}
  </UiAlert>
  <p v-else-if="location === null">
    Installatiedossier laden…
  </p>
  <div
    v-else
    class="kd-stack"
  >
    <header class="kd-head">
      <img
        :src="LOGO"
        alt="AquaTech Service"
      >
      <div class="kd-head__title">
        <h1>Installatiedossier {{ location.address }}</h1>
        <span class="kd-head__sub">{{ doneTotal }} van {{ location.installations.length }} installaties opgeleverd · {{ location.requests.length }} meldingen · {{ photoTotal }} foto's · bijgewerkt {{ today }}</span>
      </div>
      <div class="kd-head__company">
        AquaTech Service
      </div>
    </header>

    <section class="kd-section">
      <h3>Locatie</h3>
      <dl class="kd-info">
        <div><dt>Adres</dt><dd>{{ location.address }}</dd></div>
        <div v-if="location.customers.length > 0">
          <dt>Klant(en)</dt>
          <dd>
            <template
              v-for="(customer, index) in location.customers"
              :key="customer.name"
            >
              <RouterLink
                v-if="customer.customer_id"
                :to="{ name: 'customer', params: { id: customer.customer_id } }"
              >{{ customer.name }}</RouterLink>
              <template v-else>{{ customer.name }}</template><br v-if="index < location.customers.length - 1">
            </template>
          </dd>
        </div>
        <div v-if="location.plans.length > 0">
          <dt>Tekening / plan</dt>
          <dd>
            <template
              v-for="(plan, index) in location.plans"
              :key="index"
            >
              {{ plan.title }}<br v-if="index < location.plans.length - 1">
            </template>
          </dd>
        </div>
      </dl>
    </section>

    <section
      v-for="installation in location.installations"
      :key="installation.id"
      class="kd-section kd-section--inst"
      :class="{ 'kd-section--open': installation.status !== 'gereed' }"
    >
      <div class="kd-inst-head">
        <h2>{{ installation.title || 'Installatie' }}</h2>
        <UiPill :tone="installation.status === 'gereed' ? 'success' : 'neutral'">
          {{ installation.status_label }}
        </UiPill>
        <span class="kd-bar__spacer" />
        <RouterLink
          class="kd-open no-print"
          :to="{ name: 'workorder', params: { id: installation.id } }"
        >
          Werkorder {{ installation.number }} openen
        </RouterLink>
      </div>
      <dl class="kd-info">
        <div><dt>Adres</dt><dd>{{ installation.address || location.address }}</dd></div>
        <div>
          <dt>Opgeleverd op</dt>
          <dd>{{ workOrderDate(installation.completed_on) || (installation.status === 'gereed' ? '' : 'Nog niet opgeleverd') }}</dd>
        </div>
        <div v-if="installation.report.signed_by">
          <dt>Afgetekend door (klant)</dt><dd>{{ installation.report.signed_by }}</dd>
        </div>
        <div v-if="executedBy(installation)">
          <dt>Uitgevoerd door</dt><dd>{{ executedBy(installation) }}</dd>
        </div>
        <div v-if="installation.planned_date && installation.status !== 'gereed'">
          <dt>Gepland</dt><dd>{{ workOrderDate(installation.planned_date) }}</dd>
        </div>
        <div><dt>Werkorder</dt><dd>{{ installation.number }}</dd></div>
        <div v-if="installation.quote_id">
          <dt>Offerte</dt>
          <dd>
            <RouterLink :to="{ name: 'quote', params: { id: installation.quote_id } }">
              {{ installation.quote_number || 'offerte' }}
            </RouterLink>
          </dd>
        </div>
        <div v-if="installation.plan_id">
          <dt>Ontwerp</dt>
          <dd><a :href="plannerUrl(installation.plan_id)">{{ installation.plan_title || 'beregeningsplan' }}</a></dd>
        </div>
      </dl>
      <div
        v-if="installation.design && designLine(installation.design)"
        class="kd-design"
      >
        <b>Ontwerp:</b> {{ designLine(installation.design) }}
      </div>
      <template v-if="installation.report.notes">
        <h3>Opmerkingen bij de oplevering</h3>
        <p class="kd-notes">
          {{ installation.report.notes }}
        </p>
      </template>

      <h3>Foto's</h3>
      <p
        v-if="photoGroups(installation).length === 0"
        class="kd-empty"
      >
        Geen foto's bij deze installatie.
      </p>
      <template
        v-for="group in photoGroups(installation)"
        :key="group.kind"
      >
        <div class="kd-phase">
          {{ group.label }} ({{ group.photos.length }})
        </div>
        <ul class="kd-photos">
          <li
            v-for="photo in group.photos"
            :key="photo.id"
            class="kd-photo"
          >
            <span
              v-if="!photo.customer_visible"
              class="kd-photo__badge"
            >Alleen intern</span>
            <a
              :href="photoUrl(installation.id, photo.id, false)"
              target="_blank"
              rel="noopener"
              :aria-label="`${photoLabel(photo)} vergroten`"
            >
              <img
                :src="photoUrl(installation.id, photo.id, true)"
                alt=""
                loading="lazy"
              >
            </a>
            <div class="kd-photo__meta">
              <span>{{ photoLabel(photo) }}</span>
              <span>{{ meldingMoment(photo.taken_at || photo.created_at) }}</span>
            </div>
          </li>
        </ul>
      </template>

      <details
        v-if="installation.zones.length > 0"
        open
      >
        <summary>Zone-indeling ({{ installation.zones.length }})</summary>
        <div
          class="kd-tablewrap"
          data-layout-scroll-x
          tabindex="0"
          role="region"
          aria-label="Tabel"
        >
          <table class="kd-table">
            <thead>
              <tr>
                <th>Zone</th><th>Soort</th><th>Onderdelen</th><th class="num">
                  l/u
                </th><th class="num">
                  Leiding
                </th><th class="num">
                  Druk
                </th>
              </tr>
            </thead>
            <tbody>
              <tr
                v-for="(zone, index) in installation.zones"
                :key="index"
                :class="{ bad: !zone.ok }"
              >
                <td>{{ zone.name }}</td><td>{{ zone.kind }}</td><td>{{ zone.parts }}</td>
                <td class="num">
                  {{ number.format(zone.flow_lph) }}
                </td>
                <td class="num">
                  {{ zone.pipe_m > 0 ? `${number.format(zone.pipe_m)} m` : '' }}
                </td>
                <td class="num">
                  {{ zone.pressure_bar !== 0 ? `${number.format(zone.pressure_bar)} bar` : '' }}
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </details>
      <details v-if="installation.materials.length > 0">
        <summary>Geplaatste materialen ({{ installation.materials.length }})</summary>
        <div
          class="kd-tablewrap"
          data-layout-scroll-x
          tabindex="0"
          role="region"
          aria-label="Tabel"
        >
          <table class="kd-table">
            <thead>
              <tr>
                <th>Code</th><th>Omschrijving</th><th class="num">
                  Aantal
                </th><th>Eenh.</th>
              </tr>
            </thead>
            <tbody>
              <tr
                v-for="(material, index) in installation.materials"
                :key="index"
              >
                <td>{{ material.code }}</td><td>{{ material.description }}</td>
                <td class="num">
                  {{ formatHundredths(material.placed_hundredths) }}
                </td>
                <td>{{ material.unit }}</td>
              </tr>
            </tbody>
          </table>
        </div>
      </details>
    </section>

    <section
      v-if="location.requests.length > 0"
      class="kd-section"
    >
      <h3>Meldingen</h3>
      <div
          class="kd-tablewrap"
          data-layout-scroll-x
          tabindex="0"
          role="region"
          aria-label="Tabel"
        >
        <table class="kd-table">
          <thead>
            <tr><th>Nummer</th><th>Soort</th><th>Onderwerp</th><th>Status</th><th>Gemeld</th></tr>
          </thead>
          <tbody>
            <tr
              v-for="item in location.requests"
              :key="item.id"
            >
              <td>
                <RouterLink :to="{ name: 'melding', params: { id: item.id } }">
                  {{ item.number }}
                </RouterLink>
              </td>
              <td>{{ item.kind_label }}{{ item.urgent ? ' (spoed)' : '' }}</td>
              <td>{{ item.subject }}</td>
              <td>{{ item.status_label }}</td>
              <td>{{ item.created_at ? workOrderDate(item.created_at) : '' }}</td>
            </tr>
          </tbody>
        </table>
      </div>
    </section>

    <section
      v-if="location.materials.length > 0"
      class="kd-section"
    >
      <h3>Materialen op deze locatie</h3>
      <div
          class="kd-tablewrap"
          data-layout-scroll-x
          tabindex="0"
          role="region"
          aria-label="Tabel"
        >
        <table class="kd-table">
          <thead>
            <tr>
              <th>Code</th><th>Omschrijving</th><th class="num">
                Geplaatst (werkorder)
              </th><th class="num">
                Verbruikt (geboekt)
              </th><th>Eenh.</th>
            </tr>
          </thead>
          <tbody>
            <tr
              v-for="(material, index) in location.materials"
              :key="index"
            >
              <td>{{ material.code }}</td><td>{{ material.description }}</td>
              <td class="num">
                {{ material.placed_hundredths > 0 ? formatHundredths(material.placed_hundredths) : '–' }}
              </td>
              <td class="num">
                {{ material.used_hundredths > 0 ? formatHundredths(material.used_hundredths) : '–' }}
              </td>
              <td>{{ material.unit }}</td>
            </tr>
          </tbody>
        </table>
      </div>
    </section>

    <section
      v-if="location.quotes.length > 0"
      class="kd-section no-print"
    >
      <h3>Offertes</h3>
      <div
          class="kd-tablewrap"
          data-layout-scroll-x
          tabindex="0"
          role="region"
          aria-label="Tabel"
        >
        <table class="kd-table">
          <thead>
            <tr>
              <th>Nummer</th><th>Omschrijving</th><th>Status</th><th class="num">
                Totaal incl. btw
              </th><th>Datum</th>
            </tr>
          </thead>
          <tbody>
            <tr
              v-for="quote in location.quotes"
              :key="quote.id"
            >
              <td>
                <RouterLink :to="{ name: 'quote', params: { id: quote.id } }">
                  {{ quote.number }}
                </RouterLink>
              </td>
              <td>{{ quote.title }}</td>
              <td>{{ QUOTE_STATUS_LABELS[quote.status] ?? quote.status }}</td>
              <td class="num">
                {{ quote.total_cents !== undefined ? formatCents(quote.total_cents) : '' }}
              </td>
              <td>{{ workOrderDate(quote.quote_date) }}</td>
            </tr>
          </tbody>
        </table>
      </div>
    </section>
    <p class="kd-foot">
      AquaTech Service · aquatechservice.nl
    </p>
  </div>
</template>

<style scoped>
@media print {
  .no-print {
    display: none !important;
  }
}
</style>
