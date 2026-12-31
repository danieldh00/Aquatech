<script setup lang="ts">
import { createSiteToken, fetchSiteToken, type InquirySite } from '@/api/inquiries'
import ApiTokenCard from '@/components/ui/ApiTokenCard.vue'
import UiPageHeader from '@/components/ui/UiPageHeader.vue'

/** Sites that pass on what their visitors ask (Melding: TAK-0622, ADR 0191): the token of each one. */
const origin = window.location.origin
const sites: { key: InquirySite; label: string; from: string }[] = [
  { key: 'aquatechservice', label: 'Aquatechservice', from: 'Het contactformulier van aquatechservice.nl' },
  { key: 'aquatechshop', label: 'Aquatechshop', from: 'De formulieren van de oude webshop' },
]
</script>

<template>
  <UiPageHeader
    title="Websites"
    subtitle="Aanvragen van een website komen vanzelf bij Aanvragen binnen. Elke website heeft een eigen token, dat alleen een aanvraag kan toevoegen."
  />
  <div class="stack">
    <ApiTokenCard
      v-for="site in sites"
      :key="site.key"
      :title="site.label"
      empty-text="Nog geen token: aanvragen van deze website komen hier nog niet binnen."
      paste-hint="plak het in de instellingen van de website"
      :load="() => fetchSiteToken(site.key)"
      :create="() => createSiteToken(site.key)"
    >
      <p>
        {{ site.from }} stuurt aanvragen naar <code>{{ origin }}/api/site-inquiries/{{ site.key }}</code>. Is de Hub even weg, dan
        probeert de website het later opnieuw.
      </p>
    </ApiTokenCard>
  </div>
</template>
