<script setup lang="ts">
import { onMounted, ref } from 'vue'

import { ApiError } from '@/api/errors'
import { fetchSiteSettings, type SettingPart, type SiteSettings } from '@/api/website-settings'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiEditArea from '@/components/ui/UiEditArea.vue'
import UnsavedChangesDialog from '@/components/ui/UnsavedChangesDialog.vue'
import { provideUnsavedGuard } from '@/composables/useUnsavedChanges'

import ConnectionParts from './ConnectionParts.vue'
import SettingsPart from './SettingsPart.vue'
import TurnstilePart from './TurnstilePart.vue'

/** The settings of the website: the contact form, the company in the footer, measuring, the protection against spam, and the connections that give figures. */
const PARTS: { part: SettingPart, title: string, text: string }[] = [
  { part: 'contact', title: 'Contactformulier', text: 'Wie een aanvraag per mail krijgt en wat de bezoeker terugkrijgt. Elke aanvraag staat ook bij Aanvragen.' },
  { part: 'company', title: 'Footer en bedrijfsgegevens', text: 'Staat op elke pagina. De diensten en locaties in de footer volgen vanzelf uit Diensten en Pagina\'s. De teksten van de contactpagina wijzig je bij Pagina\'s.' },
  { part: 'measuring', title: 'Statistieken', text: 'Meet het bezoek. Werkt alleen op aquatechservice.nl en niet op een testadres.' },
  { part: 'area', title: 'Werkgebied', text: 'Zoekopdrachten over plaatsen waar je niet werkt, tellen niet mee bij Websitecijfers > Google. Op de website zelf verandert er niets.' },
]

const settings = ref<SiteSettings | null>(null)
const error = ref<string | null>(null)
const guard = provideUnsavedGuard()

async function load(): Promise<void> {
  error.value = null
  try {
    settings.value = await fetchSiteSettings()
  } catch (problem) {
    error.value = problem instanceof ApiError ? problem.userMessage : 'Onbekende fout'
  }
}

onMounted(load)
</script>

<template>
  <UiAlert
    v-if="error"
    tone="error"
  >
    {{ error }}
    <UiButton @click="load">
      Opnieuw proberen
    </UiButton>
  </UiAlert>
  <p
    v-else-if="settings === null"
    aria-busy="true"
  >
    Laden…
  </p>
  <UiEditArea
    v-else
    right="website.bewerken"
    note
  >
    <div class="site-settings">
      <UiAlert
        v-if="!settings.can_mail"
        tone="warning"
      >
        De Hub kan nog niet mailen. Aanvragen komen wel binnen bij Aanvragen, maar worden niet gemaild. Koppel de mail bij Beheer &gt; Koppelingen.
      </UiAlert>
      <SettingsPart
        v-for="{ part, title, text } in PARTS"
        :key="part"
        :part="part"
        :title="title"
        :text="text"
        :start="settings[part]"
      />
      <TurnstilePart :start="settings.turnstile" />
      <ConnectionParts />
    </div>
  </UiEditArea>
  <UnsavedChangesDialog
    :labels="guard.asking.value"
    @stay="guard.stay"
    @leave="guard.leave"
  />
</template>

<style scoped>
.site-settings {
  display: grid;
  min-width: 0;
  margin-top: 16px;
  grid-template-columns: minmax(0, 1fr);
  gap: 16px;
}
</style>
