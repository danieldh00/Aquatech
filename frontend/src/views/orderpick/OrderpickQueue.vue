<script setup lang="ts">
import { onBeforeUnmount, onMounted } from 'vue'

import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'

import { discardWork, flushQueue, queueState, refreshQueue } from './useOrderpickQueue'

/**
 * "Wacht op verbinding": the picks and counts made without a connection (ADR 0142). They are sent by themselves when the
 * browser is online again or a screen opens (every orderpick screen shows this, through its tabs or its head); work the server refused stays here with the reason and can be thrown away.
 */

function onOnline(): void {
  void flushQueue()
}

onMounted(() => {
  refreshQueue()
  void flushQueue()
  window.addEventListener('online', onOnline)
})
onBeforeUnmount(() => { window.removeEventListener('online', onOnline) })

function label(work: (typeof queueState.items)[number]): string {
  return work.kind === 'pick' ? `Gepickt: ${work.orderNumber}` : `Geteld: ${work.lineName} (${work.quantity})`
}
</script>

<template>
  <UiCard
    v-if="queueState.items.length > 0"
    class="op-queue"
    title="Wacht op verbinding"
  >
    <UiAlert
      v-if="queueState.items.some((work) => work.error === undefined)"
      tone="info"
    >
      Dit wordt automatisch verstuurd zodra er weer verbinding is.
    </UiAlert>
    <ul class="op-lines">
      <li
        v-for="work in queueState.items"
        :key="work.clientId"
        class="op-line"
        :class="{ 'op-line--missing': work.error !== undefined }"
      >
        <span class="op-strong">{{ label(work) }}</span>
        <span
          v-if="work.error"
          class="op-sub"
        >Niet verstuurd: {{ work.error }}</span>
        <span
          v-else
          class="op-sub"
        >Wacht op verbinding</span>
        <UiButton
          v-if="work.error"
          @click="discardWork(work.clientId)"
        >
          Weggooien
        </UiButton>
      </li>
    </ul>
  </UiCard>
</template>
