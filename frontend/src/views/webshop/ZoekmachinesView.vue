<script setup lang="ts">
import { onMounted, ref } from 'vue'

import { ApiError } from '@/api/errors'
import { fetchSeo, saveSeo } from '@/api/webshop-settings'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiHelp from '@/components/ui/UiHelp.vue'
import UiPageHeader from '@/components/ui/UiPageHeader.vue'
import { useSubmit } from '@/composables/useSubmit'

import KeywordListsCard from './KeywordListsCard.vue'
import { can } from '@/session'
import UiEditArea from '@/components/ui/UiEditArea.vue'

/**
 * Beheer > Webshop > Zoekmachines (ADR 0123): the switch that opens the shop for search engines. As long as it is off,
 * every page has noindex, robots.txt blocks everything and there is no sitemap or product feed. Off until go-live.
 */

const indexing = ref<boolean | null>(null)
const saved = ref(false)
const loadError = ref<string | null>(null)
const notice = ref<string | null>(null)
const saving = useSubmit()

onMounted(async () => {
  try {
    indexing.value = await fetchSeo()
    saved.value = indexing.value
  } catch (error) {
    loadError.value = error instanceof ApiError ? error.userMessage : 'Onbekende fout'
  }
})

function setIndexing(event: Event): void {
  indexing.value = (event.target as HTMLInputElement).checked
}

async function submit(): Promise<void> {
  if (indexing.value === null) return
  notice.value = null
  const wanted = indexing.value
  const ok = await saving.run(async () => {
    saved.value = await saveSeo(wanted)
    indexing.value = saved.value
  })
  if (ok) notice.value = saved.value ? 'De webshop is vrijgegeven voor zoekmachines.' : 'De webshop is gesloten voor zoekmachines.'
}
</script>

<template>
  <UiPageHeader
    title="Zoekmachines"
    subtitle="Of zoekmachines en AI-diensten de webshop mogen opnemen."
  />

  <div class="stack">
    <UiAlert
      v-if="loadError"
      tone="error"
    >
      De instelling kon niet worden geladen: {{ loadError }}
    </UiAlert>
    <p v-else-if="indexing === null">
      Laden…
    </p>
    <UiAlert
      v-if="notice"
      tone="success"
    >
      {{ notice }}
    </UiAlert>
    <UiAlert
      v-if="saving.error.value"
      tone="error"
    >
      {{ saving.error.value }}
    </UiAlert>

    <UiEditArea v-if="indexing !== null" right="webshop.bewerken" note>
    <form
      class="stack"
      novalidate
      @submit.prevent="submit"
    >
      <UiCard title="Zoekmachines">
        <UiHelp
          id="indexing-hint"
          text="Zolang dit uit staat, is de webshop onzichtbaar voor Google en andere zoekmachines: elke pagina krijgt noindex, robots.txt blokkeert alles en sitemap en productfeed bestaan niet. Zet dit pas aan als de webshop live gaat. Het webadres van de webshop (bij Betalen) moet dan ingevuld zijn; daarmee worden de canonical-links, de sitemap en de gestructureerde gegevens (prijs, voorraad, merk, EAN) gemaakt. De titel en omschrijving voor zoekmachines stel je per artikel, categorie en pagina in."
        >
          <label class="toggle">
            <input
              type="checkbox"
              name="indexing"
              aria-describedby="indexing-hint"
              :checked="indexing"
              @change="setIndexing"
            >
            <span class="toggle-label">Zoekmachines mogen de webshop opnemen</span>
          </label>
        </UiHelp>
        <UiAlert
          v-if="indexing && !saved"
          tone="warning"
        >
          Na opslaan mogen zoekmachines de webshop opnemen. Doe dit alleen bij de livegang.
        </UiAlert>
      </UiCard>
      <div class="actions">
        <UiButton
          type="submit"
          variant="primary"
          :busy="saving.busy.value"
        >
          Opslaan
        </UiButton>
      </div>
    </form>
    </UiEditArea>
    <p
      v-if="can('instellingen.inzien')"
      class="muted"
    >
      De ID’s van Google Analytics, Clarity, Google Ads en Tag Manager staan bij <RouterLink :to="{ name: 'measurement' }">Beheer > Koppelingen > Google en meten</RouterLink>.
    </p>
    <UiEditArea v-if="can('artikelen.inzien')" right="artikelen.bewerken">
    <KeywordListsCard />
    </UiEditArea>
  </div>
</template>

<style scoped>
.stack {
  display: grid;
  gap: 16px;
}

.muted {
  color: var(--color-text-muted);
}

.actions {
  display: flex;
  justify-content: flex-start;
}

.toggle {
  display: flex;
  gap: 10px;
  align-items: center;
  min-height: var(--target-min);
  cursor: pointer;
}

/* 24px: minimum target size (WCAG 2.5.8), checked by the e2e layout test. */
.toggle input {
  flex: none;
  width: 24px;
  height: 24px;
  margin: 0;
  accent-color: var(--color-accent);
}

.toggle-label {
  font-weight: 500;
}
</style>
