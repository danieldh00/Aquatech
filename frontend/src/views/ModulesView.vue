<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { RouterLink } from 'vue-router'

import { ApiError } from '@/api/errors'
import { modulesPreload, updateModules, type ModuleSwitch, type ModulesOverview } from '@/api/settings'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiPageHeader from '@/components/ui/UiPageHeader.vue'
import { useSubmit } from '@/composables/useSubmit'
import { can, refreshSession } from '@/session'

/**
 * Beheer > Modules: switch modules and their parts on or off. A card per category; parts sit under their module.
 * Saving sends every switch at once (all or nothing). Stored values of a module that is off stay where they are.
 */

const overview = ref<ModulesOverview | null>(null)
/** Own switch per key, as edited on the screen. */
const flags = ref<Record<string, boolean>>({})
const loading = ref(true)
const loadError = ref<string | null>(null)
const notice = ref<string | null>(null)
const saving = useSubmit()

/** Readable text for a failed request. */
function errorText(error: unknown): string {
  return error instanceof ApiError ? error.userMessage : 'Onbekende fout'
}

function fill(data: ModulesOverview): void {
  overview.value = data
  flags.value = Object.fromEntries(data.data.map((item) => [item.key, item.enabled]))
}

onMounted(async () => {
  try {
    fill(await modulesPreload.take())
  } catch (error) {
    loadError.value = errorText(error)
  } finally {
    loading.value = false
  }
})

interface Group {
  key: string
  label: string
  modules: { module: ModuleSwitch; parts: ModuleSwitch[] }[]
}

/** Categories with their modules and the parts of each module, in register order. */
const groups = computed<Group[]>(() => {
  const data = overview.value
  if (data === null) return []
  return data.categories
    .map((category) => ({
      key: category.key,
      label: category.label,
      modules: data.data
        .filter((item) => item.category === category.key)
        .map((module) => ({ module, parts: data.data.filter((item) => item.part_of === module.key) })),
    }))
    .filter((group) => group.modules.length > 0)
})

const labels = computed(() => Object.fromEntries((overview.value?.data ?? []).map((item) => [item.key, item.label])))

/** Whether a switch works with the switches as they are on the screen now. */
function worksNow(key: string): boolean {
  const item = overview.value?.data.find((entry) => entry.key === key)
  if (item === undefined || flags.value[key] !== true) return false
  if (item.part_of !== null && !worksNow(item.part_of)) return false
  return item.needs === null || worksNow(item.needs)
}

function needsNote(item: ModuleSwitch): string | null {
  if (item.needs === null || flags.value[item.key] !== true || worksNow(item.needs)) return null
  return `Werkt pas als ${labels.value[item.needs] ?? item.needs} aan staat.`
}

/** Store the own switch of a module or part as edited on the screen. */
function toggle(key: string, event: Event): void {
  flags.value = { ...flags.value, [key]: (event.target as HTMLInputElement).checked }
}

/** Where a switch is configured (the "Instellen" link): old app `section`, mapped to the routes of the new app. */
const SETUP_ROUTE: Record<string, string> = {
  'offerte-opvolging': 'quote-follow-up',
  betalingsherinneringen: 'invoice-settings',
  'plan-herkennen-ai': 'ai-key',
  'tekening-indienen': 'settings',
  etiketten: 'label-templates',
  'inkoop-inlezen': 'ai-key',
  webshop: 'webshop-payment',
  'webshop-analytics': 'webshop-seo',
  'webshop-clarity': 'webshop-seo',
  seizoensherinneringen: 'season-reminders',
  'ai-koppeling': 'ai-connector',
  'dashboard-cijfers': 'kpis',
}

const filter = ref<'alles' | 'aan' | 'uit'>('alles')
const search = ref('')
/** Information only: always-on parts of the app. Keep in sync with ALWAYS_ON in hub/frontend/dashboard/modules.js (not in the API). */
const ALWAYS_ON = [
  'Dashboard', 'Klanten', 'Gebruikers en rollen', 'Inloggen en tweestapsverificatie', 'Mijn profiel', 'Beheer en instellingen',
  'Back-ups en hersteltest', 'Updates', 'Bewaking en logboek', 'Mail versturen',
]

