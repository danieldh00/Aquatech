<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'

import { ApiError } from '@/api/errors'
import { modulesPreload, updateModules, type ModuleSwitch, type ModulesOverview } from '@/api/settings'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiPageHeader from '@/components/ui/UiPageHeader.vue'
import UiPill from '@/components/ui/UiPill.vue'
import { useSubmit } from '@/composables/useSubmit'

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

function toggle(key: string, event: Event): void {
  flags.value = { ...flags.value, [key]: (event.target as HTMLInputElement).checked }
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
    notice.value = 'De modules zijn opgeslagen. Herlaad de pagina om het menu bij te werken.'
  }
}
</script>

<template>
  <UiPageHeader
    title="Modules"
    subtitle="Zet onderdelen van de app aan of uit. Instellingen van een uitgezette module blijven bewaard."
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
      <UiCard
        v-for="group in groups"
        :key="group.key"
        :title="group.label"
      >
        <ul class="modules">
          <li
            v-for="{ module, parts } in group.modules"
            :key="module.key"
          >
            <label class="toggle">
              <input
                type="checkbox"
                :name="module.key"
                :checked="flags[module.key] === true"
                @change="toggle(module.key, $event)"
              >
              <span>
                <span class="toggle-label">
                  {{ module.label }}
                  <UiPill
                    v-if="flags[module.key] === true && !worksNow(module.key)"
                    tone="warning"
                  >werkt niet</UiPill>
                </span>
                <span
                  v-if="module.summary"
                  class="hint"
                >{{ module.summary }}</span>
                <span
                  v-if="needsNote(module)"
                  class="hint"
                >{{ needsNote(module) }}</span>
              </span>
            </label>
            <ul
              v-if="parts.length > 0"
              class="parts"
            >
              <li
                v-for="part in parts"
                :key="part.key"
              >
                <label class="toggle">
                  <input
                    type="checkbox"
                    :name="part.key"
                    :checked="flags[part.key] === true"
                    :disabled="flags[module.key] !== true"
                    @change="toggle(part.key, $event)"
                  >
                  <span>
                    <span class="toggle-label">{{ part.label }}</span>
                    <span
                      v-if="part.summary"
                      class="hint"
                    >{{ part.summary }}</span>
                    <span
                      v-if="needsNote(part)"
                      class="hint"
                    >{{ needsNote(part) }}</span>
                  </span>
                </label>
              </li>
            </ul>
          </li>
        </ul>
      </UiCard>

      <UiAlert
        v-if="saving.error.value"
        tone="error"
      >
        {{ saving.error.value }}
      </UiAlert>
      <div class="actions">
        <UiButton
          variant="primary"
          type="submit"
          :busy="saving.busy.value"
        >
          Opslaan
        </UiButton>
      </div>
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

.actions {
  display: flex;
  justify-content: flex-end;
}

.modules,
.parts {
  display: grid;
  gap: 8px;
  margin: 0;
  padding: 0;
  list-style: none;
}

.parts {
  margin-top: 4px;
  padding-left: 34px;
}

.toggle {
  display: flex;
  gap: 10px;
  align-items: flex-start;
  min-height: var(--target-min);
  padding: 6px 0;
  cursor: pointer;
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
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
  align-items: center;
  font-weight: 500;
}

.toggle .hint {
  display: block;
  font-size: 0.8125rem;
  color: var(--color-text-muted);
}
</style>
