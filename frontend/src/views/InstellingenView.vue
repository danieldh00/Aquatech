<script setup lang="ts">
import SettingsForm, { type SettingsSection } from '@/components/settings/SettingsForm.vue'
import UiPageHeader from '@/components/ui/UiPageHeader.vue'

/**
 * Beheer > Instellingen: general settings of the organisation. Microsoft 365 mail and the AI key live under
 * Beheer > Koppelingen (their own screens), like the other connections.
 */

const sections: SettingsSection[] = [
  {
    title: 'Algemeen',
    fields: [
      { key: 'appPublicUrl', label: 'Openbaar adres van de app', hint: 'Basis voor klantlinks in mails en de AI-koppeling, bijv. https://hub.example.nl/app/.' },
      { key: 'debugMode', label: 'Foutopsporing', hint: 'Beheerders zien bij een fout de details in plaats van een algemene melding.' },
    ],
  },
  {
    title: 'Bewaartermijnen',
    fields: [
      { key: 'auditRetentionDays', label: 'Auditlog (dagen)' },
      { key: 'logRetentionDays', label: 'Applicatielogboek (dagen)' },
      { key: 'logErrorRetentionDays', label: 'Foutregels (dagen)', hint: 'Mislukte achtergrondtaken en opgeloste meldingen van de bewaking.' },
      { key: 'ipRetentionDays', label: 'IP-adressen (dagen)' },
    ],
  },
  {
    title: 'Webshop: online betalen',
    fields: [
      { key: 'shopPublicUrl', label: 'Webadres van de webshop', hint: 'Klanten keren na het betalen hierheen terug, bijv. https://shop.example.nl/.' },
      { key: 'mollieApiKey', label: 'API-sleutel van Mollie', hint: 'live_… of test_…; wordt versleuteld bewaard. Zonder sleutel en webadres geen online betalen.' },
    ],
  },
  {
    title: 'Webshop: offerte aanvragen',
    fields: [
      { key: 'shopQuoteRequestMinEuro', label: 'Vanaf bedrag (euro excl. btw)', hint: 'Zakelijke klanten zien de knop Offerte aanvragen vanaf dit bedrag. Aan/uit staat bij Modules.' },
    ],
  },
]
</script>

<template>
  <UiPageHeader
    title="Instellingen"
    subtitle="Algemene instellingen van de organisatie. Een wijziging geldt meteen."
  />
  <SettingsForm :sections="sections" />
</template>
