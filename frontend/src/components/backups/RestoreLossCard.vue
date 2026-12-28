<script setup lang="ts">
import { computed, ref, watch } from 'vue'

import { downloadRestoreLoss, fetchRestoreLoss, type BackupHostState, type RestoreLoss } from '@/api/backupRestore'
import { moment } from '@/api/backups'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import { useSubmit } from '@/composables/useSubmit'
import { can } from '@/session'
import { formatCents } from '@/utils/money'
import { saveFile } from '@/utils/save-file'

/**
 * After a full restore (Melding: TAK-0539): what was made after the backup and is gone from the app now, per kind, with
 * what to do about it. The server keeps the previous data for seven days; after that there is nothing to compare.
 */
const props = defineProps<{ restore: BackupHostState['restore'] }>()

const loss = ref<RestoreLoss | null>(null)
const loading = useSubmit()
const exporting = useSubmit()
const found = computed(() => (loss.value?.kinds ?? []).filter((kind) => kind.count > 0))

watch(
  () => (can('beheer') && props.restore?.state === 'geslaagd' ? props.restore.finished_at : null),
  async (finished) => {
    loss.value = null
    if (finished !== null) await loading.run(async () => { loss.value = await fetchRestoreLoss() })
  },
  { immediate: true },
)

async function download(): Promise<void> {
  await exporting.run(async () => {
    const file = await downloadRestoreLoss()
    saveFile(file.blob, file.filename)
  })
}
</script>

<template>
  <UiAlert
    v-if="loading.error.value"
    tone="error"
  >
    De vergelijking met de vorige gegevens is niet geladen: {{ loading.error.value }}
  </UiAlert>
  <UiCard
    v-if="loss !== null"
    title="Verloren na het terugzetten"
  >
    <p
      v-if="found.length === 0"
      class="muted"
    >
      Er is niets verloren gegaan bij het terugzetten van {{ moment(loss.restored_at) }}.
    </p>
    <template v-else>
      <p class="muted">
        Dit is gemaakt na de back-up en staat sinds het terugzetten van {{ moment(loss.restored_at) }} niet meer in de app.
        De server bewaart de vorige gegevens zeven dagen: download het overzicht en werk het af.
      </p>
      <details
        v-for="kind in found"
        :key="kind.key"
        class="kind"
      >
        <summary>{{ kind.title }}: {{ kind.count }}</summary>
        <p>{{ kind.advice }}</p>
        <ul>
          <li
            v-for="row in kind.rows"
            :key="row.id"
          >
            {{ [row.label, row.detail, row.amount_cents === null ? '' : formatCents(row.amount_cents), moment(row.at)].filter((part) => part !== '').join(', ') }}
          </li>
        </ul>
        <p
          v-if="kind.count > kind.rows.length"
          class="muted"
        >
          De eerste {{ kind.rows.length }} staan hier, alle {{ kind.count }} staan in het Excel-bestand.
        </p>
      </details>
      <UiAlert
        v-if="exporting.error.value"
        tone="error"
      >
        {{ exporting.error.value }}
      </UiAlert>
      <div class="actions">
        <UiButton
          variant="primary"
          :busy="exporting.busy.value"
          @click="download"
        >
          Exporteer naar Excel
        </UiButton>
      </div>
    </template>
  </UiCard>
</template>

<style scoped>
.muted {
  color: var(--color-text-muted);
}

.kind {
  margin-top: 8px;
}

.kind summary {
  min-height: 24px;
  cursor: pointer;
  color: var(--color-accent);
  font-weight: 600;
}

.kind ul {
  margin: 4px 0 0;
  padding-left: 18px;
  overflow-wrap: anywhere;
}

.actions {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
  justify-content: flex-end;
  margin-top: 12px;
}
</style>
