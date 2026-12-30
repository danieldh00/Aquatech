<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref } from 'vue'

import { ApiError } from '@/api/errors'
import {
  cancelUpdate,
  checkForUpdate,
  fetchSystemUpdate,
  installUpdate,
  saveAutoUpdate,
  saveUpdateWindow,
  systemUpdatePreload,
  type SystemUpdateView,
} from '@/api/systemUpdate'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiField from '@/components/ui/UiField.vue'
import UiFormGrid from '@/components/ui/UiFormGrid.vue'
import UiHelp from '@/components/ui/UiHelp.vue'
import UiInput from '@/components/ui/UiInput.vue'
import UiPageHeader from '@/components/ui/UiPageHeader.vue'
import { useSubmit } from '@/composables/useSubmit'

/**
 * Beheer > Systeem > Updates (ADR 0147): which build runs and which is available, "Nu controleren", "Nu updaten"
 * (own password again), automatic updating and the roll-out window. The app only writes requests; the host rolls out
 * (servertaak 0006). While something is going on the screen asks for the state every few seconds; the server being
 * away for a moment during the restart is normal.
 */

/**
 * The fixed servertaken command (same as the old app): run it as root on the Proxmox host. It always fetches the newest
 * master commit and runs the open tasks of that commit, so the command itself never changes.
 */
const SERVERTAKEN_COMMAND = [
  'if [ -x /usr/local/sbin/aquatech-servertaken ]; then /usr/local/sbin/aquatech-servertaken;',
  "else REF=$(curl -fsSL -H 'Accept: application/vnd.github.sha' https://api.github.com/repos/danieldh00/Aquatech/commits/master)",
  '&& T=$(mktemp) && trap \'rm -f "$T"\' EXIT',
  '&& curl -fsSL "https://raw.githubusercontent.com/danieldh00/Aquatech/$REF/deploy/apps01/pve/aquatech-servertaken.sh" -o "$T"',
  '&& bash -n "$T" && install -m 755 -o root -g root "$T" /usr/local/sbin/aquatech-servertaken',
  '&& TASKS_REF="$REF" /usr/local/sbin/aquatech-servertaken; fi',
].join(' ')

/**
 * A stand-alone server (the VPS, Melding: TAK-0335) runs its own command on that server itself. Once a task was done
 * there the command is installed, and the short form is all it takes; before that the long form installs it, as root.
 */
const VPS_COMMAND = 'sudo aquatech-servertaken'
const VPS_INSTALL_COMMAND = [
  'if [ -x /usr/local/sbin/aquatech-servertaken ]; then /usr/local/sbin/aquatech-servertaken;',
  "else REF=$(curl -fsSL -H 'Accept: application/vnd.github.sha' https://api.github.com/repos/danieldh00/Aquatech/commits/master)",
  '&& T=$(mktemp) && trap \'rm -f "$T"\' EXIT',
  '&& curl -fsSL "https://raw.githubusercontent.com/danieldh00/Aquatech/$REF/deploy/vps/servertaken.sh" -o "$T"',
  '&& bash -n "$T" && install -m 755 -o root -g root "$T" /usr/local/sbin/aquatech-servertaken',
  '&& TASKS_REF="$REF" /usr/local/sbin/aquatech-servertaken; fi',
].join(' ')

const POLL_MS = 4000
const AWAIT_MAX_MS = 20 * 60 * 1000

const view = ref<SystemUpdateView | null>(null)
const loadError = ref<string | null>(null)
const restarting = ref(false)
const password = ref('')
const windowForm = ref({ enabled: false, start: '22:00', end: '06:00' })
const installing = useSubmit()
const checking = useSubmit()
const cancelling = useSubmit()
const savingAuto = useSubmit()
const savingWindow = useSubmit()
/** The own request that is not finished yet: the screen keeps following until the host has handled it. */
const awaiting = ref<{ id: string; at: number } | null>(null)
let loadedBuild: string | null = null
let timer: ReturnType<typeof setTimeout> | null = null
let active = true