/** Whether a module card passes the search word and the Alles/Aan/Uit filter. */
function matches(entry: { module: ModuleSwitch; parts: ModuleSwitch[] }): boolean {
  const text = [entry.module.label, entry.module.summary, ...entry.parts.map((part) => part.label)].join(' ').toLowerCase()
  const word = search.value.trim().toLowerCase()
  if (word !== '' && !text.includes(word)) return false
  const on = worksNow(entry.module.key)
  if (filter.value === 'aan') return on
  if (filter.value === 'uit') return !on || entry.parts.some((part) => flags.value[part.key] !== true)
  return true
}

const shownGroups = computed(() => groups.value
  .map((group) => ({ ...group, shown: group.modules.filter(matches) }))
  .filter((group) => group.shown.length > 0))

/** Switches that work now, out of all switches (a module with its parts counts per switch). */
const counts = computed(() => {
  let total = 0
  let active = 0
  for (const group of groups.value) {
    for (const { module, parts } of group.modules) {
      const on = worksNow(module.key)
      total += 1 + parts.length
      active += (on ? 1 : 0) + (on ? parts.filter((part) => flags.value[part.key] === true).length : 0)
    }
  }
  return { total, active }
})

const dirtyCount = computed(() => (overview.value?.data ?? []).filter((item) => flags.value[item.key] !== item.enabled).length)

/** Turn every shown module of a category on or off at once (search and filter limit what is shown). */
function setAll(group: Group & { shown: Group['modules'] }, value: boolean): void {
  const next = { ...flags.value }
  for (const { module } of group.shown) next[module.key] = value
  flags.value = next
}

/** Whether any module that is shown in the category is on. */
function categoryAnyOn(group: Group & { shown: Group['modules'] }): boolean {
  return group.shown.some(({ module }) => flags.value[module.key] === true)
}

/** Scroll to a category from the quick-jump row. */
function jump(key: string): void {
  document.getElementById(`md-${key}`)?.scrollIntoView({ block: 'start' })
}

const changed = computed(() => (overview.value?.data ?? []).some((item) => flags.value[item.key] !== item.enabled))

async function submit(): Promise<void> {
  notice.value = null
  if (!changed.value) {
    notice.value = 'Er is niets gewijzigd.'
    return
  }
  const ok = await saving.run(async () => {
    fill(await updateModules({ ...flags.value }))
  })
  if (ok) {
    // Reload the user so the menu, dashboard and Beheer follow the new switches; a failure only leaves them as they were.
    await refreshSession().catch(() => null)
    notice.value = 'De modules zijn opgeslagen. Het menu is bijgewerkt.'
  }
}
</script>

