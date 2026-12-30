<script setup lang="ts">
import { computed } from 'vue'

import type { Right, RightsCatalogue } from '@/api/team'
import { neededBy } from '@/utils/rights'
import { actionsOf, backToRole, isAdmin, isLockedFor, keysOfDomain, levelOf, mobileOf, shortLabel, withLevel, withRight } from '@/utils/role-rights'

import RightDifference from './RightDifference.vue'
import UiHelp from '@/components/ui/UiHelp.vue'

/** Domains by group with a level, extra actions and the mobile app per domain (option A, Melding: TAK-0338). */
const props = withDefaults(defineProps<{ catalogue: RightsCatalogue; role?: readonly string[] | null }>(), { role: null })

const rights = defineModel<string[]>({ required: true })

const levels = computed(() => [['', 'Geen'], ...Object.entries(props.catalogue.levels)] as [string, string][])

const groups = computed(() =>
  Object.entries(props.catalogue.groups).map(([key, label]) => ({
    key,
    label,
    rows: props.catalogue.domains
      .filter((domain) => domain.group === key)
      .map((domain) => {
        const level = levelOf(domain.key, rights.value, props.catalogue)
        const view = props.catalogue.data.find((right) => right.key === `${domain.key}.inzien`)
        return { ...domain, level, locked: isLockedFor(view, rights.value), keys: keysOfDomain(domain.key, props.catalogue), canAct: level === 'bewerken' || level === 'volledig', actions: actionsOf(domain.key, props.catalogue), mobile: mobileOf(domain.key, props.catalogue) }
      }),
  })),
)

/** Users and roles: a right without a level, only for the fixed role Beheerder. */
const adminOnly = computed(() => props.catalogue.data.filter((right) => right.type === 'beheer'))
/** Nothing can be taken from Beheerder. */
const fixed = computed(() => isAdmin(rights.value))

function setLevel(domain: string, level: string): void {
  rights.value = withLevel(domain, level, rights.value, props.catalogue)
}

function toggle(right: Right, on: boolean): void {
  rights.value = withRight(right.key, on, rights.value, props.catalogue)
}

function reset(keys: string[]): void {
  rights.value = backToRole(keys, rights.value, props.role ?? [], props.catalogue)
}

function hintOf(action: Right, canAct: boolean): string {
  if (isLockedFor(action, rights.value)) return `${action.description} Alleen Beheerder.`
  return canAct ? action.description : `${action.description} Kan vanaf niveau Bewerken.`
}

/** Another chosen action needs this one ("Goedkeuren" needs "Alle plannen"). */
function isNeeded(right: Right): boolean {
  return neededBy(right.key, rights.value, props.catalogue.data).length > 0
}
</script>

<template>
  <div class="rm">
    <div
      class="rm-row rm-head"
      aria-hidden="true"
    >
      <span>Domein</span>
      <span>Niveau en extra acties</span>
      <span>Mobiel</span>
    </div>
    <section
      v-for="group in groups"
      :key="group.key"
      :aria-labelledby="`rm-${group.key}`"
    >
      <h3
        :id="`rm-${group.key}`"
        class="rm-group"
      >
        {{ group.label }}
      </h3>
      <template v-if="group.key === 'beheer'">
        <div
          v-for="right in adminOnly"
          :key="right.key"
          class="rm-row"
        >
          <div class="rm-name">
            <UiHelp :text="right.description">
              <b>{{ right.label }}</b>
            </UiHelp>
          </div>
          <span class="rm-locked">🔒 Alleen Beheerder</span>
        </div>
      </template>
      <div
        v-for="row in group.rows"
        :key="row.key"
        class="rm-row"
        :data-domain="row.key"
      >
        <div class="rm-name">
          <UiHelp
            :id="`rm-${row.key}-hint`"
            :text="row.description"
          >
            <b>{{ row.label }}</b>
          </UiHelp>
          <RightDifference
            :name="row.label"
            :keys="row.keys"
            :rights="rights"
            :role="role"
            @reset="reset(row.keys)"
          />
        </div>
        <span
          v-if="row.locked"
          class="rm-locked"
        >🔒 Alleen Beheerder</span>
        <div
          v-if="!row.locked"
          class="rm-levels"
          role="radiogroup"
          :aria-label="`Niveau ${row.label}`"
          :aria-describedby="`rm-${row.key}-hint`"
        >
          <label
            v-for="[level, label] in levels"
            :key="level"
            :class="{ on: row.level === level, none: level === '' }"
          >
            <input
              type="radio"
              :name="`niveau-${row.key}`"
              :value="level"
              :checked="row.level === level"
              :disabled="fixed"
              @change="setLevel(row.key, level)"
            >{{ label }}
          </label>
        </div>
        <div
          v-if="!row.locked"
          class="rm-actions"
        >
          <label
            v-for="action in row.actions"
            :key="action.key"
            class="rm-chip"
            :class="{ on: rights.includes(action.key), off: !row.canAct || isLockedFor(action, rights) }"
            :title="hintOf(action, row.canAct)"
          >
            <input
              type="checkbox"
              :name="action.key"
              :checked="rights.includes(action.key)"
              :disabled="fixed || !row.canAct || isLockedFor(action, rights) || isNeeded(action)"
              @change="toggle(action, ($event.target as HTMLInputElement).checked)"
            ><span aria-hidden="true">{{ isLockedFor(action, rights) ? '🔒' : rights.includes(action.key) ? '✓' : '+' }}</span> {{ shortLabel(action) }}
          </label>
        </div>
        <label
          v-if="row.mobile && !row.locked"
          class="rm-mobile"
        >
          <input
            type="checkbox"
            :name="row.mobile.key"
            :aria-label="row.mobile.label"
            :checked="rights.includes(row.mobile.key)"
            :disabled="fixed || row.level === ''"
            @change="toggle(row.mobile, ($event.target as HTMLInputElement).checked)"
          >
          <span
            class="rm-mobile__text"
            aria-hidden="true"
          >Mobiel</span>
        </label>
      </div>
    </section>
  </div>
