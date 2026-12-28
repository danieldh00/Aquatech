<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'

import { ApiError } from '@/api/errors'
import {
  createUser,
  fetchRights,
  fetchRoles,
  fetchUsers,
  usersPreload,
  USERS_PER_PAGE,
  type RightsCatalogue,
  type Role,
  type TeamUser,
  type UserStatusFilter,
} from '@/api/team'
import UserEditor from '@/components/team/UserEditor.vue'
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
import type { SortState } from '@/components/ui/sort'
import { choiceField, idField, rowSortField, textField, useListAddress } from '@/composables/useListAddress'

/**
 * Beheer > Gebruikers: the staff accounts, searched, filtered and paged on the server (ADR 0020).
 * A new account gets an invitation mail to choose a password; nobody else ever knows it.
 */

const users = ref<TeamUser[]>([])
const total = ref(0)
const roles = ref<Role[]>([])
const catalogue = ref<RightsCatalogue | null>(null)
const loading = ref(true)
const loadError = ref<string | null>(null)
const notice = ref<string | null>(null)

const search = ref('')
const roleFilter = ref('')
const statusFilter = ref<UserStatusFilter>('')
const page = ref(1)
const pageSize = ref(USERS_PER_PAGE)
const sort = ref<SortState | undefined>(undefined)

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

const { filtered } = useListAddress({
  zoek: textField(search),
  rol: idField(roleFilter),
  status: choiceField(statusFilter, statusOptions),
  sorteer: rowSortField(sort, () => columns),
}, { page, pageSize, load })

onMounted(async () => {
  if (filtered) {
    // The page loaded ahead is the plain first page; the roles and rights come next to the list.
    void load()
    try {
      [roles.value, catalogue.value] = await Promise.all([fetchRoles(), fetchRights()])
    } catch (error) {
      loadError.value = error instanceof ApiError ? error.userMessage : 'Onbekende fout'
    }
    return
  }
  const current = ++requestNumber
  try {
    const [firstPage, allRoles, rights] = await usersPreload.take()
    if (current !== requestNumber) return
    users.value = firstPage.data
    total.value = firstPage.total
    roles.value = allRoles
    catalogue.value = rights
  } catch (error) {
    loadError.value = error instanceof ApiError ? error.userMessage : 'Onbekende fout'
  } finally {
    if (current === requestNumber) loading.value = false
  }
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

// The page of one person: details, rights and account.
const editing = ref<TeamUser | null>(null)

function openEdit(user: TeamUser): void {
  notice.value = null
  editing.value = user
  window.scrollTo({ top: 0 })
}

function onSaved(changed: TeamUser): void {
  replaceUser(changed)
  editing.value = null
  notice.value = `De gegevens van ${changed.name} zijn opgeslagen.`
}

/** An account action (disable, 2FA) changed the account while its page stays open. */
function onChanged(changed: TeamUser): void {
  replaceUser(changed)
  editing.value = changed
}

async function onDeleted(name: string): Promise<void> {
  editing.value = null
  notice.value = `Het account van ${name} is verwijderd.`
  await load()
}
</script>

<template>
  <UserEditor
    v-if="editing && catalogue"
    :key="editing.id"
    :user="editing"
    :roles="staffRoles"
    :catalogue="catalogue"
    @close="editing = null"
    @saved="onSaved"
    @changed="onChanged"
    @deleted="onDeleted"
  />
  <template v-else>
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
            v-model:row-sort="sort"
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
  </template>
</template>

<style scoped>
.stack {
  display: grid;
  gap: 16px;
}

.list {
  margin-top: 16px;
}
</style>
