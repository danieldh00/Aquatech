<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { RouterLink, useRoute } from 'vue-router'

import { ApiError } from '@/api/errors'
import { meldingMoment, meldingTone } from '@/api/meldingen'
import { fetchLocation, type LocationDossier } from '@/api/klantdossiers'
import { QUOTE_STATUS_LABELS } from '@/api/portal'
import { formatHundredths, PHOTO_KINDS, photoUrl, workOrderDate } from '@/api/workorders'
import { formatCents } from '@/utils/money'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiPageHeader from '@/components/ui/UiPageHeader.vue'
import UiPill from '@/components/ui/UiPill.vue'
import UiTable from '@/components/ui/UiTable.vue'

import '../portaal/portaal.css'

/**
 * Installatiedossier of one address for staff (ADR 0101): every installation there with delivery report, design, zones
 * and photos, the meldingen, the quotes (with total) and the placed material.
 */
const route = useRoute()
const key = computed(() => String(route.params.key))
const location = ref<LocationDossier | null>(null)
const loadError = ref<string | null>(null)
const materialColumns = [
  { key: 'description', label: 'Artikel' },
  { key: 'quantity', label: 'Geplaatst', align: 'right', width: 'small' },
] as const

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
  <p class="pt-back no-print">
    <RouterLink :to="{ name: 'klantdossiers' }">
      Terug naar Klantdossiers
    </RouterLink>
  </p>

  <UiPageHeader
    title="Installatiedossier"
    :subtitle="location?.address"
  >
    <template #actions>
      <UiButton
        class="no-print"
        variant="secondary"
        :disabled="location === null"
        @click="printReport"
      >
        Opleverrapport (PDF)
      </UiButton>
    </template>
  </UiPageHeader>
  <p
    v-if="location && location.customers.length > 0"
    class="pt-sub"
  >
    Klant: <template
      v-for="(customer, index) in location.customers"
      :key="customer.name"
    >
      <RouterLink
        v-if="customer.customer_id"
        :to="{ name: 'customer', params: { id: customer.customer_id } }"
      >{{ customer.name }}</RouterLink>
      <template v-else>{{ customer.name }}</template><template v-if="index < location.customers.length - 1">, </template>
    </template>
  </p>

  <div class="pt-stack">
    <UiAlert
      v-if="loadError"
      tone="error"
    >
      {{ loadError }}
    </UiAlert>
    <p v-else-if="location === null">
      Laden…
    </p>
    <template v-else>
      <UiCard title="Locatie">
        <dl class="pt-kv">
          <dt>Adres</dt><dd>{{ location.address }}</dd>
          <template v-if="location.customers.length > 0">
            <dt>Klant(en)</dt><dd>{{ location.customers.map((customer) => customer.name).join(', ') }}</dd>
          </template>
          <template v-if="location.plans.length > 0">
            <dt>Tekening / plan</dt><dd>{{ location.plans.map((plan) => plan.title).join(', ') }}</dd>
          </template>
        </dl>
      </UiCard>

      <UiCard
        v-for="installation in location.installations"
        :key="installation.id"
        :title="`${installation.number} · ${installation.title || 'Installatie'}`"
      >
        <div class="pt-row">
          <UiPill :tone="installation.status === 'gereed' ? 'success' : 'neutral'">
            {{ installation.status_label }}
          </UiPill>
          <span class="pt-sub">
            <template v-if="installation.completed_on">Opgeleverd op {{ workOrderDate(installation.completed_on) }}</template>
            <template v-else-if="installation.planned_date">Gepland op {{ workOrderDate(installation.planned_date) }}</template>
            <template v-else>Nog niet ingepland</template>
            <template v-if="installation.report.signed_by">, getekend door {{ installation.report.signed_by }}</template>
          </span>
        </div>
        <RouterLink
          class="pt-link"
          :to="{ name: 'workorder', params: { id: installation.id } }"
        >
          Werkorder openen
        </RouterLink>
        <p
          v-if="installation.report.notes"
          class="pt-text"
        >
          {{ installation.report.notes }}
        </p>
        <dl
          v-if="installation.design"
          class="pt-facts"
        >
          <div v-if="installation.design.lawn_m2 > 0">
            <dt>Gazon</dt>
            <dd>{{ installation.design.lawn_m2 }} m²</dd>
          </div>
          <div v-if="installation.design.sprinklers > 0">
            <dt>Sproeiers</dt>
            <dd>{{ installation.design.sprinklers }}</dd>
          </div>
          <div v-if="installation.design.zones > 0">
            <dt>Zones</dt>
            <dd>{{ installation.design.zones }}</dd>
          </div>
          <div v-if="installation.design.pressure_bar > 0">
            <dt>Druk</dt>
            <dd>{{ installation.design.pressure_bar }} bar</dd>
          </div>
          <div v-if="installation.design.flow_m3h > 0">
            <dt>Debiet</dt>
            <dd>{{ installation.design.flow_m3h }} m³/u</dd>
          </div>
        </dl>
        <div
          v-if="installation.zones.length > 0"
          class="pt-tablewrap"
        >
          <table class="pt-table">
            <thead>
              <tr><th>Zone</th><th>Soort</th><th>Onderdelen</th></tr>
            </thead>
            <tbody>
              <tr
                v-for="(zone, index) in installation.zones"
                :key="index"
              >
                <td>{{ zone.name }}</td><td>{{ zone.kind }}</td><td class="pt-wrap">
                  {{ zone.parts }}
                </td>
              </tr>
            </tbody>
          </table>
        </div>
        <ul
          v-if="installation.photos.length > 0"
          class="pt-photos"
        >
          <li
            v-for="photo in installation.photos"
            :key="photo.id"
          >
            <a
              :href="photoUrl(installation.id, photo.id, false)"
              target="_blank"
              rel="noopener"
            >
              <img
                :src="photoUrl(installation.id, photo.id, true)"
                :alt="photoLabel(photo)"
                loading="lazy"
              >
            </a>
            <span class="pt-sub">{{ photoLabel(photo) }}</span>
          </li>
        </ul>
      </UiCard>

      <div class="pt-cards">
        <UiCard
          v-if="location.requests.length > 0"
          title="Meldingen"
        >
          <ul class="pt-list">
            <li
              v-for="item in location.requests"
              :key="item.id"
              class="pt-row"
            >
              <RouterLink
                :to="{ name: 'melding', params: { id: item.id } }"
                class="pt-name"
              >
                {{ item.number }} · {{ item.subject }}
              </RouterLink>
              <UiPill :tone="meldingTone(item.status)">
                {{ item.status_label }}
              </UiPill>
              <span class="pt-sub">{{ item.kind_label }}<template v-if="item.created_at"> · {{ meldingMoment(item.created_at) }}</template></span>
            </li>
          </ul>
        </UiCard>

        <UiCard
          v-if="location.quotes.length > 0"
          title="Offertes"
        >
          <ul class="pt-list">
            <li
              v-for="quote in location.quotes"
              :key="quote.id"
              class="pt-row"
            >
              <RouterLink
                :to="{ name: 'quote', params: { id: quote.id } }"
                class="pt-name"
              >
                {{ quote.number }} · {{ quote.title || 'Offerte' }}
              </RouterLink>
              <UiPill>{{ QUOTE_STATUS_LABELS[quote.status] ?? quote.status }}</UiPill>
              <span class="pt-sub">{{ workOrderDate(quote.quote_date) }}<template v-if="quote.total_cents !== undefined"> · {{ formatCents(quote.total_cents) }}</template></span>
            </li>
          </ul>
        </UiCard>

        <UiCard
          v-if="location.plans.length > 0"
          title="Plannen"
        >
          <ul class="pt-list">
            <li
              v-for="(plan, index) in location.plans"
              :key="index"
            >
              <span class="pt-name">{{ plan.title }}</span>
              <span class="pt-sub">Bij werkorder {{ plan.work_order_number }}</span>
            </li>
          </ul>
        </UiCard>
      </div>

      <UiCard
        v-if="location.materials.length > 0"
        title="Geplaatste materialen"
      >
        <UiTable
          :columns="materialColumns"
          :rows="location.materials"
          :row-key="(line) => line.code || line.description"
          caption="Geplaatste materialen"
        >
          <template #cell-description="{ row }">
            <span class="pt-name">{{ row.description || row.code }}</span>
            <span
              v-if="row.code"
              class="pt-sub"
            >{{ row.code }}</span>
          </template>
          <template #cell-quantity="{ row }">
            {{ formatHundredths(row.placed_hundredths) }} {{ row.unit }}
          </template>
        </UiTable>
      </UiCard>
    </template>
  </div>
</template>

<style scoped>
@media print {
  .no-print {
    display: none !important;
  }
}
</style>
