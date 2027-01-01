<script setup lang="ts">
import { computed, onMounted, reactive, ref } from 'vue'
import { useRouter, type RouteLocationRaw } from 'vue-router'

import { ApiError, PASSWORD_CHANGE_REQUIRED } from '@/api/errors'
import { fetchProfile, saveProfile, type Profile } from '@/api/profile'
import MicrosoftAccount from '@/components/security/MicrosoftAccount.vue'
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
 * Mijn profiel, like the old page: a 2x2 grid of cards (personal data, preferences, password, two-step verification),
 * each with its own save button. The sign-in name (e-mail) needs the current password when it changes.
 */
const router = useRouter()
const form = reactive({ name: '', email: '', phone: '', start_page: '', mail_copy: false, current_password: '' })
const info = ref<Profile | null>(null)
/** The last saved state: each card saves only its own fields, the rest of the profile goes along unchanged. */
const savedProfile = ref<Profile | null>(null)
const original = ref('')
const loading = ref(true)
const loadError = ref<string | null>(null)
/** An administrator made or reset this account: the server refuses everything until there is an own password. */
const passwordRequired = ref(false)
const notice = ref<string | null>(null)
const prefsNotice = ref<string | null>(null)
const saving = useSubmit()
const savingPrefs = useSubmit()
const security = useSubmit()

const emailChanged = computed(() => form.email.trim().toLowerCase() !== original.value)
const createdAt = computed(() => {
  const created = info.value?.created_at
  return created ? new Intl.DateTimeFormat('nl-NL', { dateStyle: 'long', timeZone: 'Europe/Amsterdam' }).format(new Date(created)) : ''
})
const twoFactorEnabled = computed(() => session.user?.two_factor_enabled === true)
/** Mandatory and not set up yet: the server refuses everything but the set-up (ADR 0198). */
const twoFactorMissing = computed(() => session.user?.two_factor_missing === true)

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

/** Loads the profile; without mandatory 2FA the server allows only the 2FA setup (403), so nothing is loaded then. */
async function loadProfile(): Promise<void> {
  try {
    if (twoFactorMissing.value) return
    const profile = await fetchProfile()
    applyProfile(profile)
    loadError.value = null
    passwordRequired.value = false
  } catch (error) {
    passwordRequired.value = error instanceof ApiError && error.code === PASSWORD_CHANGE_REQUIRED
    if (!passwordRequired.value) loadError.value = 'Je profiel kon niet worden geladen.'
  } finally {
    loading.value = false
  }
}
onMounted(loadProfile)

/** Takes a server profile over into the form, the saved copy and the info rows. */
function applyProfile(profile: Profile): void {
  Object.assign(form, profile, { current_password: '' })
  savedProfile.value = profile
  info.value = profile
  original.value = profile.email.toLowerCase()
}

/** Saves the "Persoonlijke gegevens" card; the preferences go along as last saved. */
async function submit(): Promise<void> {
  notice.value = null
  const base = savedProfile.value
  if (base === null) return
  const ok = await saving.run(async () => {
    const input = { name: form.name, email: form.email, phone: form.phone, start_page: base.start_page, mail_copy: base.mail_copy }
    applyProfile(await saveProfile(emailChanged.value ? { ...input, current_password: form.current_password } : input))
    await refreshSession()
  })
  if (ok) notice.value = 'Je gegevens zijn opgeslagen.'
}

/** Saves the "Voorkeuren" card; the personal data go along as last saved. */
async function submitPrefs(): Promise<void> {
  prefsNotice.value = null
  const base = savedProfile.value
  if (base === null) return
  const ok = await savingPrefs.run(async () => {
    const preferences = { start_page: form.start_page, mail_copy: form.mail_copy }
    const saved = await saveProfile({ name: base.name, email: base.email, phone: base.phone, ...preferences })
    savedProfile.value = saved
    info.value = saved
    await refreshSession()
  })
  if (ok) prefsNotice.value = 'Je voorkeuren zijn opgeslagen.'
}

/** With the first own password the server opens the rest of the app: load what it refused before. */
async function onPasswordChanged(): Promise<void> {
  if (passwordRequired.value) await loadProfile()
}

/** After a 2FA change the session must reflect it, otherwise the guard keeps the owner on the security page. */
async function onSecurityChanged(): Promise<void> {
  await security.run(async () => {
    await refreshSession()
    if (!twoFactorMissing.value) await loadProfile()
  })
}
</script>

