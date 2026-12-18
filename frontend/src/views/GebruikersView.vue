<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'

import { ApiError } from '@/api/errors'
import {
  createUser,
  deleteUser,
  disableUser,
  enableUser,
  fetchUsers,
  inviteToApp,
  inviteUser,
  logoutUser,
  resetUserTwoFactor,
  updateUser,
  usersPreload,
  USERS_PER_PAGE,
  type Role,
  type TeamUser,
  type UserStatusFilter,
} from '@/api/team'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiDialog from '@/components/ui/UiDialog.vue'
import UiField from '@/components/ui/UiField.vue'
import UiFormGrid from '@/components/ui/UiFormGrid.vue'
import UiInput from '@/components/ui/UiInput.vue'
import UiPageHeader from '@/components/ui/UiPageHeader.vue'
import UiPager from '@/components/ui/UiPager.vue'
import UiPill from '@/components/ui/UiPill.vue'
import UiSelect from '@/components/ui/UiSelect.vue'
import UiTable from '@/components/ui/UiTable.vue'
import { useSubmit } from '@/composables/useSubmit'
import { moduleOn, session } from '@/session'

/**
 * Beheer > Gebruikers: the staff accounts, searched, filtered and paged on the server (ADR 0020).
 * A new account gets an invitation mail to choose a password; nobody else ever knows it.
 */

/** Wait after the last keystroke before searching, so typing a name costs one request. */
const SEARCH_DELAY_MS = 300

const users = ref<TeamUser[]>([])
const total = ref(0)
const roles = ref<Role[]>([])
const loading = ref(true)
const loadError = ref<string | null>(null)
const notice = ref<string | null>(null)

const search = ref('')
const roleFilter = ref('')
const statusFilter = ref<UserStatusFilter>('')
const page = ref(1)
const pageSize = ref(USERS_PER_PAGE)

const columns = [
  { key: 'name', label: 'Naam' },
  { key: 'email', label: 'E-mailadres' },
  { key: 'role', label: 'Rol' },
  { key: 'status', label: 'Status' },
  { key: 'actions', label: 'Acties', align: 'right' as const },
]

/** Only staff roles: customer accounts are not managed here. */
const staffRoles = computed(() => roles.value.filter((role) => role.kind === 'medewerker'))
const roleOptions = computed(() => staffRoles.value.map((role) => ({ value: role.key, label: role.name })))
const roleFilterOptions = computed(() => [{ value: '', label: 'Alle rollen' }, ...roleOptions.value])
const statusOptions = [
  { value: '', label: 'Alle statussen' },
  { value: 'actief', label: 'Actief' },
  { value: 'uitgeschakeld', label: 'Uitgeschakeld' },
]

/** Status of an account in one word, also shown by text (never by colour alone). */
function statusOf(user: TeamUser): { label: string; tone: 'success' | 'warning' | 'danger' } {
  if (user.disabled) return { label: 'Uitgeschakeld', tone: 'danger' }
  if (user.invite_pending) return { label: 'Uitnodiging open', tone: 'warning' }
  return { label: 'Actief', tone: 'success' }
}

// Only the answer of the newest request counts: an older, slower answer never overwrites a newer filter.
let requestNumber = 0

async function load(): Promise<void> {
  const current = ++requestNumber
  loading.value = true
  try {
    const result = await fetchUsers({ search: search.value, role: roleFilter.value, status: statusFilter.value, page: page.value, perPage: pageSize.value })
    if (current !== requestNumber) return
    users.value = result.data
    total.value = result.total
    loadError.value = null
  } catch (error) {
    if (current !== requestNumber) return
    loadError.value = error instanceof ApiError ? error.userMessage : 'Onbekende fout'
  } finally {
    if (current === requestNumber) loading.value = false
  }
}

let searchTimer: ReturnType<typeof setTimeout> | undefined

watch(search, () => {
  clearTimeout(searchTimer)
  searchTimer = setTimeout(() => {
    page.value = 1
    void load()
  }, SEARCH_DELAY_MS)
})
watch([roleFilter, statusFilter], () => {
  page.value = 1
  void load()
})
watch([page, pageSize], () => {
  void load()
})

