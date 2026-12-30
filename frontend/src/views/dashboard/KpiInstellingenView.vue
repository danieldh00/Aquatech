<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'

import { ApiError } from '@/api/errors'
import { kpiSettingsPreload, saveKpiSettings, type KpiItem, type KpiSettings } from '@/api/kpis'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiField from '@/components/ui/UiField.vue'
import UiHelp from '@/components/ui/UiHelp.vue'
import UiPageHeader from '@/components/ui/UiPageHeader.vue'
import UiPill from '@/components/ui/UiPill.vue'
import UiSelect from '@/components/ui/UiSelect.vue'
import { useSubmit } from '@/composables/useSubmit'

/**
 * Beheer > KPI's op het dashboard (ADR 0119): choose which KPIs show on the start screen of administrators, in which
 * order (up and down) and over which period the KPIs of a stretch of time count. Saving sends the whole choice at once.
 */
const loaded = ref<KpiSettings | null>(null)
const items = ref<KpiItem[]>([])
const period = ref('maand')
const loading = ref(true)
const loadError = ref<string | null>(null)
const notice = ref<string | null>(null)
const saving = useSubmit()

const periodOptions = computed(() => Object.entries(loaded.value?.periods ?? {}).map(([value, label]) => ({ value, label })))
const periodUsed = computed(() => items.value.some((item) => item.periodic))

function errorText(error: unknown): string {
  return error instanceof ApiError ? error.userMessage : 'Onbekende fout'
}

function fill(data: KpiSettings): void {
  loaded.value = data
  items.value = data.items.map((item) => ({ ...item }))
  period.value = data.period
}

onMounted(async () => {
  try {
    fill(await kpiSettingsPreload.take())
  } catch (error) {
    loadError.value = errorText(error)
  } finally {
    loading.value = false
  }
})

function toggle(item: KpiItem, event: Event): void {
  item.enabled = (event.target as HTMLInputElement).checked
}

function move(index: number, step: -1 | 1): void {
  const target = index + step
  const moved = items.value[index]
  const other = items.value[target]
  if (moved === undefined || other === undefined) return
  items.value.splice(index, 1, other)
  items.value.splice(target, 1, moved)
}

async function submit(): Promise<void> {
  notice.value = null
  const ok = await saving.run(async () => {
    fill(await saveKpiSettings({ items: items.value.map(({ key, enabled }) => ({ key, enabled })), period: period.value }))
  })
  if (ok) notice.value = 'De KPI\'s zijn opgeslagen.'
}
</script>

<template>
  <UiPageHeader
    title="KPI's op het dashboard"
    subtitle="Kies welke KPI's beheerders op het startscherm zien en in welke volgorde. Een KPI van een module die uit staat verschijnt niet."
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
      De KPI's konden niet worden geladen: {{ loadError }}
    </UiAlert>
    <p
      v-if="loading"
      class="muted"
    >
      KPI's laden…
    </p>

    <form
      v-if="!loading && !loadError"
      id="kpi-form"
      class="stack"
      novalidate
      @submit.prevent="submit"
    >
      <UiCard title="KPI's">
        <ul class="kpi-list">
          <li
            v-for="(item, index) in items"
            :key="item.key"
            class="kpi-row"
            :data-key="item.key"
          >
            <UiHelp
              :id="`kpi-${item.key}-hint`"
              :text="item.description"
            >
              <label class="toggle">
                <input
                  type="checkbox"
                  :name="item.key"
                  :aria-describedby="`kpi-${item.key}-hint`"
                  :checked="item.enabled"
                  :disabled="!item.available"
                  @change="toggle(item, $event)"
                >
                <span class="toggle-label">
                  {{ item.title }}
                  <UiPill v-if="item.periodic">periode</UiPill>
                  <UiPill
                    v-if="!item.available"
                    tone="warning"
                  >module uit</UiPill>
                </span>
              </label>
            </UiHelp>
            <span class="move">
              <UiButton
                variant="ghost"
                :aria-label="`${item.title} omhoog`"
                :disabled="index === 0"
                @click="move(index, -1)"
              >↑</UiButton>
              <UiButton
                variant="ghost"
                :aria-label="`${item.title} omlaag`"
                :disabled="index === items.length - 1"
                @click="move(index, 1)"
              >↓</UiButton>
            </span>
          </li>
        </ul>
      </UiCard>

      <UiCard
        v-if="periodUsed"
        title="Periode"
      >
        <UiField
          v-slot="{ id, describedBy, invalid }"
          label="Periode voor de KPI's met een periode"
          hint="Geldt voor de KPI's met het label periode, zoals Gefactureerd."
          :error="saving.fieldError('period')"
        >
          <UiSelect
            :id="id"
            v-model="period"
            :options="periodOptions"
            :described-by="describedBy"
            :invalid="invalid"
          />
        </UiField>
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

.kpi-list {
  display: grid;
  gap: 8px;
  margin: 0;
  padding: 0;
  list-style: none;
}

.kpi-row {
  display: flex;
  gap: 8px;
  align-items: center;
  justify-content: space-between;
}

.move {
  display: flex;
  flex: none;
  gap: 4px;
}

.toggle {
  display: flex;
  gap: 10px;
  align-items: center;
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
</style>
