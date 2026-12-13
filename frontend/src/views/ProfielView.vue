<script setup lang="ts">
import { computed, onMounted, reactive, ref } from 'vue'
import { useRouter, type RouteLocationRaw } from 'vue-router'

import { fetchProfile, saveProfile } from '@/api/profile'
import OtherSessions from '@/components/security/OtherSessions.vue'
import PasswordChange from '@/components/security/PasswordChange.vue'
import TwoFactorSetup from '@/components/security/TwoFactorSetup.vue'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiField from '@/components/ui/UiField.vue'
import UiFormGrid from '@/components/ui/UiFormGrid.vue'
import UiInput from '@/components/ui/UiInput.vue'
import UiPageHeader from '@/components/ui/UiPageHeader.vue'
import UiSelect from '@/components/ui/UiSelect.vue'
import { useSubmit } from '@/composables/useSubmit'
import { navigation, visibleNavigation } from '@/navigation'
import { can, refreshSession, session } from '@/session'

/**
 * Mijn profiel, like the old page: personal data, preferences, password and two-step verification. The sign-in name
 * (e-mail) needs the current password when it changes.
 */
const router = useRouter()
const form = reactive({ name: '', email: '', phone: '', start_page: '', mail_copy: false, current_password: '' })
const original = ref('')
const loading = ref(true)
const loadError = ref<string | null>(null)
const notice = ref<string | null>(null)
const saving = useSubmit()
const security = useSubmit()

const emailChanged = computed(() => form.email.trim().toLowerCase() !== original.value)
const twoFactorEnabled = computed(() => session.user?.two_factor_enabled === true)

/** Path of a menu entry; an entry without a route here (it cannot be a start page) gives ''. */
function pathOf(target: RouteLocationRaw): string {
  try {
    return router.resolve(target).path
  } catch {
    return ''
  }
}

/** "Overzicht" and every screen of the menu this user may open, with the first path segment as value. */
const startPages = computed(() => {
  const options = [{ value: '', label: 'Overzicht' }]
  for (const group of visibleNavigation(navigation, can)) {
    for (const item of group.items) {
      if (item.to === undefined) continue
      const segment = pathOf(item.to).split('/')[1] ?? ''
      if (segment !== '' && !options.some((option) => option.value === segment)) options.push({ value: segment, label: item.label })
    }
  }
  return options
})

/** Loads the profile; without confirmed 2FA the server allows only the 2FA setup (403), so nothing is loaded then. */
async function loadProfile(): Promise<void> {
  try {
    if (!twoFactorEnabled.value) return
    const profile = await fetchProfile()
    Object.assign(form, profile, { current_password: '' })
    original.value = profile.email.toLowerCase()
    loadError.value = null
  } catch {
    loadError.value = 'Je profiel kon niet worden geladen.'
  } finally {
    loading.value = false
  }
}
onMounted(loadProfile)

async function submit(): Promise<void> {
  notice.value = null
  const ok = await saving.run(async () => {
    const saved = await saveProfile({ ...form, ...(emailChanged.value ? {} : { current_password: undefined }) })
    Object.assign(form, saved, { current_password: '' })
    original.value = saved.email.toLowerCase()
    await refreshSession()
  })
  if (ok) notice.value = 'Je profiel is opgeslagen.'
}

/** After a 2FA change the session must reflect it, otherwise the guard keeps the owner on the security page. */
async function onSecurityChanged(): Promise<void> {
  await security.run(async () => {
    await refreshSession()
    if (twoFactorEnabled.value && original.value === '') {
      loading.value = true
      await loadProfile()
    }
  })
}
</script>

