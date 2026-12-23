<script setup lang="ts">
import { computed } from 'vue'

import type { Right, RightsCatalogue } from '@/api/team'
import UiCard from '@/components/ui/UiCard.vue'
import { neededBy } from '@/utils/rights'
import { backToRole, isAdmin, isLockedFor, summaryOf, withRight } from '@/utils/role-rights'

import RightDifference from './RightDifference.vue'
import RightSwitch from './RightSwitch.vue'
import RoleRightsMatrix from './RoleRightsMatrix.vue'

/**
 * The rights overview of a role and of a person: a level per domain, sensitive data and a summary in words (ADR 0168,
 * ADR 0171). With `role` (the rights of the role of this person) every difference is labelled.
 */
const props = withDefaults(defineProps<{ catalogue: RightsCatalogue; role?: readonly string[] | null }>(), { role: null })

const rights = defineModel<string[]>({ required: true })

/** Nothing can be taken from Beheerder. */
const fixed = computed(() => isAdmin(rights.value))
const switches = computed(() => props.catalogue.data.filter((right) => right.type === 'gegevens'))
const mobileApp = computed(() => props.catalogue.data.filter((right) => right.type === 'mobiel' && right.domain === null))
const summary = computed(() => summaryOf(rights.value, props.catalogue))

/** Labels of the chosen rights for which this data is needed; then the switch stays on. */
function requiredBy(right: Right): string[] {
  return neededBy(right.key, rights.value, props.catalogue.data)
    .map((key) => props.catalogue.data.find((item) => item.key === key)?.label ?? key)
}

function toggle(right: Right, on: boolean): void {
  rights.value = withRight(right.key, on, rights.value, props.catalogue)
}

function reset(right: Right): void {
  rights.value = backToRole([right.key], rights.value, props.role ?? [], props.catalogue)
}
</script>

<template>
  <div class="rp">
    <UiCard>
      <RoleRightsMatrix
        v-model="rights"
        :catalogue="catalogue"
        :role="role"
      />
    </UiCard>
    <div class="rp-side">
      <UiCard title="Gevoelige gegevens">
        <p class="hint">
          Los van de domeinen. Staat een groep uit, dan laat de server die velden weg, ook in exports, pdf's en de mobiele app.
        </p>
        <RightSwitch
          v-for="right in switches"
          :key="right.key"
          :right="right"
          :checked="rights.includes(right.key)"
          :disabled="fixed || isLockedFor(right, rights) || requiredBy(right).length > 0"
          @change="toggle(right, $event)"
        >
          <span
            v-if="isLockedFor(right, rights)"
            class="hint"
          >🔒 Alleen Beheerder</span>
          <span
            v-else-if="!fixed && requiredBy(right).length > 0"
            class="hint rp-needed"
          >Nodig voor {{ requiredBy(right).join(', ') }}.</span>
          <RightDifference
            :name="right.label"
            :keys="[right.key]"
            :rights="rights"
            :role="role"
            @reset="reset(right)"
          />
        </RightSwitch>
      </UiCard>
      <UiCard title="Mobiele app">
        <RightSwitch
          v-for="right in mobileApp"
          :key="right.key"
          :right="{ ...right, description: `${right.description} Kies per domein bij Mobiel welke schermen erin staan.` }"
          :checked="rights.includes(right.key)"
          :disabled="fixed"
          @change="toggle(right, $event)"
        >
          <RightDifference
            :name="right.label"
            :keys="[right.key]"
            :rights="rights"
            :role="role"
            @reset="reset(right)"
          />
        </RightSwitch>
      </UiCard>
      <UiCard title="Samenvatting">
        <dl class="rp-summary">
          <dt>Mag</dt>
          <dd v-if="summary.may.length === 0">
            Nog niets.
          </dd>
          <dd
            v-for="line in summary.may"
            :key="line.label"
          >
            <i>{{ line.label }}:</i> {{ line.names.join(', ') }}
          </dd>
          <template v-if="summary.mayNot.length > 0">
            <dt>Mag niet openen</dt>
            <dd>{{ summary.mayNot.join(', ') }}</dd>
          </template>
          <template v-if="summary.hidden.length > 0">
            <dt>Ziet niet</dt>
            <dd>{{ summary.hidden.join(', ') }}</dd>
          </template>
        </dl>
        <slot name="summary" />
      </UiCard>
    </div>
  </div>
</template>

<style scoped>
.rp {
  display: grid;
  grid-template-columns: minmax(0, 1fr) 280px;
  gap: 16px;
  align-items: start;
}

.rp-side {
  display: grid;
  gap: 16px;
  align-content: start;
}

.rp-needed,
.rp-side .hint {
  display: block;
  font-size: 0.8125rem;
}

.rp-needed {
  font-style: italic;
}

.rp-summary {
  margin: 0;
}

.rp-summary dt {
  margin-top: 8px;
  font-weight: 600;
}

.rp-summary dd {
  margin: 2px 0 0;
}

@media (width <= 1180px) {
  .rp {
    grid-template-columns: minmax(0, 1fr);
  }
}
</style>
