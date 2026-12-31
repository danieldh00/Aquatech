<script setup lang="ts">
import { computed } from 'vue'

import type { SpecProposal } from '@/api/specifications'
import UiPill from '@/components/ui/UiPill.vue'

/**
 * Line under a field of the block "Specificaties" (Melding: TAK-0631): from which PDF or photo the value comes, how it
 * was converted, and "Controleer" with the reason when it needs a look. The quoted line of the source is the tooltip.
 */

const props = defineProps<{ proposal: SpecProposal | undefined; compact?: boolean }>()

const source = computed(() => {
  if (props.proposal === undefined) return ''
  const { kind, source: name, row } = props.proposal
  return `Uit ${kind === 'foto' ? 'foto' : 'PDF'} ${name}${row === '' ? '' : ` (${row})`}.`
})

const remark = computed(() => {
  const proposal = props.proposal
  if (proposal === undefined) return ''
  if (proposal.status === 'no_choice') return `"${proposal.text}" staat niet in de keuzelijst. Leeg gelaten.`
  if (proposal.status === 'row_unknown') return 'Niet duidelijk welke rij of kolom bij dit artikel hoort. Leeg gelaten.'
  if (proposal.doubt !== '') return proposal.doubt
  return proposal.converted ? `Omgerekend uit ${proposal.text}.` : ''
})

const needsLook = computed(() => props.proposal !== undefined && (props.proposal.status !== 'found' || props.proposal.doubt !== ''))
const title = computed(() => (props.proposal === undefined || props.proposal.quote === '' ? undefined : `In de bron: "${props.proposal.quote}"`))
</script>

<template>
  <small
    v-if="proposal !== undefined"
    class="spec-source"
    :class="{ 'spec-source--compact': compact }"
    :title="title"
  >
    <UiPill
      v-if="needsLook"
      tone="warning"
    >
      Controleer
    </UiPill>
    <span>{{ source }}</span>
    <span v-if="remark !== ''">{{ remark }}</span>
  </small>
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

.spec-source--compact {
  max-width: 220px;
  margin-top: 4px;
  white-space: normal;
}
</style>
