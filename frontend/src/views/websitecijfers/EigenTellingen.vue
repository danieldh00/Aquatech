<script setup lang="ts">
import { computed } from 'vue'

import type { VisitFigures } from '@/api/site-figures'
import UiCard from '@/components/ui/UiCard.vue'
import UiStats from '@/components/ui/UiStats.vue'
import UiTable from '@/components/ui/UiTable.vue'
import { can } from '@/session'

import { barName, compared, cookieShares, number } from './figures'

/** What the Hub counts on the website next to the visits: clicks to call or to send a message, and the answers to the cookie notice. */
const props = defineProps<{ clicks: NonNullable<VisitFigures['clicks']>, cookies: NonNullable<VisitFigures['cookies']> }>()

const clickTiles = computed(() => {
  const { now, before } = props.clicks
  return [
    { value: number(now.phone), label: compared('Klikken op bellen', number(before?.phone)) },
    { value: number(now.whatsapp), label: compared('Klikken op WhatsApp', number(before?.whatsapp)) },
  ]
})
const cookieTiles = computed(() => {
  const now = cookieShares(props.cookies.now)
  const before = props.cookies.before && cookieShares(props.cookies.before)
  return [
    { value: now.agreed, label: compared('Geaccepteerd', before?.agreed ?? '–') },
    { value: now.refused, label: compared('Geweigerd', before?.refused ?? '–') },
    { value: now.ignored, label: compared('Geen keuze gemaakt', before?.ignored ?? '–') },
  ]
})
const clickRows = computed(() => props.clicks.bars.map((bar) => ({ ...bar, name: barName(bar) })))
const cookieRows = computed(() => props.cookies.bars.map((bar) => ({ ...bar, name: barName(bar), share: cookieShares(bar).agreed })))
const right = 'right' as const
const date = { key: 'name', label: 'Datum', sortable: false }
const clickColumns = [date, { key: 'phone', label: 'Bellen', align: right }, { key: 'whatsapp', label: 'WhatsApp', align: right }]
const cookieColumns = [
  date, { key: 'shown', label: 'Getoond', align: right }, { key: 'agreed', label: 'Geaccepteerd', align: right }, { key: 'refused', label: 'Geweigerd', align: right }, { key: 'share', label: 'Deel akkoord', align: right, sortable: false },
]
</script>

<template>
  <div class="counted">
    <UiCard title="Bellen en WhatsApp">
      <UiStats
        :items="clickTiles"
        label="Klikken op bellen en WhatsApp"
      />
      <p v-if="clicks.since === null">
        Nog geen klik geteld.
      </p>
      <details v-else>
        <summary>Klikken als tabel, sinds {{ clicks.since }}</summary>
        <UiTable
          :columns="clickColumns"
          :rows="clickRows"
          :row-key="(row) => row.name"
          caption="Klikken op bellen en WhatsApp per periode"
        />
      </details>
      <p class="counted-note">
        Dit zijn klikken op het telefoonnummer en op WhatsApp, geen gevoerde gesprekken. Wie het nummer overtypt, telt niet mee. Meer keren klikken in hetzelfde bezoek telt meestal één keer.
      </p>
    </UiCard>
    <UiCard title="Cookiemelding">
      <UiStats
        :items="cookieTiles"
        label="Keuzes bij de cookiemelding"
      />
      <p v-if="cookies.since === null">
        Nog niets geteld.
      </p>
      <details v-else>
        <summary>Keuzes als tabel, sinds {{ cookies.since }}</summary>
        <UiTable
          :columns="cookieColumns"
          :rows="cookieRows"
          :row-key="(row) => row.name"
          caption="Keuzes bij de cookiemelding per periode"
        />
      </details>
      <p class="counted-note">
        Getoond telt één keer per bezoek, voor wie nog niet gekozen heeft.
      </p>
    </UiCard>
  </div>
  <UiCard title="Hoe dit geteld wordt">
    <details>
      <summary>Uitleg</summary>
      <div class="counted-how">
        <p>
          Een bezoek is één keer binnenkomen op de website, via een link of rechtstreeks. Wie later terugkomt, telt opnieuw. Het zijn dus bezoeken en geen unieke bezoekers.
        </p>
        <p>
          De website telt zelf, zonder cookies, en bewaart alleen aantallen per dag. Van een bezoeker wordt bij de telling niets bewaard, ook geen IP-adres. Daarom telt ook mee wie cookies weigert, en wijken de aantallen af van Google Analytics.
        </p>
        <p>
          Bekende zoekrobots tellen niet mee, net als bezoek vanaf jullie eigen internetadressen<template v-if="can('website.inzien')">
            (<RouterLink to="/website/instellingen">
              Website &gt; Instellingen
            </RouterLink>)
          </template>. Of een bezoek of aanvraag via een advertentie kwam, ziet de website aan het adres waarop iemand binnenkwam.
        </p>
      </div>
    </details>
  </UiCard>
</template>

<style scoped>
.counted {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(min(100%, 420px), 1fr));
  gap: 16px;
  align-items: start;
}

.counted-note {
  color: var(--color-text-muted);
}

.counted-how {
  display: grid;
  max-width: 90ch;
  gap: 8px;
}

p {
  margin: 0;
}

summary {
  padding: 4px 0;
  cursor: pointer;
}
</style>