<template>
  <UiPageHeader
    title="Modules"
    subtitle="Zet uit wat je niet gebruikt. Een uitgezette module verdwijnt uit het menu, het dashboard en Beheer. Gegevens en instellingen blijven bewaard en komen terug zodra je hem weer aanzet."
  />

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
      De modules konden niet worden geladen: {{ loadError }}
    </UiAlert>
    <p
      v-if="loading"
      class="muted"
    >
      Modules laden…
    </p>

    <form
      v-if="!loading && !loadError"
      id="modules-form"
      class="stack"
      novalidate
      @submit.prevent="submit"
    >
      <div class="md-bar">
        <input
          v-model="search"
          type="search"
          class="md-search"
          placeholder="Zoek een module of onderdeel…"
          aria-label="Zoek een module of onderdeel"
          autocomplete="off"
        >
        <div
          class="md-filter"
          role="group"
          aria-label="Filter"
        >
          <button
            v-for="option in (['alles', 'aan', 'uit'] as const)"
            :key="option"
            type="button"
            :class="{ active: filter === option }"
            :aria-pressed="filter === option"
            @click="filter = option"
          >
            {{ option === 'alles' ? 'Alles' : option === 'aan' ? 'Aan' : 'Uit' }}
          </button>
        </div>
        <span class="md-count"><b>{{ counts.active }}</b> van {{ counts.total }} aan</span>
        <UiButton
          v-if="can('instellingen.bewerken')"
          variant="primary"
          type="submit"
          :busy="saving.busy.value"
          :disabled="!changed"
        >
          Opslaan
        </UiButton>
        <span
          class="md-dirty"
          role="status"
        >{{ dirtyCount > 0 ? `${dirtyCount} ${dirtyCount === 1 ? 'wijziging' : 'wijzigingen'} nog niet opgeslagen` : '' }}</span>
      </div>

      <UiAlert
        v-if="saving.error.value"
        tone="error"
      >
        {{ saving.error.value }}
      </UiAlert>

      <nav
        class="md-jump"
        aria-label="Categorieën"
      >
        <a
          v-for="group in groups"
          :key="group.key"
          :href="`#md-${group.key}`"
          @click.prevent="jump(group.key)"
        >{{ group.label }} <i>{{ group.modules.length }}</i></a>
      </nav>

      <section
        v-for="group in shownGroups"
        :id="`md-${group.key}`"
        :key="group.key"
        class="md-category"
      >
        <div class="md-category-head">
          <h3>{{ group.label }}</h3>
          <span class="md-small">{{ group.modules.filter(({ module }) => worksNow(module.key)).length }} van {{ group.modules.length }} aan</span>
          <span class="md-rule" />
          <button
            v-if="can('instellingen.bewerken')"
            type="button"
            class="md-all"
            @click="setAll(group, !categoryAnyOn(group))"
          >
            Alles {{ categoryAnyOn(group) ? 'uit' : 'aan' }}
          </button>
        </div>
        <div class="md-grid">
          <article
            v-for="{ module, parts } in group.shown"
            :key="module.key"
            class="md-card"
            :class="{ off: !worksNow(module.key) }"
          >
            <div class="md-head">
              <h4>{{ module.label }}</h4>
              <label class="md-switch">
                <input
                  type="checkbox"
                  role="switch"
                  :name="module.key"
                  :aria-label="module.label"
                  :checked="flags[module.key] === true"
                  :disabled="!can('instellingen.bewerken')"
                  @change="toggle(module.key, $event)"
                >
                <span aria-hidden="true" />
              </label>
              <p>
                {{ module.summary }}
                <RouterLink
                  v-if="SETUP_ROUTE[module.key] && worksNow(module.key)"
                  class="md-link"
                  :to="{ name: SETUP_ROUTE[module.key] }"
                >
                  Instellen
                </RouterLink>
              </p>
              <div
                v-if="needsNote(module)"
                class="md-tags"
              >
                <span class="md-tag">{{ needsNote(module) }}</span>
              </div>
            </div>
            <div
              v-if="parts.length > 0"
              class="md-parts"
            >
              <div
                v-for="part in parts"
                :key="part.key"
                class="md-part"
              >
                <span>
                  {{ part.label }}
                  <span
                    v-if="needsNote(part)"
                    class="md-tag"
                  >{{ needsNote(part) }}</span>
                </span>
                <RouterLink
                  v-if="SETUP_ROUTE[part.key] && worksNow(module.key) && flags[part.key] === true"
                  class="md-link"
                  :to="{ name: SETUP_ROUTE[part.key] }"
                >
                  Instellen
                </RouterLink>
                <label class="md-switch small">
                  <input
                    type="checkbox"
                    role="switch"
                    :name="part.key"
                    :aria-label="`${module.label}: ${part.label}`"
                    :checked="flags[part.key] === true"
                    :disabled="flags[module.key] !== true || !can('instellingen.bewerken')"
                    @change="toggle(part.key, $event)"
                  >
                  <span aria-hidden="true" />
                </label>
              </div>
            </div>
          </article>
        </div>
      </section>
      <p
        v-if="shownGroups.length === 0"
        class="muted"
      >
        Niets gevonden. Probeer een ander woord of kies <i>Alles</i>.
      </p>

      <section class="md-category">
        <div class="md-category-head">
          <h3>Altijd aan</h3>
          <span class="md-rule" />
        </div>
        <div class="md-fixed">
          Deze onderdelen heeft de Hub nodig om te werken en kun je niet uitzetten.
          <ul>
            <li
              v-for="name in ALWAYS_ON"
              :key="name"
            >
              {{ name }}
            </li>
          </ul>
        </div>
      </section>
    </form>
  </div>