onMounted(async () => {
  const current = ++requestNumber
  try {
    const [firstPage, allRoles] = await usersPreload.take()
    if (current !== requestNumber) return
    users.value = firstPage.data
    total.value = firstPage.total
    roles.value = allRoles
  } catch (error) {
    loadError.value = error instanceof ApiError ? error.userMessage : 'Onbekende fout'
  } finally {
    if (current === requestNumber) loading.value = false
  }
})
onBeforeUnmount(() => {
  clearTimeout(searchTimer)
})

/** Puts a changed account back in the list without a new request. */
function replaceUser(changed: TeamUser): void {
  users.value = users.value.map((user) => (user.id === changed.id ? changed : user))
}

// New account.
const newOpen = ref(false)
const newForm = ref({ name: '', email: '', phone: '', role: '' })
const creating = useSubmit()

function openNew(): void {
  newForm.value = { name: '', email: '', phone: '', role: staffRoles.value[0]?.key ?? '' }
  creating.error.value = null
  creating.fieldErrors.value = {}
  newOpen.value = true
}

async function submitNew(): Promise<void> {
  const form = newForm.value
  const ok = await creating.run(() => createUser({ name: form.name, email: form.email, phone: form.phone.trim() === '' ? null : form.phone, role: form.role }))
  if (!ok) return
  newOpen.value = false
  notice.value = `Uitnodiging verstuurd naar ${form.email.trim()}.`
  await load()
}

// Editing an account.
const editing = ref<TeamUser | null>(null)
const editOpen = ref(false)
const editForm = ref({ name: '', phone: '', role: '' })
const saving = useSubmit()
const editNotice = ref<string | null>(null)
/** An action that loses something waits for a second click: disabling, or removing the 2FA. */
const confirming = ref<'disable' | 'two-factor' | 'logout' | 'delete' | null>(null)
/** The own password that confirms deleting an account. */
const deletePassword = ref('')

const isSelf = computed(() => editing.value !== null && editing.value.id === session.user?.id)
const editGeneralError = computed(() => {
  const field = saving.fieldError('user')
  if (field !== undefined) return field
  const shownAtField = ['name', 'phone', 'role'].some((name) => saving.fieldError(name) !== undefined)
  return shownAtField ? null : saving.error.value
})

function openEdit(user: TeamUser): void {
  editing.value = user
  editForm.value = { name: user.name, phone: user.phone ?? '', role: user.role?.key ?? '' }
  saving.error.value = null
  saving.fieldErrors.value = {}
  editNotice.value = null
  confirming.value = null
  deletePassword.value = ''
  editOpen.value = true
}

/** Runs an action on the open account and shows the changed account in the dialog and the list. */
async function act(action: (id: string) => Promise<TeamUser>, message: string): Promise<void> {
  const user = editing.value
  if (user === null) return
  const result: { changed: TeamUser | null } = { changed: null }
  const ok = await saving.run(async () => {
    result.changed = await action(user.id)
  })
  confirming.value = null
  if (!ok || result.changed === null) return
  editing.value = result.changed
  replaceUser(result.changed)
  editNotice.value = message
}

async function submitEdit(): Promise<void> {
  const form = editForm.value
  const user = editing.value
  if (user === null) return
  const result: { changed: TeamUser | null } = { changed: null }
  const ok = await saving.run(async () => {
    result.changed = await updateUser(user.id, { name: form.name, phone: form.phone.trim() === '' ? null : form.phone, role: form.role })
  })
  if (!ok || result.changed === null) return
  replaceUser(result.changed)
  editOpen.value = false
  notice.value = `De gegevens van ${result.changed.name} zijn opgeslagen.`
}

/** Mails the address of the mobile app with the install steps (only when the module Mobiele app is on). */
async function sendAppInvite(): Promise<void> {
  const user = editing.value
  if (user === null) return
  const result = { message: '' }
  const ok = await saving.run(async () => {
    result.message = await inviteToApp(user.id)
  })
  if (ok) editNotice.value = result.message
}

