<script setup lang="ts">
import { computed, ref } from 'vue'

import type { MailTemplateRow } from '@/api/mail-templates'
import ChoiceSwitch from '@/components/ChoiceSwitch.vue'
import MailTemplateForm from '@/components/mail/MailTemplateForm.vue'

/**
 * One mail in Beheer > Mail-opmaak, collapsed by default. A mail with more versions (Handel and Installatie, or a
 * language each) has a switch on top; every version keeps what was typed in it (ADR 0175).
 */

const props = defineProps<{ versions: MailTemplateRow[] }>()
const emit = defineEmits<{ changed: [rows: MailTemplateRow[]] }>()

const details = ref<HTMLDetailsElement | null>(null)
const current = ref(props.versions[0]?.key ?? '')
const options = computed(() => props.versions.map((version) => ({ value: version.key, label: version.variant ?? version.name })))
const custom = computed(() => props.versions.filter((version) => version.custom).map((version) => version.key))

/** Closes the open mail again (the summary also toggles it). */
function collapse(): void {
  if (details.value) details.value.open = false
}
</script>

<template>
  <details
    ref="details"
    class="template"
  >
    <summary>
      <span
        class="chevron"
        aria-hidden="true"
      >▸</span>
      <span class="name">{{ versions[0]?.name }}</span>
      <span
        v-if="custom.length > 0"
        class="badge"
      >Aangepast</span>
    </summary>
    <div class="content">
      <ChoiceSwitch
        v-if="versions.length > 1"
        v-model="current"
        :label="`Versie van ${versions[0]?.name}`"
        :options="options"
        :marked="custom"
        marked-text="aangepast"
      />
      <MailTemplateForm
        v-for="version in versions"
        v-show="version.key === current"
        :key="version.key"
        :template="version"
        @changed="emit('changed', $event)"
        @collapse="collapse"
      />
    </div>
  </details>
</template>

<style scoped>
.template {
  border: 1px solid var(--color-border);
  border-radius: var(--radius-sm);
  background: var(--color-surface, #fff);
}

summary {
  display: flex;
  gap: 10px;
  align-items: center;
  min-height: var(--target-min);
  padding: 0 12px;
  cursor: pointer;
  font-weight: 600;
}

.chevron {
  display: inline-block;
  transition: transform 0.15s;
}

details[open] > summary .chevron {
  transform: rotate(90deg);
}

.badge {
  padding: 2px 8px;
  border-radius: 999px;
  background: var(--color-column);
  font-size: 0.75rem;
  font-weight: 500;
}

.content {
  display: grid;
  gap: 12px;
  padding: 12px;
  border-top: 1px solid var(--color-border);
}
</style>
