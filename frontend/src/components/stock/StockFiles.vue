<script setup lang="ts">
import { onMounted, ref } from 'vue'

import { fileSize } from '@/api/backups'
import { ApiError } from '@/api/errors'
import { formatDate } from '@/api/purchasing'
import { deleteStockFile, fetchStockFiles, FILE_BLOCKS, FILE_KINDS, stockFileUrl, uploadStockFiles, type FileBlock, type FileOwner, type PendingFile, type StockFile } from '@/api/stockFiles'
import { askConfirm } from '@/components/ui/ask-confirm'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import { useDirtyBlock } from '@/composables/useUnsavedChanges'
import { can } from '@/session'

import StockFilePick from './StockFilePick.vue'

/**
 * The files of a receipt, purchase order or freight invoice (Melding: TAK-0677): purchase and freight in a block of their own,
 * to download, add and delete. `start` are files that were chosen before there was an owner; they are uploaded right away.
 * A file of a freight invoice shows at its receipts too, but is deleted at Vracht.
 */
const props = withDefaults(defineProps<{ owner: FileOwner; blocks?: readonly FileBlock[]; start?: readonly PendingFile[] }>(), {
  blocks: () => ['inkoop', 'vracht'],
  start: () => [],
})
const emit = defineEmits<{ changed: [] }>()

const files = ref<StockFile[]>([])
const pending = ref<PendingFile[]>([])
const loading = ref(true)
const busy = ref(false)
const error = ref<string | null>(null)
const mayAdd = can('voorraad.bewerken')
const mayDelete = can('voorraad.volledig')
useDirtyBlock('Gekozen bestanden', () => pending.value.map((item) => item.key)).markClean()

function of(block: FileBlock): StockFile[] {
  return files.value.filter((file) => file.block === block)
}

function kindLabel(file: StockFile): string {
  return FILE_KINDS[file.block].find((item) => item.value === file.kind)?.label ?? file.kind
}

function details(file: StockFile): string {
  return [kindLabel(file), fileSize(file.size), formatDate(file.created_at), file.by, file.freight_invoice === null || props.owner.type === 'freight-invoices' ? '' : `vrachtfactuur ${file.freight_invoice}`].filter(Boolean).join(' · ')
}

async function load(): Promise<void> {
  try {
    files.value = await fetchStockFiles(props.owner)
    error.value = null
  } catch (caught) {
    error.value = caught instanceof ApiError ? caught.userMessage : 'Onbekende fout'
  } finally {
    loading.value = false
  }
}

async function upload(chosen: readonly PendingFile[]): Promise<void> {
  if (chosen.length === 0 || busy.value) return
  busy.value = true
  try {
    const sent = new Set(chosen.map((item) => item.key))
    const failed = await uploadStockFiles(props.owner, chosen, (list) => {
      files.value = list
    })
    pending.value = [...pending.value.filter((item) => !sent.has(item.key)), ...failed]
    if (failed.length < chosen.length) emit('changed')
  } finally {
    busy.value = false
  }
}

async function remove(file: StockFile): Promise<void> {
  if (!(await askConfirm({ title: 'Bestand verwijderen?', text: `${file.name} wordt definitief verwijderd.`, confirm: 'Verwijderen', danger: true }))) return
  try {
    await deleteStockFile(file.id)
    emit('changed')
  } catch (caught) {
    error.value = caught instanceof ApiError ? caught.userMessage : 'Onbekende fout'
    return
  }
  await load()
}

onMounted(async () => {
  pending.value = [...props.start]
  await load()
  await upload(pending.value)
})

/** True while a chosen file is not kept yet. */
function waiting(): boolean {
  return pending.value.length > 0
}

defineExpose({ load, waiting })
</script>

<template>
  <div
    class="stock-files"
    :aria-busy="loading || busy ? 'true' : 'false'"
  >
    <UiAlert
      v-if="error"
      tone="error"
    >
      {{ error }}
    </UiAlert>
    <section
      v-for="block in blocks"
      :key="block"
      class="block"
      :data-test="`files-${block}`"
    >
      <h3 v-if="blocks.length > 1">
        {{ FILE_BLOCKS[block] }}
      </h3>
      <p
        v-if="of(block).length === 0"
        class="sub"
      >
        {{ loading ? 'Bestanden laden…' : 'Nog geen bestanden.' }}
      </p>
      <ul
        v-else
        class="list"
      >
        <li
          v-for="file in of(block)"
          :key="file.id"
        >
          <span class="text">
            <a :href="stockFileUrl(file.id)">{{ file.name }}</a>
            <span class="sub">{{ details(file) }}</span>
          </span>
          <UiButton
            v-if="mayDelete && (file.freight_invoice === null || owner.type === 'freight-invoices')"
            variant="ghost"
            :aria-label="`${file.name} verwijderen`"
            @click="remove(file)"
          >
            Verwijderen
          </UiButton>
        </li>
      </ul>
      <template v-if="mayAdd">
        <StockFilePick
          v-model="pending"
          :block="block"
          :label="FILE_BLOCKS[block]"
          :disabled="busy"
        />
        <div
          v-if="pending.some((item) => item.block === block)"
          class="actions"
        >
          <UiButton
            variant="primary"
            :busy="busy"
            :data-test="`files-save-${block}`"
            @click="upload(pending.filter((item) => item.block === block))"
          >
            Bewaren
          </UiButton>
        </div>
      </template>
    </section>
  </div>
</template>

<style scoped>
.stock-files {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(min(100%, 20rem), 1fr));
  gap: 16px;
}

.block {
  display: grid;
  gap: 8px;
  align-content: start;
  min-width: 0;
}

h3 {
  margin: 0;
  font-size: 1rem;
}

.sub {
  margin: 0;
  color: var(--color-text-muted);
}

.list {
  display: grid;
  gap: 8px;
  margin: 0;
  padding: 0;
  list-style: none;
}

.list li {
  display: flex;
  gap: 8px;
  align-items: center;
}

.list .ui-button {
  flex: none;
}

.text {
  display: grid;
  flex: 1;
  min-width: 0;
  overflow-wrap: anywhere;
}

.actions {
  display: flex;
  justify-content: flex-end;
}
</style>
