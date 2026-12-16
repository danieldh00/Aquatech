<script setup lang="ts">
import { ref } from 'vue'

import { ApiError } from '@/api/errors'
import { setPickingStatus, type PickingStatus } from '@/api/orderpick'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'

/**
 * The picking status of an order (TAK-0042): "Picken starten" locks the order for edits, "Picken annuleren" unlocks
 * it, "Picken afronden" marks it "Gepickt". Pausing needs nothing: the order stays in picking until it is finished.
 */

const props = defineProps<{ orderId: string; status: PickingStatus | undefined; disabled?: boolean }>()
const emit = defineEmits<{ changed: [status: PickingStatus] }>()

const busy = ref(false)
const error = ref<string | null>(null)

async function run(action: 'start' | 'cancel' | 'finish'): Promise<void> {
  busy.value = true
  error.value = null
  try {
    emit('changed', await setPickingStatus(props.orderId, action))
  } catch (failure) {
    error.value = failure instanceof ApiError ? failure.userMessage : 'Onbekende fout'
  } finally {
    busy.value = false
  }
}
</script>

<template>
  <div class="op-picking">
    <UiAlert
      v-if="error"
      tone="error"
    >
      {{ error }}
    </UiAlert>
    <p
      v-if="status?.status === 'in_picking'"
      class="op-picking-state"
    >
      In picking: de bestelling is vergrendeld voor wijzigingen.
    </p>
    <p
      v-else-if="status?.status === 'picked'"
      class="op-picking-state"
    >
      Gepickt.
    </p>
    <div class="op-picking-actions">
      <UiButton
        v-if="status === undefined || status.status === 'none'"
        :disabled="busy || disabled"
        @click="run('start')"
      >
        Picken starten
      </UiButton>
      <template v-else>
        <UiButton
          v-if="status.status === 'in_picking'"
          :disabled="busy"
          @click="run('finish')"
        >
          Picken afronden
        </UiButton>
        <UiButton
          :disabled="busy"
          @click="run('cancel')"
        >
          Picken annuleren
        </UiButton>
      </template>
    </div>
  </div>
</template>
