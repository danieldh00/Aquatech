<script setup lang="ts">
import { onMounted, ref } from 'vue'
import { RouterLink } from 'vue-router'

import { ApiError } from '@/api/errors'
import { fetchPortalLocation, portalPhotoUrl, QUOTE_STATUS_LABELS, type PortalLocation } from '@/api/portal'
import { PHOTO_KINDS } from '@/api/workorders'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiPill from '@/components/ui/UiPill.vue'

import { longDay, mediumMoment, workTone } from './portal-format'
import PortalModal from './PortalModal.vue'
import PortalPhotoView from './PortalPhotoView.vue'

import './portaal.css'

/**
 * Installatiedossier of one address as a window over Mijn portaal, like the old portal (ADR 0101): every installation there with delivery report, design,
 * zones and shared photos, the meldingen, the quotes and the placed material. Only what belongs to this customer.
 */
const props = defineProps<{ locationKey: string }>()
const emit = defineEmits<{ close: [] }>()
const location = ref<PortalLocation | null>(null)
const loadError = ref<string | null>(null)
const enlarged = ref<{ src: string; caption: string } | null>(null)

onMounted(async () => {
  try {
    location.value = await fetchPortalLocation(props.locationKey)
  } catch (error) {
    loadError.value = error instanceof ApiError && error.status === 404 ? 'Voor dit adres is geen dossier gevonden.' : error instanceof ApiError ? error.userMessage : 'Onbekende fout'
  }
})

/** The design figures of an installation in one line, like the old portal. */
function designText(design: PortalLocation['installations'][number]['design']): string {
  if (design === null) return ''
  return [
    design.lawn_m2 ? `${String(Math.round(design.lawn_m2))} m² gazon` : '', design.zones ? `${String(design.zones)} zones` : '',
    design.sprinklers ? `${String(design.sprinklers)} sproeiers` : '', design.pressure_bar ? `${String(design.pressure_bar)} bar` : '',
    design.main_pipe ? `hoofdleiding ${design.main_pipe}` : '',
  ].filter(Boolean).join(' · ')
}

/** Opens a photo enlarged. */
function enlarge(installationId: string, photo: { id: string; kind: string; caption: string }): void {
  enlarged.value = { src: portalPhotoUrl(installationId, photo.id, false), caption: photoLabel(photo) }
}

/** The kind of photo in words, for the caption and the alt text. */
function photoLabel(photo: { kind: string; caption: string }): string {
  return photo.caption || PHOTO_KINDS[photo.kind as keyof typeof PHOTO_KINDS] || 'Foto'
}

/** Opens the print window of the browser. */
function print(): void {
  window.print()
}
</script>

<template>
  <PortalModal
    label="Installatiedossier"
    wide
    @close="emit('close')"
  >
    <UiAlert
      v-if="loadError"
      tone="error"
    >
      {{ loadError }}
    </UiAlert>
    <p v-else-if="location === null">
      Laden…
    </p>
    <div
      v-else
      class="pt-dossier"
    >
      <h2>Installatiedossier {{ location.address }}</h2>
      <p
        v-if="location.plans.length > 0"
        class="pt-muted-small"
      >
        Ontwerp: {{ location.plans.map((plan) => plan.title).join(', ') }}
      </p>

      <template
        v-for="installation in location.installations"
        :key="installation.id"
      >
        <h3>
          {{ installation.title || 'Installatie' }}
          <UiPill :tone="workTone(installation.status)">
            {{ installation.status_label }}
          </UiPill>
        </h3>
        <dl class="pt-kv">
          <dt>Werkorder</dt><dd>{{ installation.number }}</dd>
          <template v-if="installation.quote_number">
            <dt>Offerte</dt><dd>{{ installation.quote_number }}</dd>
          </template>
          <template v-if="installation.plan_title">
            <dt>Ontwerp</dt><dd>{{ installation.plan_title }}</dd>
          </template>
          <template v-if="installation.completed_on">
            <dt>Opgeleverd</dt><dd>{{ longDay(installation.completed_on) }}</dd>
          </template>
          <template v-else-if="installation.planned_date">
            <dt>Gepland</dt><dd>{{ longDay(installation.planned_date) }}</dd>
          </template>
          <template v-if="installation.installer">
            <dt>Monteur</dt><dd>{{ installation.installer }}</dd>
          </template>
          <template v-if="installation.report.signed_by">
            <dt>Getekend door</dt><dd>{{ installation.report.signed_by }}</dd>
          </template>
          <template v-if="designText(installation.design)">
            <dt>Installatie</dt><dd>{{ designText(installation.design) }}</dd>
          </template>
        </dl>
        <div
          v-if="installation.report.notes"
          class="pt-notes"
        >
          {{ installation.report.notes }}
        </div>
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
        <div
          v-if="installation.photos.length > 0"
          class="pt-photos"
        >
          <figure
            v-for="photo in installation.photos"
            :key="photo.id"
          >
            <button
              type="button"
              title="Vergroten"
              @click="enlarge(installation.id, photo)"
            >
              <img
                :src="portalPhotoUrl(installation.id, photo.id, true)"
                :alt="photoLabel(photo)"
                loading="lazy"
              >
            </button>
            <figcaption>{{ photoLabel(photo) }}</figcaption>
          </figure>
        </div>
      </template>

      <template v-if="location.requests.length > 0">
        <h3>Meldingen</h3>
        <ul class="pt-steps">
          <li
            v-for="item in location.requests"
            :key="item.id"
          >
            <span>{{ item.number }}</span>
            <span>{{ item.kind_label }}: {{ item.subject }}</span>
            <span class="pt-steps__phase">{{ item.status_label }}<template v-if="item.created_at"> · {{ mediumMoment(item.created_at) }}</template></span>
          </li>
        </ul>
      </template>

      <template v-if="location.quotes.length > 0">
        <h3>Offertes</h3>
        <ul class="pt-steps">
          <li
            v-for="quote in location.quotes"
            :key="quote.id"
          >
            <span>
              <RouterLink :to="{ name: 'portal-quote', params: { id: quote.id } }">{{ quote.number }}</RouterLink>
            </span>
            <span>{{ quote.title }}</span>
            <span class="pt-steps__phase">{{ QUOTE_STATUS_LABELS[quote.status] ?? quote.status }}</span>
          </li>
        </ul>
      </template>

      <template v-if="location.materials.length > 0">
        <h3>Geplaatste materialen</h3>
        <div class="pt-tablewrap">
          <table class="pt-table">
            <thead>
              <tr><th>Omschrijving</th><th class="pt-num">Aantal</th><th>Eenheid</th></tr>
            </thead>
            <tbody>
              <tr
                v-for="(material, index) in location.materials"
                :key="index"
              >
                <td class="pt-wrap">{{ material.description || material.code }}</td>
                <td class="pt-num">{{ (material.placed_hundredths / 100).toLocaleString('nl-NL') }}</td>
                <td>{{ material.unit }}</td>
              </tr>
            </tbody>
          </table>
        </div>
      </template>

      <div class="pt-actions pt-actions--top">
        <UiButton @click="print">
          Afdrukken of opslaan als PDF
        </UiButton>
      </div>
    </div>
    <PortalPhotoView
      v-if="enlarged"
      :src="enlarged.src"
      :caption="enlarged.caption"
      @close="enlarged = null"
    />
  </PortalModal>
</template>
