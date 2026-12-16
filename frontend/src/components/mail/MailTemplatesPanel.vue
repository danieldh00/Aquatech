<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'

import { ApiError } from '@/api/errors'
import { fetchMailTemplates, type MailTemplateRow } from '@/api/mail-templates'
import MailTemplateItem from '@/components/mail/MailTemplateItem.vue'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiCard from '@/components/ui/UiCard.vue'

/**
 * Beheer > Mail-opmaak > Mailteksten: every editable mail text, grouped, each collapsed until opened. A mail whose text
 * is built in code, or edited elsewhere (quotes, invoices), is not in the list.
 */

const OWN_SETTINGS = [
  { to: '/offertes/instellingen', label: 'Offerte-mail' },
  { to: '/beheer/instellingen/offerte-opvolging', label: 'Offerte-opvolging' },
  { to: '/facturen/instellingen', label: 'Factuur-mail en betalingsherinnering' },
  { to: '/meldingen/seizoensherinneringen', label: 'Seizoensherinneringen' },
]

const rows = ref<MailTemplateRow[]>([])
const loading = ref(true)
const loadError = ref<string | null>(null)

const groups = computed(() => {
  const result = new Map<string, MailTemplateRow[]>()
  for (const row of rows.value) result.set(row.group, [...(result.get(row.group) ?? []), row])
  return [...result.entries()]
})

onMounted(async () => {
  try {
    rows.value = await fetchMailTemplates()
  } catch (error) {
    loadError.value = error instanceof ApiError ? error.userMessage : 'Onbekende fout'
  } finally {
    loading.value = false
  }
})
</script>

<template>
  <UiCard title="Mailteksten">
    <p class="muted">
      Pas het onderwerp en de tekst van elke mail aan. Velden tussen accolades, zoals {klant}, vult de app zelf in. Het
      voorbeeld toont de tekst met voorbeeldgegevens in de opmaak hierboven.
    </p>
    <p
      v-if="loading"
      class="muted"
    >
      Mailteksten laden…
    </p>
    <UiAlert
      v-if="loadError"
      tone="error"
    >
      De mailteksten konden niet worden geladen: {{ loadError }}
    </UiAlert>
    <section
      v-for="[group, items] in groups"
      :key="group"
      class="group"
    >
      <h3>{{ group }}</h3>
      <MailTemplateItem
        v-for="item in items"
        :key="item.key"
        :template="item"
        @changed="rows = $event"
      />
    </section>
    <section class="group">
      <h3>Mails met een eigen instelling</h3>
      <p class="muted">Deze mailteksten stel je in op het scherm van de module zelf.</p>
      <ul class="own">
        <li
          v-for="link in OWN_SETTINGS"
          :key="link.to"
        >
          <RouterLink :to="link.to">
            {{ link.label }}
          </RouterLink>
        </li>
      </ul>
    </section>
  </UiCard>
</template>

<style scoped>
.muted {
  color: var(--color-text-muted);
}

.group {
  display: grid;
  gap: 8px;
  margin-top: 16px;
}

.own {
  margin: 0;
  padding-left: 20px;
}

h3 {
  margin: 0;
  font-size: 1rem;
}
</style>