<template>
  <UiPageHeader
    title="Mijn profiel"
    subtitle="Je eigen gegevens, voorkeuren en beveiliging."
  />

  <div class="stack">
    <UiAlert
      v-if="loadError"
      tone="error"
    >
      {{ loadError }}
    </UiAlert>
    <p
      v-if="loading"
      class="muted"
    >
      Profiel laden…
    </p>

    <form
      v-if="!loading && !loadError && twoFactorEnabled"
      class="stack"
      novalidate
      @submit.prevent="submit"
    >
      <UiCard title="Persoonlijke gegevens">
        <UiFormGrid>
          <UiField
            v-slot="{ id, describedBy, invalid }"
            label="Naam"
            :error="saving.fieldError('name')"
          >
            <UiInput
              :id="id"
              v-model="form.name"
              autocomplete="name"
              :described-by="describedBy"
              :invalid="invalid"
            />
          </UiField>
          <UiField
            v-slot="{ id, describedBy, invalid }"
            label="E-mailadres"
            hint="Je inlognaam. Een ander adres vraagt je huidige wachtwoord."
            :error="saving.fieldError('email')"
          >
            <UiInput
              :id="id"
              v-model="form.email"
              type="email"
              autocomplete="email"
              :described-by="describedBy"
              :invalid="invalid"
            />
          </UiField>
          <UiField
            v-if="emailChanged"
            v-slot="{ id, describedBy, invalid }"
            label="Huidig wachtwoord (nodig bij een ander e-mailadres)"
            :error="saving.fieldError('current_password')"
          >
            <UiInput
              :id="id"
              v-model="form.current_password"
              type="password"
              autocomplete="current-password"
              :described-by="describedBy"
              :invalid="invalid"
            />
          </UiField>
          <UiField
            v-slot="{ id, describedBy, invalid }"
            label="Telefoonnummer"
            :error="saving.fieldError('phone')"
          >
            <UiInput
              :id="id"
              v-model="form.phone"
              type="tel"
              autocomplete="tel"
              placeholder="06 12345678"
              :described-by="describedBy"
              :invalid="invalid"
            />
          </UiField>
        </UiFormGrid>
      </UiCard>

      <UiCard title="Voorkeuren">
        <UiFormGrid>
          <UiField
            v-slot="{ id, describedBy, invalid }"
            label="Startpagina"
            hint="Waar de app opent als je hem start of na het inloggen."
            :error="saving.fieldError('start_page')"
          >
            <UiSelect
              :id="id"
              v-model="form.start_page"
              :options="startPages"
              :described-by="describedBy"
              :invalid="invalid"
            />
          </UiField>
        </UiFormGrid>
        <label class="check">
          <input
            v-model="form.mail_copy"
            type="checkbox"
          >
          Stuur mij een kopie van offertes en afspraken die ik per e-mail verstuur
        </label>
      </UiCard>

      <UiAlert
        v-if="saving.error.value"
        tone="error"
      >
        {{ saving.error.value }}
      </UiAlert>
      <UiAlert
        v-if="notice"
        tone="success"
      >
        {{ notice }}
      </UiAlert>
      <div class="actions">
        <UiButton
          type="submit"
          :disabled="saving.busy.value"
        >
          Opslaan
        </UiButton>
      </div>
    </form>

    <UiAlert
      v-if="security.error.value"
      tone="error"
    >
      {{ security.error.value }} Herlaad de pagina om het opnieuw te proberen.
    </UiAlert>
    <div class="sections">
      <PasswordChange v-if="twoFactorEnabled" />
      <TwoFactorSetup
        :enabled="twoFactorEnabled"
        @changed="onSecurityChanged"
      />
      <OtherSessions v-if="twoFactorEnabled" />
    </div>
  </div>
</template>

<style scoped>
.check {
  display: flex;
  align-items: center;
  gap: 10px;
  min-height: 24px;
  margin-top: 12px;
}
.check input {
  flex: none;
  width: 24px;
  height: 24px;
}
.actions {
  display: flex;
  gap: 12px;
}
.sections {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(min(100%, 380px), 1fr));
  gap: 20px;
  align-items: start;
}
</style>
