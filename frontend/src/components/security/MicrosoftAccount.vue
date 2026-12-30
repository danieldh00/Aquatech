<script setup lang="ts">
import { computed, nextTick, onMounted, ref, useTemplateRef } from 'vue'
import { useRoute } from 'vue-router'

import { fetchMicrosoftLink, linkMicrosoft, unlinkMicrosoft, type MicrosoftLink } from '@/api/microsoft'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiField from '@/components/ui/UiField.vue'
import UiFormGrid from '@/components/ui/UiFormGrid.vue'
import UiInput from '@/components/ui/UiInput.vue'
import { useSubmit } from '@/composables/useSubmit'

/**
 * "Microsoft-account" on Mijn profiel (ADR 0186): link or unlink the own account. Linking adds a way in without the code of
 * the app, so it asks for the password and a code first. The card stays away when the organisation does not use it.
 */
const route = useRoute()
const link = ref<MicrosoftLink | null>(null)
const open = ref(false)
const password = ref('')
const code = ref('')
const unlinked = ref(false)
/** Just back from Microsoft (MicrosoftTerugView). */
const linkedNow = ref(route.query.microsoft === 'gekoppeld')
const { busy, error, fieldError, run } = useSubmit()
const card = useTemplateRef<HTMLElement>('card')

const visible = computed(() => link.value !== null && (link.value.available || link.value.account !== null))
const since = computed(() => {
  const at = link.value?.linked_at
  return at === null || at === undefined ? '' : new Intl.DateTimeFormat('nl-NL', { dateStyle: 'long', timeZone: 'Europe/Amsterdam' }).format(new Date(at))
})

onMounted(async () => {
  try {
    link.value = await fetchMicrosoftLink()
    if (!linkedNow.value) return
    await nextTick()
    card.value?.scrollIntoView({ block: 'center' })
  } catch {
    // An extra way in: without an answer the card stays away and the rest of the profile works.
  }
})

async function submit(): Promise<void> {
  const ok = await run(async () => {
    window.location.assign(await linkMicrosoft({ password: password.value, code: code.value.replace(/\s/g, '') }))
  })
  code.value = ''
  if (ok) password.value = ''
}

async function unlink(): Promise<void> {
  linkedNow.value = false
  unlinked.value = await run(async () => {
    await unlinkMicrosoft()
    link.value = await fetchMicrosoftLink()
  })
}

function start(): void {
  unlinked.value = false
  open.value = true
}
</script>

<template>
  <div
    v-if="visible && link"
    ref="card"
    class="microsoft"
  >
    <UiCard title="Microsoft-account">
      <div class="stack">
        <UiAlert
          v-if="linkedNow && link.account !== null"
          tone="success"
        >
          Je Microsoft-account is gekoppeld. Je kunt nu inloggen met de knop "Inloggen met Microsoft".
        </UiAlert>
        <UiAlert
          v-if="unlinked"
          tone="success"
        >
          Je Microsoft-account is ontkoppeld. Je logt weer in met je wachtwoord en de code uit je app.
        </UiAlert>
        <template v-if="link.account !== null">
          <p>
            Gekoppeld aan <strong>{{ link.account === '' ? 'een Microsoft-account' : link.account }}</strong><template v-if="since">
              sinds {{ since }}
            </template>.
          </p>
          <p class="hint">
            {{ link.available
              ? 'Je wachtwoord met de code uit je app blijft ook werken, bijvoorbeeld als Microsoft niet bereikbaar is.'
              : 'Inloggen met Microsoft staat nu uit voor je organisatie. Log in met je wachtwoord en de code uit je app.' }}
          </p>
        </template>
        <p
          v-else
          class="hint"
        >
          Log voortaan in met het Microsoft-account van je werk. Vraagt Microsoft daarbij om een tweede stap, dan hoef je hier
          geen code meer in te vullen. Je account hier blijft hetzelfde.
        </p>
        <form
          v-if="open && link.account === null"
          class="stack"
          novalidate
          @submit.prevent="submit"
        >
          <UiFormGrid>
            <UiField
              v-slot="{ id, describedBy, invalid }"
              label="Je wachtwoord van deze app"
              :error="fieldError('password')"
            >
              <UiInput
                :id="id"
                v-model="password"
                type="password"
                autocomplete="current-password"
                :described-by="describedBy"
                :invalid="invalid"
              />
            </UiField>
            <UiField
              v-slot="{ id, describedBy, invalid }"
              label="Code uit je authenticator-app"
              :error="fieldError('code')"
            >
              <UiInput
                :id="id"
                v-model="code"
                inputmode="numeric"
                autocomplete="one-time-code"
                :described-by="describedBy"
                :invalid="invalid"
              />
            </UiField>
          </UiFormGrid>
          <p
            v-if="error && !fieldError('password') && !fieldError('code')"
            class="form-error"
            role="alert"
          >
            {{ error }}
          </p>
          <UiButton
            class="action"
            type="submit"
            variant="primary"
            :busy="busy"
          >
            Verder naar Microsoft
          </UiButton>
        </form>
        <template v-else>
          <p
            v-if="error"
            class="form-error"
            role="alert"
          >
            {{ error }}
          </p>
          <UiButton
            v-if="link.account === null"
            class="action"
            @click="start"
          >
            Microsoft-account koppelen
          </UiButton>
          <UiButton
            v-else
            class="action"
            :busy="busy"
            @click="unlink"
          >
            Ontkoppelen
          </UiButton>
        </template>
      </div>
    </UiCard>
  </div>
</template>

<style scoped>
.microsoft {
  grid-column: 1 / -1;
  min-width: 0;
}
.stack {
  display: flex;
  flex-direction: column;
  gap: 14px;
}
.stack > * {
  margin: 0;
}
.action {
  align-self: flex-start;
}
</style>