<template>
  <div
    class="profile"
    :class="{ 'profile--first-password': passwordRequired }"
  >
    <UiPageHeader
      title="Mijn profiel"
      subtitle="Je eigen gegevens, voorkeuren en wachtwoord."
    />

    <UiAlert
      v-if="passwordRequired"
      tone="warning"
    >
      Kies eerst een eigen wachtwoord. Daarna werkt de rest van de app. Vul bij Huidig wachtwoord het wachtwoord in waarmee je net hebt ingelogd.
    </UiAlert>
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
    <UiAlert
      v-if="security.error.value"
      tone="error"
    >
      {{ security.error.value }} Herlaad de pagina om het opnieuw te proberen.
    </UiAlert>

    <div class="grid">
      <template v-if="!loading && !loadError && !passwordRequired && !twoFactorMissing">
        <form
          class="cell"
          novalidate
          @submit.prevent="submit"
        >
          <UiCard title="Persoonlijke gegevens">
            <UiFormGrid :columns="1">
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
            <dl class="info">
              <dt>Gebruikersnaam</dt>
              <dd>{{ info?.username }}</dd>
              <dt>Rol</dt>
              <dd>{{ info?.role }}</dd>
              <dt>Account sinds</dt>
              <dd>{{ createdAt }}</dd>
              <template v-if="can('beheer') && info?.version">
                <dt>Versie van de app</dt>
                <dd>{{ info.version }}</dd>
              </template>
            </dl>
            <UiAlert
              v-if="saving.error.value"
              tone="error"
            >
              {{ saving.error.value }}
            </UiAlert>
            <div class="actions">
              <UiButton
                type="submit"
                variant="primary"
                :busy="saving.busy.value"
              >
                Gegevens opslaan
              </UiButton>
              <span
                v-if="notice"
                class="muted"
                role="status"
              >{{ notice }}</span>
            </div>
          </UiCard>
        </form>

        <form
          class="cell"
          novalidate
          @submit.prevent="submitPrefs"
        >
          <UiCard title="Voorkeuren">
            <UiFormGrid :columns="1">
              <UiField
                v-slot="{ id, describedBy, invalid }"
                label="Startpagina"
                hint="Waar de app opent als je hem start of na het inloggen."
                :error="savingPrefs.fieldError('start_page')"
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
            <UiAlert
              v-if="savingPrefs.error.value"
              tone="error"
            >
              {{ savingPrefs.error.value }}
            </UiAlert>
            <div class="actions">
              <UiButton
                type="submit"
                variant="primary"
                :busy="savingPrefs.busy.value"
              >
                Voorkeuren opslaan
              </UiButton>
              <span
                v-if="prefsNotice"
                class="muted"
                role="status"
              >{{ prefsNotice }}</span>
            </div>
          </UiCard>
        </form>

      </template>
      <div
        v-if="!loading && !loadError && !twoFactorMissing"
        class="cell"
      >
        <PasswordChange @changed="onPasswordChanged" />
      </div>
      <div class="cell">
        <TwoFactorSetup
          :enabled="twoFactorEnabled"
          :required="twoFactorMissing"
          :recovery-left="info?.recovery_codes_left"
          @changed="onSecurityChanged"
        />
      </div>
      <MicrosoftAccount v-if="!loading && twoFactorEnabled && !passwordRequired" />
      <div
        v-if="!loading && !twoFactorMissing && !passwordRequired"
        class="cell wide"
      >
        <OtherSessions />
      </div>
    </div>
  </div>
</template>

<style scoped>
/* Like the old page: one centered column of 860px with a 2x2 grid; cards in a row are equally high and the buttons sit at the bottom. */
.profile {
  max-width: 860px;
  margin: 0 auto;
}
/* A notice above the cards keeps the same distance as the cards keep from each other. */
.profile > .ui-alert {
  margin-bottom: 16px;
}
/* With only the two security cards on the page there is no row of buttons to line up with: they follow the fields. */
.profile--first-password :deep(.off .actions) {
  margin-top: 0;
}
.grid {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(min(100%, 320px), 1fr));
  gap: 16px;
  align-items: stretch;
}
.cell {
  display: flex;
  min-width: 0;
}
.cell > :deep(.ui-card) {
  flex: 1;
  display: flex;
  flex-direction: column;
}
.cell > :deep(.ui-card) > div {
  flex: 1;
  display: flex;
  flex-direction: column;
  gap: 14px;
}
.cell > :deep(.ui-card) > div > * {
  margin: 0;
}
.cell > :deep(.ui-card) > div > form {
  flex: 1;
}
.cell > :deep(.ui-card) .ui-card__head {
  justify-content: flex-start;
}
.wide {
  grid-column: 1 / -1;
}
.info {
  display: grid;
  grid-template-columns: max-content 1fr;
  gap: 6px 14px;
  margin: 0;
  font-size: 14px;
}
.info dt {
  color: var(--color-text-muted);
}
.info dd {
  margin: 0;
  overflow-wrap: anywhere;
}
.check {
  display: flex;
  align-items: flex-start;
  gap: 10px;
  min-height: 24px;
}
.check input {
  flex: none;
  width: 24px;
  height: 24px;
}
.actions {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 12px;
  margin-top: auto;
}
</style>
