<script setup lang="ts">
import { computed } from 'vue'

import type { SpecProposal } from '@/api/specifications'
import UiPill from '@/components/ui/UiPill.vue'

/**
 * Line under a field of the block "Specificaties" (Melding: TAK-0631): from which PDF, photo or web page the value comes, how it
 * was converted, and "Controleer" with the reason when it needs a look. The quoted line of the source is the tooltip.
 * `compact` is for the grid: one short line that opens on a click, so a row stays low with a value in every field (Melding: TAK-0641).
 */

const props = defineProps<{ proposal: SpecProposal | undefined; compact?: boolean }>()
const emit = defineEmits<{ choose: [label: string] }>()

const source = computed(() => {
  if (props.proposal === undefined) return ''
  const { kind, source: name, row } = props.proposal
  if (kind === 'web') return row === '' ? '' : `(${row})`
  return `Uit ${kind === 'foto' ? 'foto' : 'PDF'} ${name}${row === '' ? '' : ` (${row})`}.`
})

/** The page of a value from the internet: its address, and the site as the text of the link. */
const page = computed(() => {
  const proposal = props.proposal
  if (proposal?.kind !== 'web' || !proposal.source.startsWith('https://') || !URL.canParse(proposal.source)) return null
  return { address: proposal.source, site: new URL(proposal.source).hostname.replace(/^www\./, '') }
})

const remark = computed(() => {
  const proposal = props.proposal
  if (proposal === undefined) return ''
  if (proposal.status === 'no_choice') return `"${proposal.text}" staat niet in de keuzelijst. Leeg gelaten.`
  if (proposal.status === 'row_unknown') return 'Niet duidelijk welke rij of kolom bij dit artikel hoort. Leeg gelaten.'
  if (proposal.status === 'choose') return 'De bron heeft meer rijen voor dit artikel. Kies er één:'
  if (proposal.doubt !== '') return proposal.doubt
  return proposal.converted ? `Omgerekend uit ${proposal.text}.` : ''
})

const needsLook = computed(() => props.proposal !== undefined && (props.proposal.status !== 'found' || props.proposal.doubt !== ''))
const title = computed(() => (props.proposal === undefined || props.proposal.quote === '' ? undefined : `In de bron: "${props.proposal.quote}"`))
/** The line that always shows in the grid. */
const short = computed(() => {
  if (page.value !== null) return `Van ${page.value.site}`
  return props.proposal?.kind === 'foto' ? 'Uit foto' : props.proposal?.kind === 'web' ? 'Van internet' : 'Uit PDF'
})
const look = computed(() => {
  const status = props.proposal?.status
  return status === 'choose' ? 'Kies' : status === 'found' ? 'Controleer' : 'Leeg gelaten'
})
</script>

<template>
  <component
    :is="compact ? 'details' : 'small'"
    v-if="proposal !== undefined"
    class="spec-source"
    :class="{ 'spec-source--compact': compact }"
    :title="title"
    :name="compact ? 'spec-source' : undefined"
  >
    <summary v-if="compact">
      <UiPill
        v-if="needsLook"
        tone="warning"
      >
        {{ look }}
      </UiPill>
      <template v-else>
        {{ short }}
      </template>
    </summary>
    <UiPill
      v-else-if="needsLook"
      tone="warning"
    >
      {{ look }}
    </UiPill>
    <span v-if="page !== null">Van <a
      :href="page.address"
      target="_blank"
      rel="noopener noreferrer"
    >{{ page.site }}</a></span>
    <span v-if="source !== ''">{{ source }}</span>
    <span v-if="remark !== ''">{{ remark }}</span>
    <button
      v-for="option in proposal.options"
      :key="option.label"
      type="button"
      class="spec-source__option"
      :title="option.quote"
      @click="emit('choose', option.label)"
    >
      {{ option.label }}: {{ option.text }}
    </button>
  </component>
</template>

<style scoped>
.spec-source {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 4px 8px;
  color: var(--color-text-muted);
  overflow-wrap: anywhere;
}

.spec-source__option {
  min-height: 32px;
  padding: 2px 8px;
  border: 1px solid var(--color-border-strong);
  border-radius: 4px;
  background: var(--color-surface);
  color: var(--color-text);
  font: inherit;
  text-align: left;
  cursor: pointer;
}

.spec-source--compact {
  display: block;
  max-width: 220px;
  margin-top: 4px;
  font-size: smaller;
  white-space: normal;
}

/* Wider than a narrow column, so the reason does not become a tall strip. */
.spec-source--compact[open] {
  width: 220px;
}

.spec-source--compact > summary {
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
  cursor: pointer;
}

.spec-source--compact > :not(summary) {
  display: block;
  margin-top: 4px;
}
</style>