</template>

<style scoped>
.stack {
  display: grid;
  gap: 16px;
}

.muted {
  color: var(--color-text-muted);
}

.md-bar {
  position: sticky;
  top: var(--topbar-height);
  z-index: 2;
  display: flex;
  flex-wrap: wrap;
  gap: 12px;
  align-items: center;
  padding: 12px 14px;
  background: var(--color-surface);
  border: 1px solid var(--color-border);
  border-radius: var(--radius-md);
}

.md-search {
  flex: 1 1 220px;
  min-width: 0;
  min-height: var(--target-min);
  padding: 0 10px;
  font: inherit;
  border: 1px solid var(--color-border);
  border-radius: 8px;
}

.md-filter {
  display: flex;
  overflow: hidden;
  border: 1px solid var(--color-border);
  border-radius: 8px;
}

.md-filter button {
  min-height: 40px;
  padding: 8px 13px;
  font: inherit;
  font-size: 13px;
  color: var(--color-text-muted);
  cursor: pointer;
  background: var(--color-surface);
  border: 0;
}

.md-filter button.active {
  font-weight: 600;
  color: #fff;
  background: var(--at-navy);
}

.md-count {
  font-size: 13px;
  color: var(--color-text-muted);
  white-space: nowrap;
}

.md-count b {
  color: var(--color-text);
}

.md-dirty {
  flex: 1 1 100%;
  font-size: 13px;
  color: var(--at-warn);
}

.md-dirty:empty {
  display: none;
}

.md-jump {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
}

.md-jump a {
  display: inline-flex;
  align-items: center;
  min-height: 24px;
  padding: 5px 12px;
  font-size: 12px;
  font-weight: 600;
  color: var(--at-navy);
  text-decoration: none;
  background: var(--color-surface);
  border: 1px solid var(--color-border);
  border-radius: 999px;
}

.md-jump i {
  margin-left: 4px;
  font-style: normal;
  font-weight: 400;
  color: var(--color-text-muted);
}

.md-category {
  scroll-margin-top: 84px;
}

.md-category-head {
  display: flex;
  gap: 10px;
  align-items: center;
  margin: 0 0 10px;
}

.md-category-head h3 {
  margin: 0;
  font-size: 16px;
  color: var(--at-navy);
  white-space: nowrap;
}

.md-small {
  font-size: 13px;
  color: var(--color-text-muted);
  white-space: nowrap;
}

.md-rule {
  flex: 1;
  height: 1px;
  background: var(--color-border);
}

.md-all {
  min-height: 24px;
  padding: 4px 0;
  font: inherit;
  font-size: 12px;
  font-weight: 600;
  color: var(--at-navy);
  text-decoration: underline;
  white-space: nowrap;
  cursor: pointer;
  background: none;
  border: 0;
}

.md-grid {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(min(100%, 300px), 1fr));
  gap: 14px;
  align-items: stretch;
}

.md-card {
  display: flex;
  flex-direction: column;
  min-width: 0;
  background: var(--at-surface);
  border: 1px solid var(--at-line);
  border-radius: var(--radius-md);
  box-shadow: 0 1px 3px rgb(23 47 94 / 8%);
}

.md-card.off {
  background: var(--at-preview-bg);
}

