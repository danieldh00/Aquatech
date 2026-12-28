<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'

import { fetchUsers } from '@/api/team'
import SettingsForm, { type SettingsSection } from '@/components/settings/SettingsForm.vue'
import UiPageHeader from '@/components/ui/UiPageHeader.vue'
import { moduleOn } from '@/session'

/**
 * Beheer > Instellingen: general settings of the organisation. Microsoft 365 mail, the AI key and Mollie live under
 * Beheer > Koppelingen (their own screens), like the other connections.
 */

/** Active colleagues for the picker "Standaard collega voor klantnotities" (Melding: TAK-0343); empty until loaded. */
const colleagues = ref<{ value: string; label: string }[]>([])

onMounted(async () => {
  if (!moduleOn('pwa-klantnotities')) return
  try {
    const page = await fetchUsers({ status: 'actief', perPage: 100 })
    colleagues.value = page.data.map((user) => ({ value: user.id, label: user.name }))
  } catch {
    // Without the list the field stays hidden; every other setting still works.
  }
})

const allSections = computed<SettingsSection[]>(() => [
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
      { key: 'guestOrderRetentionDays', label: 'Gastbestellingen en -tekeningen zonder klantkaart (dagen)', hint: 'Verzonden of geannuleerde bestellingen en afgehandelde tekeningen van gasten worden daarna geanonimiseerd. 0 = nooit. Definitieve facturen blijven bewaard (fiscale bewaarplicht).' },
    ],
  },
  {
    title: 'Webshop: offerte aanvragen',
    fields: [
      { key: 'shopQuoteRequestMinEuro', label: 'Vanaf bedrag (euro excl. btw)', hint: 'Zakelijke klanten zien de knop Offerte aanvragen vanaf dit bedrag. Aan/uit staat bij Modules.' },
    ],
  },
  {
    title: 'Mobiele app',
    fields: [
      { key: 'pwaAttentionDays', label: 'Aandacht nodig (dagen)', hint: 'Waarschuw zoveel dagen voor het einde van de free time, en als een leverancier zoveel dagen een bestelling niet bevestigt.' },
      ...(colleagues.value.length === 0
        ? []
        : [{
            key: 'customerNoteDefaultUser',
            label: 'Standaard collega voor klantnotities',
            hint: 'Deze collega staat bij een nieuwe klantnotitie vooraf bij "Voor". Leeg = niemand.',
            options: [{ value: '', label: 'Niemand' }, ...colleagues.value],
          }]),
    ],
  },
])

/** Sections of a module (Beheer > Modules), by title: hidden while that module is off. */
const sectionModules: Record<string, string> = {
  'Webshop: offerte aanvragen': 'webshop-offerte',
  'Mobiele app': 'pwa',
}

const sections = computed(() => allSections.value.filter((section) => sectionModules[section.title] === undefined || moduleOn(sectionModules[section.title] ?? '')))
</script>

<template>
  <UiPageHeader
    title="Instellingen"
    subtitle="Algemene instellingen van de organisatie. Een wijziging geldt meteen."
  />
  <SettingsForm :sections="sections" />
</template>