</template>

<style scoped>
.rm-row {
  display: grid;
  grid-template-columns: minmax(0, 1fr) 294px 52px;
  gap: 8px 14px;
  align-items: center;
  padding: 10px 0;
  border-top: 1px solid var(--color-border);
}

.rm-head {
  padding-top: 0;
  border-top: 0;
  font-size: 0.75rem;
  font-weight: 600;
  letter-spacing: 0.04em;
  text-transform: uppercase;
  color: var(--color-text-muted);
}

.rm-group {
  margin: 18px 0 8px;
  font-size: 0.75rem;
  font-weight: 700;
  letter-spacing: 0.06em;
  text-transform: uppercase;
  color: var(--color-text-muted);
}

.rm-locked {
  color: var(--color-text-muted);
  font-size: 0.875rem;
}

.rm-levels {
  display: grid;
  grid-template-columns: 58px 62px 86px 86px;
  border: 1px solid var(--color-border);
  border-radius: 8px;
}

.rm-levels label:first-child {
  border-radius: 7px 0 0 7px;
}

.rm-levels label:last-child {
  border-radius: 0 7px 7px 0;
}

.rm-levels label {
  position: relative;
  display: flex;
  align-items: center;
  justify-content: center;
  min-height: 34px;
  font-size: 0.8125rem;
  font-weight: 600;
  color: var(--color-text-muted);
  cursor: pointer;
}

.rm-levels label + label {
  border-left: 1px solid var(--color-border);
}

.rm-levels label.on {
  color: var(--color-accent-text);
  background: var(--at-navy);
}

.rm-levels label.on.none {
  color: var(--color-text);
  background: var(--color-border);
}

/* The real control covers its label: clickable and focusable, but not drawn. */
.rm-levels input,
.rm-chip input {
  position: absolute;
  inset: 0;
  width: 100%;
  height: 100%;
  margin: 0;
  cursor: inherit;
  opacity: 0;
}

.rm-levels label:focus-within,
.rm-chip:focus-within {
  outline: 2px solid var(--color-accent);
  outline-offset: -2px;
}

/* Below the levels: next to the Beheer menu and the side column there is no room for one more column. */
.rm-actions {
  grid-row: 2;
  grid-column: 2 / -1;
  display: flex;
  flex-wrap: wrap;
  gap: 6px;
}

.rm-actions:empty {
  display: none;
}

.rm-chip {
  position: relative;
  display: inline-flex;
  gap: 4px;
  align-items: center;
  min-height: 28px;
  padding: 2px 11px;
  border: 1px solid var(--color-border);
  border-radius: 999px;
  font-size: 0.8125rem;
  white-space: nowrap;
  cursor: pointer;
}

.rm-chip.on {
  border-color: var(--at-green);
  color: var(--at-green-dark);
  background: var(--at-green-soft);
  font-weight: 600;
}

.rm-chip.off {
  border-style: dashed;
  color: var(--color-text-muted);
  cursor: not-allowed;
}

.rm-mobile {
  grid-row: 1;
  grid-column: 3;
  display: flex;
  gap: 8px;
  align-items: center;
  justify-content: center;
}

.rm-mobile input {
  width: 24px;
  height: 24px;
  margin: 0;
  accent-color: var(--color-accent);
}

.rm-mobile__text {
  display: none;
}

@media (width <= 1180px) {
  .rm-head {
    display: none;
  }

  .rm-row {
    grid-template-columns: minmax(0, 1fr) auto;
  }

  .rm-levels,
  .rm-actions {
    grid-row: auto;
    grid-column: 1 / -1;
  }

  .rm-levels {
    grid-template-columns: 1fr 1fr 1.25fr 1.25fr;
    max-width: 420px;
  }

  .rm-levels label {
    min-height: 40px;
  }

  .rm-mobile {
    grid-row: 1;
    grid-column: 2;
  }

  .rm-mobile__text {
    display: inline;
    font-size: 0.8125rem;
    color: var(--color-text-muted);
  }
}
</style>