async function sendInvite(): Promise<void> {
  const user = editing.value
  if (user === null) return
  const result = { message: '' }
  const ok = await saving.run(async () => {
    result.message = await inviteUser(user.id)
  })
  if (ok) editNotice.value = result.message
}

function onDisable(): void {
  if (confirming.value !== 'disable') {
    confirming.value = 'disable'
    return
  }
  void act(disableUser, 'Het account is uitgeschakeld. Openstaande sessies zijn beëindigd.')
}

function onLogout(): void {
  const user = editing.value
  if (user === null) return
  void (async () => {
    const result = { ended: 0 }
    const ok = await saving.run(async () => {
      result.ended = await logoutUser(user.id)
    })
    if (ok) editNotice.value = `${user.name} is overal uitgelogd (${String(result.ended)} sessies beëindigd).`
  })()
}

async function onDelete(): Promise<void> {
  const user = editing.value
  if (user === null) return
  if (confirming.value !== 'delete') {
    confirming.value = 'delete'
    return
  }
  const ok = await saving.run(() => deleteUser(user.id, deletePassword.value))
  deletePassword.value = ''
  if (!ok) return
  editOpen.value = false
  notice.value = `Het account van ${user.name} is verwijderd.`
  await load()
}

function onResetTwoFactor(): void {
  if (confirming.value !== 'two-factor') {
    confirming.value = 'two-factor'
    return
  }
  void act(resetUserTwoFactor, 'De tweestapsverificatie is uitgezet. De gebruiker stelt die opnieuw in bij de volgende keer inloggen.')
}
</script>

