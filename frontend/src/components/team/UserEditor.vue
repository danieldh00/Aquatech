<script setup lang="ts">
import { computed, ref } from 'vue'

import {
  deleteUser,
  disableUser,
  enableUser,
  inviteToApp,
  inviteUser,
  logoutUser,
  resetUserTwoFactor,
  updateUser,
  type RightsCatalogue,
  type Role,
  type TeamUser,
} from '@/api/team'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiField from '@/components/ui/UiField.vue'
import UiFormGrid from '@/components/ui/UiFormGrid.vue'
import UiInput from '@/components/ui/UiInput.vue'
import UiPageHeader from '@/components/ui/UiPageHeader.vue'
import UiSelect from '@/components/ui/UiSelect.vue'
import { useSubmit } from '@/composables/useSubmit'
import { moduleOn, session } from '@/session'
import { changesFrom, isAdmin, withChanges, type RightChanges } from '@/utils/role-rights'

import RightsPanel from './RightsPanel.vue'

/**
 * One person on one page (Melding: TAK-0350, ADR 0171): details, everything this person may do and the account. The role
 * is the basis; the server stores only what differs from it.
 */
const props = defineProps<{ user: TeamUser; roles: Role[]; catalogue: RightsCatalogue }>()

const emit = defineEmits<{ close: []; saved: [user: TeamUser]; changed: [user: TeamUser]; deleted: [name: string] }>()

const form = ref({ name: props.user.name, phone: props.user.phone ?? '', role: props.user.role?.key ?? '' })
const role = computed(() => props.roles.find((item) => item.key === form.value.role) ?? null)
const roleRights = computed(() => role.value?.rights ?? [])
const rights = ref<string[]>(withChanges(roleRights.value, { added: props.user.rights_added, removed: props.user.rights_removed }, props.catalogue))
/** The rights as they were when the page opened. */
const startRights = new Set(rights.value)
/** Differences that wait for an answer after another role was chosen: keep them or not. */
const pending = ref<RightChanges | null>(null)
const saving = useSubmit()
const accountNotice = ref<string | null>(null)
/** An action that loses something waits for a second click: disabling, or removing the 2FA. */
const confirming = ref<'disable' | 'two-factor' | 'delete' | null>(null)
/** The own password that confirms deleting an account. */
const deletePassword = ref('')

const roleOptions = computed(() => props.roles.map((item) => ({ value: item.key, label: item.name })))
const isSelf = computed(() => props.user.id === session.user?.id)
const admin = computed(() => isAdmin(roleRights.value))
const generalError = computed(() => {
  const field = saving.fieldError('user') ?? saving.fieldError('rights')
  if (field !== undefined) return field
  const shownAtField = ['name', 'phone', 'role', 'password'].some((name) => saving.fieldError(name) !== undefined)
  return shownAtField ? null : saving.error.value
})

/**
 * The rights only go along when they or the role changed here. The server compares them with the role as it is now, so
 * sending them with just a new phone number would undo a change of the role made in the meantime for this person.
 */
const sendsRights = computed(() => !admin.value
  && (form.value.role !== (props.user.role?.key ?? '') || rights.value.length !== startRights.size || rights.value.some((right) => !startRights.has(right))))

/** Another role: the rights follow it. With differences the question is whether they go along. */
function setRole(key: string): void {
  const changes = pending.value ?? changesFrom(roleRights.value, rights.value)
  form.value.role = key
  rights.value = [...roleRights.value]
  pending.value = !admin.value && changes.added.length + changes.removed.length > 0 ? changes : null
}

function answer(keep: boolean): void {
  if (keep && pending.value !== null) rights.value = withChanges(roleRights.value, pending.value, props.catalogue)
  pending.value = null
}

async function submit(): Promise<void> {
  if (pending.value !== null) return
  const { name, phone, role: roleKey } = form.value
  const result: { changed: TeamUser | null } = { changed: null }
  const ok = await saving.run(async () => {
    result.changed = await updateUser(props.user.id, {
      name, phone: phone.trim() === '' ? null : phone, role: roleKey, ...(sendsRights.value ? { rights: rights.value } : {}),
    })
  })
  if (ok && result.changed !== null) emit('saved', result.changed)
}

/** Runs an action on the account and shows the changed account. */
async function act(action: (id: string) => Promise<TeamUser>, message: string): Promise<void> {
  const result: { changed: TeamUser | null } = { changed: null }
  const ok = await saving.run(async () => {
    result.changed = await action(props.user.id)
  })
  confirming.value = null
  if (!ok || result.changed === null) return
  emit('changed', result.changed)
  accountNotice.value = message
}

async function mail(send: (id: string) => Promise<string>): Promise<void> {
  const result = { message: '' }
  const ok = await saving.run(async () => {
    result.message = await send(props.user.id)
  })
  if (ok) accountNotice.value = result.message
}

function onDisable(): void {
  if (confirming.value !== 'disable') {
    confirming.value = 'disable'
    return
  }
  void act(disableUser, 'Het account is uitgeschakeld. Openstaande sessies zijn beëindigd.')
}