const status = computed(() => view.value?.status ?? null)
const configured = computed(() => view.value?.configured === true)
const newer = computed(() => view.value?.newer === true)
const pending = computed(() => view.value?.pending ?? null)
/** The task list of a stand-alone server; null next to a Proxmox host. */
const hostTasks = computed(() => view.value?.host_tasks ?? null)
const command = computed(() => {
  if (hostTasks.value === null) return SERVERTAKEN_COMMAND
  return hostTasks.value.some((task) => task.done_at !== null) ? VPS_COMMAND : VPS_INSTALL_COMMAND
})
const openTasks = computed(() => (hostTasks.value ?? []).filter((task) => task.done_at === null).length)

/** Is something going on that the screen has to keep following? */
const busy = computed(() => {
  const current = view.value
  if (current === null || !current.configured) return false
  if (current.checking === true) return true
  const run = current.status
  const waiting = awaiting.value
  if (waiting !== null && ((run?.request_id === waiting.id && run.state !== 'bezig') || Date.now() - waiting.at > AWAIT_MAX_MS)) {
    return false
  }
  return waiting !== null || pending.value !== null || run?.state === 'bezig'
})

const STEP_TEXT: Record<string, string> = {
  ophalen: 'Nieuwe versie ophalen…',
  onderhoud: 'Onderhoudsmodus aan, lopende acties afronden…',
  'back-up': 'Back-up maken…',
  herstarten: 'Nieuwe versie starten…',
  controleren: 'Controleren of alles goed draait…',
  terugzetten: 'De nieuwe versie startte niet goed; terug naar de vorige versie…',
}

function when(iso: string | null | undefined): string {
  if (iso === null || iso === undefined || iso === '') return '–'
  const date = new Date(iso)
  return Number.isNaN(date.getTime()) ? '–' : date.toLocaleString('nl-NL', { timeZone: 'Europe/Amsterdam', dateStyle: 'medium', timeStyle: 'short' })
}

/** The line under the versions: what is going on now, or how the last update went. */
const stateText = computed(() => {
  const current = view.value
  const run = status.value
  if (current === null || run === null) return ''
  if (restarting.value) return 'De server start opnieuw, even geduld…'
  if (current.checking === true) return 'Er wordt gezocht naar een nieuwe versie…'
  if (awaiting.value !== null && pending.value === null && run.state !== 'bezig') return 'De server pakt de update op…'
  if (pending.value !== null) {
    const by = pending.value.by === '' ? '' : ` door ${pending.value.by}`
    return pending.value.kind === 'controle'
      ? `Controle aangevraagd${by}. De server begint zo.`
      : `Update naar ${pending.value.version ?? 'de nieuwe versie'} aangevraagd${by}. De server begint zo.`
  }
  if (run.state === 'bezig') return STEP_TEXT[run.step ?? ''] ?? 'Bezig met de update…'
  if (loadedBuild !== null && current.running !== null && current.running !== loadedBuild) {
    return `Bijgewerkt naar ${current.running}. Vernieuw de pagina om de nieuwe versie te gebruiken.`
  }
  if (run.finished_at !== null && ['geslaagd', 'mislukt', 'geweigerd'].includes(run.state)) {
    const label = { geslaagd: 'Laatste update geslaagd', mislukt: 'Laatste update mislukt', geweigerd: 'Laatste aanvraag niet uitgevoerd' }[run.state] ?? ''
    return `${label} (${when(run.finished_at)}${run.automatic ? ', automatisch' : ''}). ${run.message}`.trim()
  }
  return newer.value ? '' : 'Je hebt de nieuwste versie.'
})

const windowState = computed(() => {
  const rollout = view.value?.window
  if (rollout === undefined) return ''
  if (!rollout.enabled) return 'Venster uit: een nieuwe versie gaat binnen een kwartier live.'
  return rollout.open ? 'Het venster is nu open.' : `Het venster is nu dicht; automatisch installeren wacht tot ${rollout.start}.`
})

