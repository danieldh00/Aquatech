<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'

import { fetchMicrosoftLogin, type MicrosoftLoginStatus } from '@/api/settings'
import MicrosoftSetup from '@/components/settings/MicrosoftSetup.vue'
import SettingsForm, { type SettingsSection } from '@/components/settings/SettingsForm.vue'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiPageHeader from '@/components/ui/UiPageHeader.vue'

/**
 * Beheer > Koppelingen > Microsoft (inloggen) (ADR 0182): lets colleagues sign in with the Microsoft account of the own
 * organisation. It has its own app registration, apart from the one for mail, so neither can do what the other may.
 */
const sections: SettingsSection[] = [
  {
    title: 'Tweede stap',
    fields: [
      {
        key: 'microsoftLoginTrustMfa',
        label: 'Tweede stap overlaten aan Microsoft',
        hint: 'Wie met Microsoft inlogt, hoeft hier nooit een code in te vullen, ook niet als Microsoft geen tweede stap meldt. Zet dit alleen aan als Microsoft voor al je accounts een tweede stap (MFA) verplicht. Anders is een Microsoft-wachtwoord genoeg om hier binnen te komen.',
      },
    ],
  },
  {
    title: 'Handmatig (eigen app-registratie)',
    fields: [
      { key: 'microsoftLoginTenantId', label: 'Tenant-id', hint: 'Directory (tenant) ID van Microsoft Entra. Alleen accounts van deze organisatie kunnen inloggen.' },
      { key: 'microsoftLoginClientId', label: 'Client-id', hint: 'Application (client) ID van de app-registratie.' },
      { key: 'microsoftLoginSecret', label: 'Clientgeheim', hint: 'Wordt versleuteld bewaard. Zonder tenant-id, client-id en geheim staat inloggen met Microsoft uit.' },
      { key: 'microsoftLoginSecretUntil', label: 'Geheim geldig tot', date: true, hint: 'De einddatum die Microsoft Entra bij het geheim toont. Bewaking waarschuwt een maand van tevoren. Bij automatisch inrichten wordt deze ingevuld.' },
    ],
  },
]

const status = ref<MicrosoftLoginStatus | null>(null)
/** Bumped after the automatic setup so the manual form reloads the new values. */
const formKey = ref(0)

/** On or off, and until when the secret works; a warning in the last month and when the day is unknown. */
const state = computed<{ tone: 'info' | 'success' | 'warning'; text: string } | null>(() => {
  if (status.value === null) return null
  if (!status.value.configured) return { tone: 'info', text: 'Inloggen met Microsoft staat uit: richt hieronder de koppeling in.' }
  const until = status.value.secret_until
  if (until === null) return { tone: 'warning', text: 'Inloggen met Microsoft staat aan. Tot wanneer het clientgeheim geldig is, is niet bekend. Vul de einddatum in, dan waarschuwt Bewaking op tijd.' }
  const day = new Date(`${until}T12:00:00`)
  const text = `Inloggen met Microsoft staat aan. Het clientgeheim is geldig tot ${day.toLocaleDateString('nl-NL', { dateStyle: 'long' })}.`
  return day.getTime() - Date.now() > 30 * 86_400_000 ? { tone: 'success', text } : { tone: 'warning', text: `${text} Richt de koppeling op tijd opnieuw in: daarna werkt alleen het wachtwoord met de code nog.` }
})

async function load(): Promise<void> {
  try {
    status.value = await fetchMicrosoftLogin()
  } catch {
    status.value = null
  }
}

function onSetUp(): void {
  formKey.value += 1
  void load()
}

onMounted(load)
</script>

<template>
  <UiPageHeader
    title="Microsoft (inloggen)"
    subtitle="Collega's loggen in met hun werkaccount van Microsoft. De tweede stap doen ze dan alleen daar."
  />

  <div class="stack">
    <UiAlert
      v-if="state"
      :tone="state.tone"
    >
      {{ state.text }}
    </UiAlert>

    <MicrosoftSetup
      path="/api/admin/microsoft-login/setup"
      next="Koppel nu je eigen account in Mijn profiel."
      @done="onSetUp"
    >
      <p class="muted">
        Log in met een Microsoft-beheerdersaccount (Globale beheerder). De app maakt dan zelf de app-registratie
        "AquaTech Hub inloggen" en een clientgeheim aan en slaat ze versleuteld op. Die registratie kan alleen inloggen: ze
        geeft geen toegang tot mail of bestanden. Je inlog wordt alleen hiervoor gebruikt en niet bewaard.
      </p>
    </MicrosoftSetup>

    <SettingsForm
      :key="formKey"
      :sections="sections"
      @saved="load"
    />

    <UiCard title="Zo werkt het">
      <div class="stack">
        <p>
          Iedereen koppelt zelf zijn account in Mijn profiel. Het account in deze app blijft hetzelfde, met dezelfde rol en
          rechten. Wie niet gekoppeld is, logt in zoals altijd.
        </p>
        <p>
          Meldt Microsoft dat er een tweede stap was, dan slaat de app de eigen code over. Meldt Microsoft dat niet, dan vraagt
          de app de code alsnog, tenzij je de tweede stap hierboven aan Microsoft overlaat. Wachtwoord met code blijft altijd werken als Microsoft niet bereikbaar is.
        </p>
        <template v-if="status">
          <p>Omleidings-URI (type Web) voor een eigen app-registratie:</p>
          <p><code>{{ status.redirect_uri }}</code></p>
          <p class="muted">
            Voeg bij Tokenconfiguratie voor het id-token de optionele claims <code>amr</code> en <code>acct</code> toe. Zonder
            <code>amr</code> weet de app niet dat er een tweede stap was.
          </p>
        </template>
      </div>
    </UiCard>
  </div>
</template>

<style scoped>
.stack {
  display: grid;
  gap: 16px;
}

.stack p {
  margin: 0;
}

.muted {
  color: var(--color-text-muted);
}

code {
  overflow-wrap: anywhere;
}
</style>
