<script setup lang="ts">
import { onMounted, ref } from 'vue'
import { RouterLink } from 'vue-router'

import { ApiError } from '@/api/errors'
import { meldingMoment, meldingTone } from '@/api/meldingen'
import { fetchPortalLocation, portalPhotoUrl, QUOTE_STATUS_LABELS, type PortalLocation } from '@/api/portal'
import { formatHundredths, PHOTO_KINDS, workOrderDate } from '@/api/workorders'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiPill from '@/components/ui/UiPill.vue'
import UiTable from '@/components/ui/UiTable.vue'

import PortalModal from './PortalModal.vue'

import './portaal.css'

/**
 * Installatiedossier of one address as a window over Mijn portaal, like the old portal (ADR 0101): every installation there with delivery report, design,
 * zones and shared photos, the meldingen, the quotes and the placed material. Only what belongs to this customer.
 */
const props = defineProps<{ locationKey: string }>()
const emit = defineEmits<{ close: [] }>()
const location = ref<PortalLocation | null>(null)
const loadError = ref<string | null>(null)
const materialColumns = [
  { key: 'description', label: 'Artikel' },
  { key: 'quantity', label: 'Geplaatst', align: 'right', width: 'small' },
] as const

onMounted(async () => {
  try {
    location.value = await fetchPortalLocation(props.locationKey)
  } catch (error) {
    loadError.value = error instanceof ApiError && error.status === 404 ? 'Voor dit adres is geen dossier gevonden.' : error instanceof ApiError ? error.userMessage : 'Onbekende fout'
  }
})

/** The kind of photo in words, for the caption and the alt text. */
function photoLabel(photo: { kind: string; caption: string }): string {
  return photo.caption || PHOTO_KINDS[photo.kind as keyof typeof PHOTO_KINDS] || 'Foto'
}
</script>

<template>
  <PortalModal
    label="Installatiedossier"
    wide
    @close="emit('close')"
  >
    <div class="pt-dossier">
      <h2>Installatiedossier</h2>
      <p
        v-if="location"
        class="pt-sub"
      >
        {{ location.address }}
      </p>
    </div>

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
          :to="{ name: 'portal', hash: `#wo=${installation.id}` }"
        >
          Details en afspraak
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
        <ul
          v-if="installation.zones.length > 0"
          class="pt-list"
        >
          <li
            v-for="(zone, index) in installation.zones"
            :key="index"
          >
            <span class="pt-name">{{ zone.name }}</span>
            <span
              v-if="zone.parts"
              class="pt-sub"
            >{{ zone.parts }}</span>
          </li>
        </ul>
        <ul
          v-if="installation.photos.length > 0"
          class="pt-photos"
        >
          <li
            v-for="photo in installation.photos"
            :key="photo.id"
          >
            <a
              :href="portalPhotoUrl(installation.id, photo.id, false)"
              target="_blank"
              rel="noopener"
            >
              <img
                :src="portalPhotoUrl(installation.id, photo.id, true)"
                :alt="photoLabel(photo)"
                loading="lazy"
              >
            </a>
            <span class="pt-sub">{{ photoLabel(photo) }}</span>
          </li>
        </ul>
      </UiCard>

      <div class="pt-grid">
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
                :to="{ name: 'portal', hash: `#melding=${item.id}` }"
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
                :to="{ name: 'portal-quote', params: { id: quote.id } }"
                class="pt-name"
              >
                {{ quote.number }} · {{ quote.title || 'Offerte' }}
              </RouterLink>
              <UiPill>{{ QUOTE_STATUS_LABELS[quote.status] ?? quote.status }}</UiPill>
              <span class="pt-sub">{{ workOrderDate(quote.quote_date) }}</span>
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
  </PortalModal>
</template>
