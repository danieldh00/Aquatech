<script setup lang="ts">
import SettingsForm, { type SettingsSection } from '@/components/settings/SettingsForm.vue'
import UiPageHeader from '@/components/ui/UiPageHeader.vue'

/**
 * Beheer > Koppelingen > Mollie: the Mollie key and the web address customers return to after paying (Melding:
 * TAK-0328). Same settings as before (moved out of Instellingen), so stored values keep working. How customers may pay
 * stays under Beheer > Webshop > Betalen.
 */

const sections: SettingsSection[] = [
  {
    title: 'Online betalen',
    fields: [
      { key: 'mollieApiKey', label: 'API-sleutel van Mollie', hint: 'live_… of test_…; wordt versleuteld bewaard. Zonder sleutel en webadres geen online betalen.' },
      { key: 'shopPublicUrl', label: 'Webadres van de webshop', hint: 'Klanten keren na het betalen hierheen terug, bijv. https://shop.example.nl/.' },
    ],
  },
]
</script>

<template>
  <UiPageHeader
    title="Mollie"
    subtitle="Online betalen in de webshop via Mollie (iDEAL, kaart en wat je in je Mollie-account aanzet). Hoe klanten mogen betalen stel je in bij Webshop > Betalen."
  />
  <SettingsForm :sections="sections" />
</template>