<template>
  <UiPageHeader
    title="Gebruikers"
    subtitle="Medewerkers met een account. Klanten staan bij Klanten."
  >
    <template #actions>
      <UiButton
        variant="primary"
        @click="openNew"
      >
        Nieuwe medewerker
      </UiButton>
    </template>
  </UiPageHeader>

  <div class="stack">
    <UiAlert
      v-if="notice"
      tone="success"
    >
      {{ notice }}
    </UiAlert>
    <UiAlert
      v-if="loadError"
      tone="error"
    >
      De gebruikers konden niet worden geladen: {{ loadError }}
    </UiAlert>

    <UiCard>
      <UiFormGrid :columns="3">
        <UiField
          v-slot="{ id, describedBy }"
          label="Zoeken"
        >
          <UiInput
            :id="id"
            v-model="search"
            type="search"
            :described-by="describedBy"
            placeholder="Zoek op naam of e-mailadres"
            autocomplete="off"
          />
        </UiField>
        <UiField
          v-slot="{ id, describedBy }"
          label="Rol"
        >
          <UiSelect
            :id="id"
            v-model="roleFilter"
            :described-by="describedBy"
            :options="roleFilterOptions"
          />
        </UiField>
        <UiField
          v-slot="{ id, describedBy }"
          label="Status"
        >
          <UiSelect
            :id="id"
            :model-value="statusFilter"
            :described-by="describedBy"
            :options="statusOptions"
            @update:model-value="statusFilter = $event as UserStatusFilter"
          />
        </UiField>
      </UiFormGrid>

      <div
        class="list"
        :aria-busy="loading ? 'true' : 'false'"
      >
        <UiTable
          :columns="columns"
          :rows="users"
          :row-key="(user) => user.id"
          caption="Gebruikers"
          :empty="loading ? 'Gebruikers laden…' : 'Geen gebruikers gevonden.'"
        >
          <template #cell-role="{ row }">
            {{ row.role?.name ?? 'Geen rol' }}
          </template>
          <template #cell-status="{ row }">
            <UiPill :tone="statusOf(row).tone">
              {{ statusOf(row).label }}
            </UiPill>
          </template>
          <template #cell-actions="{ row }">
            <UiButton
              variant="ghost"
              :aria-label="`${row.name} bewerken`"
              @click="openEdit(row)"
            >
              Bewerken
            </UiButton>
          </template>
        </UiTable>
        <UiPager
          v-model:page="page"
          v-model:page-size="pageSize"
          :total="total"
        />
      </div>
    </UiCard>
  </div>

  <UiDialog
    v-model:open="newOpen"
    title="Nieuwe medewerker"
  >
    <form
      id="new-user-form"
      novalidate
      @submit.prevent="submitNew"
    >
      <UiFormGrid>
        <UiField
          v-slot="{ id, describedBy, invalid }"
          label="Naam"
          required
          :error="creating.fieldError('name')"
        >
          <UiInput
            :id="id"
            v-model="newForm.name"
            :described-by="describedBy"
            :invalid="invalid"
            autocomplete="off"
          />
        </UiField>
        <UiField
          v-slot="{ id, describedBy, invalid }"
          label="E-mailadres"
          required
          hint="Hiermee logt de medewerker in."
          :error="creating.fieldError('email')"
        >
          <UiInput
            :id="id"
            v-model="newForm.email"
            type="email"
            :described-by="describedBy"
            :invalid="invalid"
            autocomplete="off"
          />
        </UiField>
        <UiField
          v-slot="{ id, describedBy, invalid }"
          label="Telefoon"
          :error="creating.fieldError('phone')"
        >
          <UiInput
            :id="id"
            v-model="newForm.phone"
            type="tel"
            inputmode="tel"
            :described-by="describedBy"
            :invalid="invalid"
            autocomplete="off"
          />
        </UiField>
        <UiField
          v-slot="{ id, describedBy, invalid }"
          label="Rol"
          required
          :error="creating.fieldError('role')"
        >
          <UiSelect
            :id="id"
            v-model="newForm.role"
            :described-by="describedBy"
            :invalid="invalid"
            :options="roleOptions"
          />
        </UiField>
        <p class="hint full">
          De medewerker krijgt een e-mail met een link om zelf een wachtwoord in te stellen.
        </p>
        <UiAlert
          v-if="creating.error.value && !['name', 'email', 'phone', 'role'].some((name) => creating.fieldError(name))"
          class="full"
          tone="error"
        >
          {{ creating.error.value }}
        </UiAlert>
      </UiFormGrid>
    </form>
    <template #actions>
      <UiButton @click="newOpen = false">
        Annuleren
      </UiButton>
      <UiButton
        variant="primary"
        type="submit"
        form="new-user-form"
        :busy="creating.busy.value"
      >
        Uitnodigen
      </UiButton>
    </template>
  </UiDialog>

  <UiDialog
    v-model:open="editOpen"
    :title="editing ? `${editing.name} bewerken` : 'Gebruiker bewerken'"
  >
    <form
      v-if="editing"
      id="edit-user-form"
      novalidate
      @submit.prevent="submitEdit"
    >
      <UiFormGrid>
        <p class="full email">
          <span class="muted">E-mailadres:</span> {{ editing.email }}
        </p>
        <UiField
          v-slot="{ id, describedBy, invalid }"
          label="Naam"
          required
          :error="saving.fieldError('name')"
        >
          <UiInput
            :id="id"
            v-model="editForm.name"
            :described-by="describedBy"
            :invalid="invalid"
            autocomplete="off"
          />
        </UiField>
        <UiField
          v-slot="{ id, describedBy, invalid }"
          label="Telefoon"
          :error="saving.fieldError('phone')"
        >
          <UiInput
            :id="id"
            v-model="editForm.phone"
            type="tel"
            inputmode="tel"
            :described-by="describedBy"
            :invalid="invalid"
            autocomplete="off"
          />
        </UiField>
        <UiField
          v-slot="{ id, describedBy, invalid }"
          class="full"
          label="Rol"
          required
          :error="saving.fieldError('role')"
        >
          <UiSelect
            :id="id"
            v-model="editForm.role"
            :described-by="describedBy"
            :invalid="invalid"
            :options="roleOptions"
          />
        </UiField>
        <UiAlert
          v-if="editNotice"
          class="full"
          tone="success"
        >
          {{ editNotice }}
        </UiAlert>
        <UiAlert
          v-if="editGeneralError"
          class="full"
          tone="error"
        >
          {{ editGeneralError }}
        </UiAlert>
      </UiFormGrid>

      <section
        class="account-actions"
        aria-label="Account"
      >
        <UiAlert
          v-if="confirming === 'disable'"
          tone="warning"
        >
          {{ editing.name }} kan dan niet meer inloggen en alle open sessies worden beëindigd. Klik nogmaals om te bevestigen.
        </UiAlert>
        <UiAlert
          v-if="confirming === 'two-factor'"
          tone="warning"
        >
          De gekoppelde authenticator-app en herstelcodes vervallen; {{ editing.name }} moet de tweestapsverificatie opnieuw instellen. Klik nogmaals om te bevestigen.
        </UiAlert>
        <template v-if="confirming === 'delete'">
          <UiAlert tone="warning">
            Het account van {{ editing.name }} verdwijnt definitief. Offertes, werkorders en plannen blijven bestaan, zonder eigenaar. Typ je eigen wachtwoord en klik nogmaals om te bevestigen.
          </UiAlert>
          <UiField
            v-slot="{ id, describedBy, invalid }"
            label="Jouw wachtwoord"
            :error="saving.fieldError('password')"
          >
            <UiInput
              :id="id"
              v-model="deletePassword"
              type="password"
              :described-by="describedBy"
              :invalid="invalid"
              autocomplete="current-password"
            />
          </UiField>
        </template>
        <p
          v-if="isSelf"
          class="hint"
        >
          Je eigen account schakel je niet uit; je eigen tweestapsverificatie beheer je bij Beveiliging.
        </p>
        <div class="buttons">
          <UiButton
            v-if="!editing.disabled"
            :busy="saving.busy.value"
            @click="sendInvite"
          >
            Uitnodiging opnieuw sturen
          </UiButton>
          <UiButton
            v-if="!editing.disabled && moduleOn('pwa')"
            :busy="saving.busy.value"
            @click="sendAppInvite"
          >
            Uitnodiging mobiele app
          </UiButton>
          <UiButton
            v-if="editing.two_factor_enabled && !isSelf"
            :variant="confirming === 'two-factor' ? 'danger' : 'secondary'"
            :busy="saving.busy.value"
            @click="onResetTwoFactor"
          >
            {{ confirming === 'two-factor' ? 'Ja, 2FA resetten' : '2FA resetten' }}
          </UiButton>
          <UiButton
            v-if="editing.disabled"
            :busy="saving.busy.value"
            @click="act(enableUser, 'Het account is weer ingeschakeld.')"
          >
            Inschakelen
          </UiButton>
          <UiButton
            v-else-if="!isSelf"
            :variant="confirming === 'disable' ? 'danger' : 'secondary'"
            :busy="saving.busy.value"
            @click="onDisable"
          >
            {{ confirming === 'disable' ? 'Ja, uitschakelen' : 'Uitschakelen' }}
          </UiButton>
          <UiButton
            v-if="!isSelf"
            :busy="saving.busy.value"
            @click="onLogout"
          >
            Overal uitloggen
          </UiButton>
          <UiButton
            v-if="!isSelf"
            :variant="confirming === 'delete' ? 'danger' : 'secondary'"
            :busy="saving.busy.value"
            @click="onDelete"
          >
            {{ confirming === 'delete' ? 'Ja, verwijderen' : 'Verwijderen…' }}
          </UiButton>
        </div>
      </section>
    </form>
    <template #actions>
      <UiButton @click="editOpen = false">
        Sluiten
      </UiButton>
      <UiButton
        variant="primary"
        type="submit"
        form="edit-user-form"
        :busy="saving.busy.value"
      >
        Opslaan
      </UiButton>
    </template>
  </UiDialog>
</template>

<style scoped>
.stack {
  display: grid;
  gap: 16px;
}

.list {
  margin-top: 16px;
}

.email {
  margin: 0;
  overflow-wrap: anywhere;
}

.muted {
  color: var(--color-text-muted);
}

.account-actions {
  display: grid;
  gap: 8px;
  margin-top: 16px;
  padding-top: 16px;
  border-top: 1px solid var(--color-border);
}

.buttons {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
}
</style>