/** The window form is filled once and after saving it: the screen asks for the state every few seconds and would wipe what is typed. */
function fill(answer: SystemUpdateView, withWindow = false): void {
  const first = view.value?.window === undefined
  view.value = answer
  loadedBuild ??= answer.running
  if (answer.window !== undefined && (first || withWindow)) windowForm.value = { enabled: answer.window.enabled, start: answer.window.start, end: answer.window.end }
}

function follow(): void {
  if (timer !== null) clearTimeout(timer)
  timer = null
  if (!active || !busy.value) return
  timer = setTimeout(() => { void refresh() }, POLL_MS)
}

async function refresh(): Promise<void> {
  try {
    fill(await fetchSystemUpdate())
    loadError.value = null
    restarting.value = false
  } catch (error) {
    // While something is going on the server is briefly away during the restart: keep trying.
    if (view.value !== null && busy.value) restarting.value = true
    else loadError.value = error instanceof ApiError ? error.userMessage : 'Onbekende fout'
  }
  follow()
}

onMounted(async () => {
  try {
    fill(await systemUpdatePreload.take())
  } catch (error) {
    loadError.value = error instanceof ApiError ? error.userMessage : 'Onbekende fout'
  }
  follow()
})

onBeforeUnmount(() => {
  active = false
  if (timer !== null) clearTimeout(timer)
})

async function start(): Promise<void> {
  const target = view.value?.available
  if (target === null || target === undefined) return
  const ok = await installing.run(async () => {
    const answer = await installUpdate({ version: target, password: password.value })
    password.value = ''
    awaiting.value = answer.pending ? { id: answer.pending.id, at: Date.now() } : null
    fill(answer)
  })
  if (ok) follow()
}

async function checkNow(): Promise<void> {
  const ok = await checking.run(async () => { fill(await checkForUpdate()) })
  if (ok) {
    if (timer !== null) clearTimeout(timer)
    timer = setTimeout(() => { void refresh() }, 2000)
  } else {
    await refresh()
  }
}

async function cancel(): Promise<void> {
  const ok = await cancelling.run(async () => { fill(await cancelUpdate()) })
  if (ok) awaiting.value = null
  else await refresh()
}

async function setAuto(event: Event): Promise<void> {
  const box = event.target as HTMLInputElement
  const wanted = box.checked
  const ok = await savingAuto.run(async () => { fill(await saveAutoUpdate(wanted)) })
  if (!ok) box.checked = !wanted
}

async function saveWindow(): Promise<void> {
  await savingWindow.run(async () => { fill(await saveUpdateWindow(windowForm.value), true) })
}

const disableCheck = computed(() => view.value?.checking === true || pending.value !== null || status.value?.state === 'bezig')
</script>