.md-card.off .md-head h4,
.md-card.off .md-head p,
.md-card.off .md-part {
  color: var(--color-text-muted);
}

.md-head {
  display: grid;
  grid-template-columns: minmax(0, 1fr) auto;
  gap: 4px 12px;
  align-items: start;
  padding: 14px 16px;
}

.md-head h4 {
  grid-column: 1;
  margin: 0;
  font-size: 15px;
}

.md-head p {
  grid-column: 1;
  margin: 0;
  font-size: 12.5px;
  color: var(--color-text-muted);
}

.md-head .md-switch {
  grid-row: 1 / span 2;
  grid-column: 2;
  align-self: center;
}

.md-tags {
  display: flex;
  flex-wrap: wrap;
  grid-column: 1 / -1;
  gap: 6px;
}

.md-link {
  font-size: 12px;
  color: var(--at-navy);
  white-space: nowrap;
}

.md-tag {
  display: inline-block;
  padding: 1px 6px;
  font-size: 11px;
  font-weight: 700;
  color: color-mix(in srgb, var(--at-warn) 70%, var(--color-text));
  background: color-mix(in srgb, var(--at-warn) 14%, var(--at-surface));
  border-radius: 4px;
}

.md-parts {
  flex: 1;
  padding: 6px 16px 10px;
  border-top: 1px solid var(--color-border);
}

.md-part {
  display: grid;
  grid-template-columns: minmax(0, 1fr) auto auto;
  gap: 10px;
  align-items: center;
  min-height: 40px;
  padding: 6px 0;
  font-size: 13px;
}

.md-part .md-switch {
  grid-column: 3;
}

.md-part + .md-part {
  border-top: 1px dashed var(--color-border);
}

/* Switch: a real checkbox (keyboard, screen reader) with a drawn slider over it. */
.md-switch {
  position: relative;
  display: inline-flex;
  flex: none;
  align-items: center;
  justify-content: center;
  min-width: 44px;
  min-height: 40px;
  cursor: pointer;
}

.md-switch input {
  position: absolute;
  inset: 0;
  width: 100%;
  height: 100%;
  padding: 0;
  margin: 0;
  cursor: pointer;
  opacity: 0;
}

.md-switch span {
  position: relative;
  width: 40px;
  height: 22px;
  background: color-mix(in srgb, var(--color-text-muted) 75%, var(--at-surface));
  border-radius: 999px;
  transition: background 0.15s;
}

.md-switch span::after {
  position: absolute;
  top: 2px;
  left: 2px;
  width: 18px;
  height: 18px;
  content: "";
  background: var(--at-surface);
  border-radius: 50%;
  box-shadow: 0 1px 2px var(--color-shadow);
  transition: left 0.15s;
}

.md-switch input:checked + span {
  background: var(--at-green);
}

.md-switch input:checked + span::after {
  left: 20px;
}

.md-switch.small span {
  width: 32px;
  height: 18px;
}

.md-switch.small span::after {
  width: 14px;
  height: 14px;
}

.md-switch.small input:checked + span::after {
  left: 16px;
}

.md-switch input:focus-visible + span {
  outline: 2px solid var(--at-teal);
  outline-offset: 2px;
}

.md-switch input:disabled {
  cursor: default;
}

.md-switch input:disabled + span {
  opacity: 0.45;
}

.md-fixed {
  padding: 14px 16px;
  font-size: 13px;
  background: var(--color-surface);
  border: 1px solid var(--color-border);
  border-radius: var(--radius-md);
}

.md-fixed ul {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(min(100%, 200px), 1fr));
  gap: 8px 16px;
  padding: 0;
  margin: 10px 0 0;
  list-style: none;
}

@media (max-width: 640px) {
  .md-bar {
    position: static;
  }

  .md-filter {
    flex: 1 1 auto;
  }

  .md-filter button {
    flex: 1;
  }

  .md-all {
    display: none;
  }
}
</style>
