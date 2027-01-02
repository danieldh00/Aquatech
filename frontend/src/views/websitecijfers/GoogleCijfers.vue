<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'

import { ApiError } from '@/api/errors'
import { fetchGoogleFigures, type GoogleFigures } from '@/api/website-figures'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiStats from '@/components/ui/UiStats.vue'

import { chances, compared, number, opensWebsite, percent, position } from './figures'
import GevondenTabel from './GevondenTabel.vue'
import IndexKaart from './IndexKaart.vue'

/** What Google Search Console says about aquatechservice.nl. */
const SETTINGS = '/website/instellingen'

const data = ref<GoogleFigures | null>(null)
const loadError = ref<string | null>(null)

const report = computed(() => data.value?.report ?? null)
/** Nobody saw the site in eight weeks: for this site that means that Google has not filled the property yet. */
const empty = computed(() => report.value?.now.impressions === 0 && report.value.before.impressions === 0)
const promising = computed(() => chances(report.value?.queries ?? []))
const tiles = computed(() => {
  if (report.value === null) return []
  const { now, before } = report.value
  return [
    { value: number(now.clicks), label: compared('Klikken', number(before.clicks)) },
    { value: number(now.impressions), label: compared('Vertoningen', number(before.impressions)) },
    { value: percent(now.clicks, now.impressions), label: compared('Klikt door', percent(before.clicks, before.impressions)) },
    { value: position(now.position), label: compared('Gemiddelde positie', position(before.position)) },
  ]
})

async function load(): Promise<void> {
  loadError.value = null
  try {
    data.value = await fetchGoogleFigures()
  } catch (error) {
    loadError.value = error instanceof ApiError ? error.userMessage : 'Onbekende fout'
  }
}

onMounted(load)
</script>

<template>
  <UiAlert
    v-if="loadError"
    tone="error"
  >
    De cijfers van Google konden niet worden geladen: {{ loadError }}
    <UiButton @click="load">
      Opnieuw proberen
    </UiButton>
  </UiAlert>
  <p
    v-else-if="data === null"
    aria-busy="true"
  >
    Cijfers ophalen bij Google…
  </p>
  <UiAlert v-else-if="data.site === ''">
    Search Console is nog niet gekoppeld.
    <RouterLink
      v-if="opensWebsite()"
      :to="SETTINGS"
    >
      Koppelen bij Website &gt; Instellingen
    </RouterLink>
  </UiAlert>
  <template v-else>
    <UiAlert
      v-if="data.error"
      tone="error"
    >
      {{ data.error }}
    </UiAlert>
    <UiAlert v-else-if="empty">
      Google geeft nog geen cijfers voor {{ data.site }}. Bij een nieuwe koppeling duurt dat volgens Google een paar dagen. Je hoeft niets te doen: ze komen hier vanzelf.
    </UiAlert>
    <template v-if="report && !empty">
      <div class="google-intro">
        <p>
          Uit Google Search Console, {{ report.from }} tot en met {{ report.until }}. Google loopt een paar dagen achter.
        </p>
        <p>
          {{ report.area ? `Werkgebied: ${report.area}. Zoekopdrachten over plaatsen daarbuiten tellen niet mee.` : 'Alle plaatsen tellen mee, ook waar je niet werkt.' }}
          <RouterLink
            v-if="opensWebsite()"
            :to="SETTINGS"
          >
            {{ report.area ? 'Werkgebied aanpassen' : 'Werkgebied instellen' }}
          </RouterLink>
        </p>
        <details v-if="report.outside.length > 0">
          <summary>{{ number(report.outside.length) }} {{ report.outside.length === 1 ? 'zoekopdracht telt' : 'zoekopdrachten tellen' }} niet mee</summary>
          <ul>
            <li
              v-for="outside in report.outside"
              :key="outside"
            >
              {{ outside }}
            </li>
          </ul>
        </details>
      </div>
      <UiStats
        :items="tiles"
        label="Zoekresultaten"
      />
      <UiCard
        v-if="promising.length > 0"
        title="Kansen"
      >
        <p class="google-note">
          Zoekopdrachten waarbij je vaak in beeld komt, maar te laag staat voor veel klikken (positie 4 tot 20). Een betere tekst op de pagina erbij kan hier het meest opleveren. De grenzen zijn een vuistregel van ons.
        </p>
        <GevondenTabel
          caption="Kansen"
          name="Zoekopdracht"
          :rows="promising"
          :pages="data.pages"
        />
      </UiCard>
      <UiCard title="Waarop ze je vinden">
        <p class="google-note">
          Zoekopdrachten van maar een paar mensen laat Google weg. De optelsom is daarom lager dan hierboven.<template v-if="opensWebsite()"> Verbeteren opent de pagina van die plaats, en bij een zoekopdracht zonder plaats een algemene pagina of dienst. Een streepje betekent dat er geen pagina bij past.</template>
        </p>
        <GevondenTabel
          caption="Zoekopdrachten"
          name="Zoekopdracht"
          :rows="report.queries"
          :pages="data.pages"
        />
      </UiCard>
      <UiCard title="Pagina's in Google">
        <GevondenTabel
          caption="Pagina's in Google"
          name="Pagina"
          :rows="report.pages"
          :pages="data.pages"
        />
      </UiCard>
    </template>
    <IndexKaart
      :pages="data.pages"
      :checked="data.checked"
      @checked="load"
    />
    <UiCard
      v-if="report"
      title="Sitemap"
    >
      <p class="google-note">
        De Hub dient de sitemap zelf in, en opnieuw als er pagina's bijkomen of verdwijnen.
      </p>
      <p v-if="report.sitemaps.length === 0">
        Nog niet ingediend. Dat gebeurt vanzelf, meestal binnen een kwartier.
      </p>
      <ul v-else>
        <li
          v-for="sitemap in report.sitemaps"
          :key="sitemap.path"
        >
          {{ sitemap.path }}:
          {{ sitemap.pending || sitemap.read === null ? 'nog niet verwerkt' : `gelezen op ${sitemap.read}, ${String(sitemap.errors)} fouten en ${String(sitemap.warnings)} waarschuwingen` }}
        </li>
      </ul>
    </UiCard>
  </template>
</template>

<style scoped>
p {
  margin: 0;
}

.google-intro {
  display: grid;
  gap: 4px;
}

.google-intro,
.google-note {
  color: var(--color-text-muted);
}

a {
  display: inline-block;
  padding: 4px 0;
}

summary {
  padding: 4px 0;
  cursor: pointer;
}

ul {
  margin: 0;
  padding-left: 18px;
  overflow-wrap: anywhere;
}
</style>