<template>
  <UiPageHeader
    title="Updates"
    subtitle="Welke versie draait, welke klaarstaat, en wanneer de server bijwerkt."
  />

  <div class="stack">
    <UiAlert
      v-if="loadError"
      tone="error"
    >
      De updates konden niet worden geladen: {{ loadError }}
    </UiAlert>
    <p v-else-if="view === null">
      Laden…
    </p>

    <p
      v-if="view !== null"
      class="muted"
    >
      Installeer een nieuwe versie van de software wanneer het jou uitkomt. Tijdens de update herstart de app kort.
      Start de nieuwe versie niet goed, dan gaat de server vanzelf terug naar de huidige versie. De versie is de
      commit waaruit de app is gebouwd.
    </p>

    <UiCard
      v-if="view !== null && !configured"
      title="Niet ingericht"
    >
      <p class="muted">
        Updaten vanuit de app is op deze server nog niet ingericht (servertaak 0006). Zolang dat niet is gedaan, werkt
        de server zichzelf bij zoals eerder.
      </p>
    </UiCard>

    <template v-if="view !== null && configured">
      <UiAlert
        v-if="view.check_error"
        tone="warning"
      >
        {{ view.check_error }}
      </UiAlert>
      <UiAlert
        v-if="installing.error.value || checking.error.value || cancelling.error.value"
        tone="error"
      >
        {{ installing.error.value ?? checking.error.value ?? cancelling.error.value }}
      </UiAlert>

      <div class="cards">
        <UiCard title="Versie">
          <dl class="facts">
            <dt>Draait nu</dt>
            <dd>{{ view.running_label ?? view.running ?? '–' }}</dd>
            <dt>Beschikbaar</dt>
            <dd>{{ view.available ? `${view.available_label ?? view.available}${newer ? ' (nieuw)' : ''}` : '–' }}</dd>
            <dt>Laatst gecontroleerd</dt>
            <dd>{{ when(status?.checked_at) }}</dd>
            <template v-if="view.disk_free_pct != null">
              <dt>Schijfruimte vrij</dt>
              <dd>{{ view.disk_free_pct }}%{{ view.disk_free_gb != null ? ` (${view.disk_free_gb} GB)` : '' }}{{ view.disk_free_gb != null && view.disk_free_gb < 8 ? ' te weinig: updates stoppen onder 8 GB' : '' }}</dd>
            </template>
            <template v-if="view.downtime">
              <dt>Niet bereikbaar bij de laatste update</dt>
              <dd>{{ view.downtime.seconds }} seconden ({{ when(view.downtime.at) }})</dd>
            </template>
          </dl>
          <p
            class="muted"
            role="status"
            aria-live="polite"
          >
            {{ stateText }}
          </p>
          <div class="actions">
            <UiButton
              :busy="checking.busy.value"
              :disabled="disableCheck"
              @click="checkNow"
            >
              Nu controleren op updates
            </UiButton>
          </div>
          <form
            v-if="newer && !busy"
            novalidate
            @submit.prevent="start"
          >
            <UiFormGrid>
              <UiField
                v-slot="{ id, describedBy, invalid }"
                label="Bevestig met je wachtwoord"
                hint="Zo kan niemand anders met jouw open sessie het systeem bijwerken."
                :error="installing.fieldError('password')"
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
            </UiFormGrid>
            <div class="actions">
              <UiButton
                type="submit"
                variant="primary"
                :busy="installing.busy.value"
              >
                Nu updaten
              </UiButton>
            </div>
          </form>
          <div
            v-if="pending"
            class="actions"
          >
            <UiButton
              :busy="cancelling.busy.value"
              @click="cancel"
            >
              Aanvraag intrekken
            </UiButton>
          </div>
        </UiCard>

        <UiCard title="Automatisch bijwerken">
          <UiHelp
            v-slot="{ describedBy }"
            text="Aan: de server installeert een nieuwe versie zelf binnen een kwartier. Uit: alleen als je hier op Nu updaten drukt."
          >
            <label class="toggle">
              <input
                type="checkbox"
                :aria-describedby="describedBy"
                name="auto"
                :checked="view.auto !== false"
                :disabled="savingAuto.busy.value"
                @change="setAuto"
              >
              <span class="toggle-label">Nieuwe versies vanzelf installeren</span>
            </label>
          </UiHelp>
          <UiAlert
            v-if="savingAuto.error.value"
            tone="error"
          >
            {{ savingAuto.error.value }}
          </UiAlert>
        </UiCard>

        <UiCard title="Uitrolvenster">
          <UiFormGrid :columns="2">
            <UiHelp
              v-slot="{ describedBy }"
              class="full"
              text="Tijden in Nederlandse tijd. Nieuwe versies wachten tot het venster open is en gaan dan in één keer mee, zodat klanten niet midden in het afrekenen een onderbreking zien. Nu updaten gaat altijd meteen."
            >
              <label class="toggle">
                <input
                  v-model="windowForm.enabled"
                  type="checkbox"
                  :aria-describedby="describedBy"
                  name="window-enabled"
                >
                <span class="toggle-label">Automatisch alleen installeren binnen dit venster</span>
              </label>
            </UiHelp>
            <UiField
              v-slot="{ id, describedBy, invalid }"
              label="Van"
              :error="savingWindow.fieldError('start')"
            >
              <UiInput
                :id="id"
                v-model="windowForm.start"
                type="time"
                :described-by="describedBy"
                :invalid="invalid"
              />
            </UiField>
            <UiField
              v-slot="{ id, describedBy, invalid }"
              label="Tot"
              :error="savingWindow.fieldError('end')"
            >
              <UiInput
                :id="id"
                v-model="windowForm.end"
                type="time"
                :described-by="describedBy"
                :invalid="invalid"
              />
            </UiField>
          </UiFormGrid>
          <p class="muted">
            {{ windowState }}
          </p>
          <UiAlert
            v-if="savingWindow.error.value"
            tone="error"
          >
            {{ savingWindow.error.value }}
          </UiAlert>
          <div class="actions">
            <UiButton
              :busy="savingWindow.busy.value"
              @click="saveWindow"
            >
              Venster opslaan
            </UiButton>
          </div>
        </UiCard>
        <UiCard title="Servertaken">
          <template v-if="hostTasks !== null">
            <p class="muted">
              {{ openTasks === 0 ? 'Alle servertaken zijn gedaan.' : `Er ${openTasks === 1 ? 'staat 1 servertaak' : `staan ${String(openTasks)} servertaken`} open.` }}
              Open taken voer je uit met dit ene vaste commando, op deze server zelf (de VPS), dus niet op de
              Proxmox-host.{{ command === VPS_INSTALL_COMMAND ? ' Word daar eerst root met sudo -i.' : '' }} Het haalt zelf de
              nieuwste taken op en voert alleen uit wat nog open staat.
            </p>
            <ul class="tasks">
              <li
                v-for="task in hostTasks"
                :key="task.id"
              >
                {{ task.done_at === null ? '○' : '✓' }} {{ task.title }}
                <span class="muted">{{ task.done_at === null ? '(open)' : `(${when(task.done_at)})` }}</span>
              </li>
            </ul>
          </template>
          <p
            v-else
            class="muted"
          >
            Staat er server-werk open, dan draai je dit ene vaste commando als root op de Proxmox-host. Het haalt zelf de
            nieuwste taken op en voert alleen uit wat nog open staat.
          </p>
          <pre
            class="command"
            data-testid="servertaken-command"
          >{{ command }}</pre>
        </UiCard>
      </div>
    </template>
  </div>
