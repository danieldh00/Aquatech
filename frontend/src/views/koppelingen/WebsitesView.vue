<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'

import { createSiteToken, fetchInquiryMail, fetchSiteToken, type InquiryMail, type InquirySite } from '@/api/inquiries'
import { momentLabel } from '@/api/klanten'
import MicrosoftSetup from '@/components/settings/MicrosoftSetup.vue'
import ApiTokenCard from '@/components/ui/ApiTokenCard.vue'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiPageHeader from '@/components/ui/UiPageHeader.vue'

/**
 * Sites that pass on what their visitors ask (Melding: TAK-0622, ADR 0191): the token of each one. And the two mailboxes
 * from which the Hub answers and in which customers answer back (Melding: TAK-0626, ADR 0193).
 */
const origin = window.location.origin
const sites: { key: InquirySite; label: string; from: string }[] = [
  { key: 'aquatechservice', label: 'Aquatechservice', from: 'Het contactformulier van aquatechservice.nl' },
  { key: 'aquatechshop', label: 'Aquatechshop', from: 'De oude webshop' },
]

const mail = ref<InquiryMail | null>(null)
/** On or off, and until when the secret works; a warning in the last month. */
const state = computed<{ tone: 'info' | 'success' | 'warning'; text: string } | null>(() => {
  if (mail.value === null) return null
  if (!mail.value.allowed) return { tone: 'info', text: 'Dit is een testomgeving. Alleen de echte Hub leest de postvakken, anders raakt mail verdeeld over twee systemen.' }
  if (!mail.value.configured) return { tone: 'info', text: 'De postvakken zijn nog niet gekoppeld: antwoorden vanuit de Hub kan nog niet.' }
  const until = mail.value.secret_until
  const day = until === null ? null : new Date(`${until}T12:00:00`)
  const text = `De postvakken zijn gekoppeld${day === null ? '' : ` tot ${day.toLocaleDateString('nl-NL', { dateStyle: 'long' })}`}.`
  return day === null || day.getTime() - Date.now() > 30 * 86_400_000 ? { tone: 'success', text } : { tone: 'warning', text: `${text} Richt de koppeling op tijd opnieuw in.` }
})

async function loadMail(): Promise<void> {
  try {
    mail.value = await fetchInquiryMail()
  } catch {
    mail.value = null
  }
}

onMounted(loadMail)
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

    <UiCard title="Postvakken">
      <div class="stack">
        <p>
          Antwoorden op aanvragen gaan uit deze postvakken. Mail van klanten komt vanzelf bij de aanvraag in de Hub en
          verhuist in het postvak naar de map Geïmporteerd.
        </p>
        <UiAlert
          v-if="state"
          :tone="state.tone"
        >
          {{ state.text }}
        </UiAlert>
        <ul v-if="mail">
          <li
            v-for="box in mail.boxes"
            :key="box.site"
          >
            {{ box.label }}: <strong>{{ box.mailbox }}</strong>
            <span v-if="mail.configured && box.read_at">, gelezen op {{ momentLabel(box.read_at) }}</span>
            <span
              v-if="mail.configured && box.error"
              class="error"
            >. {{ box.error }}</span>
          </li>
        </ul>
      </div>
    </UiCard>
    <MicrosoftSetup
      v-if="mail?.allowed"
      path="/api/admin/inquiry-mail/setup"
      next="Binnen een paar minuten staat hierboven wanneer de postvakken zijn gelezen."
      @done="loadMail"
    >
      <p>
        Log in met een Microsoft-beheerdersaccount (Globale beheerder). De Hub maakt dan zelf een clientgeheim voor de app
        "AquaTech Hub Aanvragen". Die app kan alleen bij deze twee postvakken. Je inlog wordt niet bewaard.
      </p>
    </MicrosoftSetup>
  </div>
</template>

<style scoped>
.stack p,
.stack ul {
  margin: 0;
}

.stack ul {
  padding-left: 18px;
  overflow-wrap: anywhere;
}

.error {
  color: var(--color-danger);
}
</style>
