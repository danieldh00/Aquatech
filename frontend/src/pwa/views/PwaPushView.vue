<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'

import { ApiError, ApiValidationError } from '@/api/errors'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'

import { fetchPushState, savePushChoices, sendTestPush, type PushState } from '../api/push'
import { usePwaActions } from '../in-pwa'
import { disablePush, enablePush, phoneSubscribed, pushPermission, pushSupport } from '../push'

/*
 * Meldingen in the mobile app (Melding: TAK-0146): push notifications on this phone on or off, which kinds the user
 * wants, quiet hours (21:00 to 07:00) and a test notification. A kind the role or the organisation does not use is
 * left out; with the part switched off in Beheer > Modules the screen says so.
 */
const state = ref<PushState | null>(null)
const failure = ref('')
const notice = ref('')
const subscribed = ref(false)
const busy = ref(false)
const testing = ref(false)
const support = pushSupport()
const denied = ref(pushPermission() === 'denied')

const topics = computed(() => state.value?.topics.filter((topic) => topic.available) ?? [])

function messageOf(error: unknown, fallback: string): string {
  // Why the server refuses this browser, such as Edge on a pc.
  if (error instanceof ApiValidationError) return error.fieldErrors.endpoint?.[0] ?? error.userMessage
  return error instanceof ApiError ? error.userMessage : fallback
}

async function load(): Promise<void> {
  try {
    state.value = await fetchPushState()
    subscribed.value = await phoneSubscribed().catch(() => false)
    failure.value = ''
  } catch (error) {
    failure.value = messageOf(error, 'De meldingen konden niet worden geladen.')
  }
}

/** Turns notifications on this phone on (asks the permission) or off. */
async function togglePhone(): Promise<void> {
  const key = state.value?.public_key ?? null
  if (busy.value || key === null) return
  busy.value = true
  notice.value = ''
  try {
    if (subscribed.value) {
      await disablePush()
      subscribed.value = false
    } else {
      subscribed.value = await enablePush(key)
      denied.value = pushPermission() === 'denied'
      if (!subscribed.value && !denied.value) failure.value = 'Meldingen aanzetten lukte niet op deze telefoon.'
    }
    state.value = await fetchPushState()
  } catch (error) {
    failure.value = messageOf(error, 'Meldingen aanzetten lukte niet op deze telefoon.')
  }
  busy.value = false
}

async function choose(changes: { topics?: Record<string, boolean>; quiet?: boolean }): Promise<void> {
  try {
    state.value = await savePushChoices(changes)
    failure.value = ''
  } catch (error) {
    failure.value = messageOf(error, 'De keuze kon niet worden opgeslagen.')
  }
}

async function test(): Promise<void> {
  if (testing.value) return
  testing.value = true
  notice.value = ''
  failure.value = ''
  try {
    const { phones, problems } = await sendTestPush()
    if (phones > 0) notice.value = 'Proefmelding verstuurd. Hij komt binnen een minuut binnen.'
    failure.value = phones === 0 && problems.length === 0 ? 'Er is geen telefoon met meldingen aan.' : problems.join(' ')
    // A phone that is gone no longer counts.
    if (problems.length > 0) state.value = await fetchPushState()
  } catch (error) {
    failure.value = messageOf(error, 'De proefmelding kon niet worden verstuurd.')
  }
  testing.value = false
}

usePwaActions(() => (state.value?.on === true && support === 'ok' && !denied.value
  ? [{ label: subscribed.value ? 'Uitzetten op deze telefoon' : 'Meldingen aanzetten', primary: !subscribed.value, disabled: busy.value, run: () => void togglePhone() }]
  : []))

onMounted(load)
</script>

<template>
  <div class="pwa-page">
    <h1 class="pwa-title">
      Meldingen
    </h1>
    <UiAlert
      v-if="failure"
      tone="error"
    >
      {{ failure }}
    </UiAlert>
    <UiAlert
      v-if="notice"
      tone="success"
    >
      {{ notice }}
    </UiAlert>
    <p
      v-if="state === null && !failure"
      aria-busy="true"
    >
      Laden…
    </p>
    <UiAlert
      v-else-if="state !== null && !state.on"
      tone="warning"
    >
      Pushmeldingen staan uit voor de organisatie (Beheer > Modules).
    </UiAlert>
    <template v-else-if="state !== null">
      <UiCard title="Deze telefoon">
        <p v-if="support === 'needs-home-screen'">
          Op een iPhone werken meldingen alleen als de app op je beginscherm staat. Zet de app eerst op je beginscherm en
          open hem daarvandaan.
        </p>
        <p v-else-if="support === 'unsupported'">
          Deze browser kan geen pushmeldingen ontvangen.
        </p>
        <p v-else-if="denied">
          Meldingen zijn geblokkeerd voor deze app. Zet ze aan in de instellingen van je telefoon (Meldingen) en open de
          app opnieuw.
        </p>
        <p v-else-if="subscribed">
          Meldingen staan aan op deze telefoon.
        </p>
        <p v-else>
          Meldingen staan uit op deze telefoon.
        </p>
        <p class="pwa-muted">
          {{ state.devices === 1 ? '1 telefoon' : `${state.devices} telefoons` }} met meldingen aan.
        </p>
        <UiButton
          v-if="state.devices > 0"
          :busy="testing"
          @click="test"
        >
          Proefmelding sturen
        </UiButton>
      </UiCard>

      <UiCard title="Waarvoor">
        <p
          v-if="topics.length === 0"
          class="pwa-muted"
        >
          Er zijn geen meldingen voor jouw rol.
        </p>
        <ul
          v-else
          class="pwa-checks"
        >
          <li
            v-for="topic in topics"
            :key="topic.key"
          >
            <label>
              <input
                type="checkbox"
                :checked="topic.on"
                @change="choose({ topics: { [topic.key]: !topic.on } })"
              >
              <span>{{ topic.label }}</span>
            </label>
          </li>
        </ul>
      </UiCard>

      <UiCard title="Stille uren">
        <label class="pwa-check">
          <input
            type="checkbox"
            :checked="state.quiet"
            @change="choose({ quiet: !state.quiet })"
          >
          <span>Geen meldingen tussen 21:00 en 07:00. Wat in die tijd binnenkomt, krijg je om 07:00.</span>
        </label>
      </UiCard>
    </template>
  </div>
</template>

<style scoped>
.pwa-page {
  display: flex;
  flex-direction: column;
  gap: 16px;
}

.pwa-checks {
  display: flex;
  flex-direction: column;
  gap: 12px;
  margin: 0;
  padding: 0;
  list-style: none;
}

.pwa-checks label,
.pwa-check {
  display: flex;
  gap: 12px;
  align-items: flex-start;
  min-height: 44px;
}

.pwa-checks input,
.pwa-check input {
  flex-shrink: 0;
}

p {
  margin: 0 0 8px;
}
</style>