</template>

<style scoped>
.tasks {
  margin: 0 0 12px;
  padding: 0;
  list-style: none;
}

.command {
  margin: 0;
  padding: 12px;
  overflow-x: auto;
  white-space: pre-wrap;
  word-break: break-all;
  user-select: all;
  font-size: 0.85rem;
  background: var(--surface-muted, #f3f5f8);
  border-radius: 8px;
}

.stack {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 16px;
}

.cards {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(min(100%, 320px), 1fr));
  gap: 16px;
  align-items: start;
}

.muted {
  color: var(--color-text-muted);
}

/* The value below its label: next to the longest label the card has no room left for a date or a version. */
.facts {
  margin: 0 0 12px;
}

.facts dt {
  color: var(--color-text-muted);
}

.facts dd {
  margin: 0 0 8px;
  font-weight: 600;
  overflow-wrap: break-word;
}

.actions {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
  margin-top: 12px;
}

.toggle {
  display: flex;
  gap: 10px;
  align-items: center;
  min-height: var(--target-min);
  cursor: pointer;
}

.toggle.full {
  grid-column: 1 / -1;
}

/* 24px: minimum target size (WCAG 2.5.8), checked by the e2e layout test. */
.toggle input {
  flex: none;
  width: 24px;
  height: 24px;
  margin: 0;
  accent-color: var(--color-accent);
}

.toggle-label {
  font-weight: 500;
}
</style>