async function onLogout(): Promise<void> {
  const result = { ended: 0 }
  const ok = await saving.run(async () => {
    result.ended = await logoutUser(props.user.id)
  })
  if (ok) accountNotice.value = `${props.user.name} is overal uitgelogd (${String(result.ended)} sessies beëindigd).`
}

async function onDelete(): Promise<void> {
  if (confirming.value !== 'delete') {
    confirming.value = 'delete'
    return
  }
  const ok = await saving.run(() => deleteUser(props.user.id, deletePassword.value))
  deletePassword.value = ''
  if (ok) emit('deleted', props.user.name)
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
    :title="`Rechten van ${user.name} — rol: ${role?.name ?? 'geen'}`"
    :subtitle="admin ? 'Beheerder heeft altijd alle rechten en ziet alle gegevens.' : 'De rol is de basis. Wat je hier wijzigt, geldt alleen voor deze persoon.'"
  >
    <template #actions>
      <UiButton @click="emit('close')">
        Annuleren
      </UiButton>
      <UiButton
        variant="primary"
        type="submit"
        form="edit-user-form"
        :busy="saving.busy.value"
        :disabled="pending !== null"
      >
        Opslaan
      </UiButton>
    </template>
  </UiPageHeader>

  <div class="ue">
    <UiAlert
      v-if="accountNotice"
      tone="success"
    >
      {{ accountNotice }}
    </UiAlert>
    <UiAlert
      v-if="generalError"
      tone="error"
    >
      {{ generalError }}
    </UiAlert>

    <form
      id="edit-user-form"
      class="ue"
      novalidate
      @submit.prevent="submit"
    >
      <UiCard>
        <UiFormGrid :columns="3">
          <UiField
            v-slot="{ id, describedBy, invalid }"
            label="Naam"
            required
            :error="saving.fieldError('name')"
          >
            <UiInput
              :id="id"
              v-model="form.name"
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
              v-model="form.phone"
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
            :error="saving.fieldError('role')"
          >
            <UiSelect
              :id="id"
              name="role"
              :model-value="form.role"
              :described-by="describedBy"
              :invalid="invalid"
              :options="roleOptions"
              @update:model-value="setRole"
            />
          </UiField>
          <p class="full ue-email">
            <span class="ue-muted">E-mailadres:</span> {{ user.email }}
          </p>
        </UiFormGrid>
        <UiAlert
          v-if="pending"
          tone="warning"
        >
          <p class="ue-question">
            {{ user.name }} heeft persoonlijke rechten die afwijken van de vorige rol. Wil je die houden bij de rol {{ role?.name }}?
          </p>
          <div class="ue-buttons">
            <UiButton @click="answer(true)">
              Ja, verschillen houden
            </UiButton>
            <UiButton @click="answer(false)">
              Nee, alleen de nieuwe rol
            </UiButton>
          </div>
        </UiAlert>
      </UiCard>

      <RightsPanel
        v-model="rights"
        :catalogue="catalogue"
        :role="pending === null ? roleRights : null"
      />
    </form>

    <UiCard title="Account">
      <div class="ue-account">
        <UiAlert
          v-if="confirming === 'disable'"
          tone="warning"
        >
          {{ user.name }} kan dan niet meer inloggen en alle open sessies worden beëindigd. Klik nogmaals om te bevestigen.
        </UiAlert>
        <UiAlert
          v-if="confirming === 'two-factor'"
          tone="warning"
        >
          De gekoppelde authenticator-app en herstelcodes vervallen; {{ user.name }} moet de tweestapsverificatie opnieuw instellen. Klik nogmaals om te bevestigen.
        </UiAlert>
        <template v-if="confirming === 'delete'">
          <UiAlert tone="warning">
            Het account van {{ user.name }} verdwijnt definitief. Offertes, werkorders en plannen blijven bestaan, zonder eigenaar. Typ je eigen wachtwoord en klik nogmaals om te bevestigen.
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
        <div class="ue-buttons">
          <UiButton
            v-if="!user.disabled"
            :busy="saving.busy.value"
            @click="mail(inviteUser)"
          >
            Uitnodiging opnieuw sturen
          </UiButton>
          <UiButton
            v-if="!user.disabled && moduleOn('pwa')"
            :busy="saving.busy.value"
            @click="mail(inviteToApp)"
          >
            Uitnodiging mobiele app
          </UiButton>
          <UiButton
            v-if="user.two_factor_enabled && !isSelf"
            :variant="confirming === 'two-factor' ? 'danger' : 'secondary'"
            :busy="saving.busy.value"
            @click="onResetTwoFactor"
          >
            {{ confirming === 'two-factor' ? 'Ja, 2FA resetten' : '2FA resetten' }}
          </UiButton>
          <UiButton
            v-if="user.disabled"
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
      </div>
    </UiCard>
  </div>
</template>

<style scoped>
.ue,
.ue-account {
  display: grid;
  gap: 16px;
}

.ue-email,
.ue-question {
  margin: 0 0 8px;
  overflow-wrap: anywhere;
}

.ue-muted {
  color: var(--color-text-muted);
}

.ue-buttons {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
}
</style>
