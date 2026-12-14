<script setup lang="ts">
import SettingsForm, { type SettingsSection } from '@/components/settings/SettingsForm.vue'
import UiPageHeader from '@/components/ui/UiPageHeader.vue'

/**
 * Beheer > Koppelingen > AI-sleutel: the organisation's own Anthropic key (with "Sleutel testen"), the models and the
 * daily limits of the AI functions. Every organisation uses its own key, never a subscription.
 */

const sections: SettingsSection[] = [
  {
    title: 'Sleutel',
    fields: [
      { key: 'anthropicApiKey', label: 'API-sleutel van Anthropic', hint: 'De eigen sleutel van de organisatie; wordt versleuteld bewaard.' },
      { key: 'aiEnabled', label: 'AI-functies aan' },
    ],
  },
  {
    title: 'Modellen en limieten',
    fields: [
      { key: 'aiModel', label: 'Model', hint: 'Voor plan herkennen en inkoopdocumenten.' },
      { key: 'aiDailyLimit', label: 'AI-verzoeken per dag' },
      { key: 'aiHourlyPerIp', label: 'AI-verzoeken per uur per bezoeker' },
      { key: 'aiEurCentsPerUsd', label: 'Koers (eurocent per dollar)', hint: 'Voor de kosten in euro\'s.' },
      { key: 'relatedAiModel', label: 'Model voor Past bij' },
      { key: 'descriptionAiModel', label: 'Model voor omschrijvingen' },
      { key: 'descriptionBulkDailyItems', label: 'Omschrijvingen per dag (bulk)' },
      { key: 'relatedAiDailyItems', label: 'Past bij: artikelen per dag' },
      { key: 'planCorpus', label: 'Tekeningen bewaren om de herkenning te verbeteren', hint: 'Een goedgekeurd plan bewaart dan zijn tekening (versleuteld) en het eindplan, om de herkenning mee te meten.' },
    ],
  },
]
</script>

<template>
  <UiPageHeader
    title="AI-sleutel"
    subtitle="De eigen API-sleutel van Anthropic voor plan herkennen, inkoopdocumenten en omschrijvingen, met de modellen en limieten."
  />
  <SettingsForm :sections="sections" />
</template>
