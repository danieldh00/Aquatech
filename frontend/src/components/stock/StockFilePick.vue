<script setup lang="ts">
import { computed, ref, useTemplateRef } from 'vue'

import { fileSize } from '@/api/backups'
import { FILE_ACCEPT, FILE_KINDS, fileProblem, pendingFile, type FileBlock, type PendingFile } from '@/api/stockFiles'
import UiButton from '@/components/ui/UiButton.vue'
import UiSelect from '@/components/ui/UiSelect.vue'

/**
 * Chooses files for one block (Melding: TAK-0677): with the button or dragged onto the box, each with what it is. Nothing is
 * sent here (dragging is an extra for the mouse; the button does the same); the screen uploads them when there is a receipt or freight invoice to keep them with.
 */
const props = defineProps<{ block: FileBlock; label: string; disabled?: boolean }>()
const files = defineModel<PendingFile[]>({ default: () => [] })

const input = useTemplateRef<HTMLInputElement>('input')
const problems = ref<string[]>([])
const dragging = ref(false)
const mine = computed(() => files.value.filter((item) => item.block === props.block))

function add(chosen: FileList | null | undefined): void {
  if (props.disabled || !chosen) return
  const all = Array.from(chosen)
  problems.value = all.map(fileProblem).filter((problem) => problem !== null)
  files.value = [...files.value, ...all.filter((file) => fileProblem(file) === null).map((file) => pendingFile(file, props.block))]
}

function pick(event: Event): void {
  const field = event.target as HTMLInputElement
  add(field.files)
  field.value = ''
}

function drop(event: DragEvent): void {
  dragging.value = false
  add(event.dataTransfer?.files)
}

function setKind(key: string, kind: string): void {
  files.value = files.value.map((item) => (item.key === key ? { ...item, kind } : item))
}

function remove(key: string): void {
  files.value = files.value.filter((item) => item.key !== key)
}
</script>

<template>
  <div
    class="file-pick"
    role="presentation"
    :class="{ 'file-pick--over': dragging }"
    :data-test="`files-pick-${block}`"
    @dragover.prevent="dragging = true"
    @dragleave="dragging = false"
    @drop.prevent="drop"
  >
    <div class="file-pick__head">
      <UiButton
        :disabled="disabled"
        :aria-label="`Bestanden kiezen voor ${label}`"
        @click="input?.click()"
      >
        Bestanden kiezen
      </UiButton>
      <span class="sub">of sleep ze hierheen. PDF, foto of Excel, hoogstens 10 MB.</span>
      <input
        ref="input"
        hidden
        multiple
        type="file"
        :accept="FILE_ACCEPT"
        :aria-label="`Bestanden voor ${label}`"
        @change="pick"
      >
    </div>
    <p
      v-for="problem in problems"
      :key="problem"
      class="problem"
      role="alert"
    >
      {{ problem }}
    </p>
    <ul
      v-if="mine.length > 0"
      class="list"
    >
      <li
        v-for="item in mine"
        :key="item.key"
      >
        <span class="name">{{ item.file.name }} <span class="sub">({{ fileSize(item.file.size) }})</span></span>
        <UiSelect
          class="kind"
          :model-value="item.kind"
          :options="FILE_KINDS[block]"
          :disabled="disabled"
          :aria-label="`Soort van ${item.file.name}`"
          @update:model-value="setKind(item.key, $event)"
        />
        <UiButton
          variant="ghost"
          :disabled="disabled"
          :aria-label="`${item.file.name} weghalen`"
          @click="remove(item.key)"
        >
          Weghalen
        </UiButton>
        <span
          v-if="item.error"
          class="problem problem--row"
          role="alert"
        >Niet bewaard: {{ item.error }}</span>
      </li>
    </ul>
  </div>
</template>

<style scoped>
.file-pick {
  padding: 10px 12px;
  border: 1px dashed var(--color-border);
  border-radius: var(--radius-md);
}

.file-pick--over {
  border-color: var(--color-accent);
  background: var(--color-column);
}

.file-pick__head {
  display: flex;
  flex-wrap: wrap;
  gap: 8px 12px;
  align-items: center;
}

.sub {
  color: var(--color-text-muted);
}

.list {
  display: grid;
  gap: 8px;
  margin: 10px 0 0;
  padding: 0;
  list-style: none;
}

.list li {
  display: flex;
  flex-wrap: wrap;
  gap: 4px 8px;
  align-items: center;
}

.name {
  flex: 1 1 12rem;
  min-width: 0;
  overflow-wrap: anywhere;
}

.kind {
  flex: 0 0 11rem;
  width: 11rem;
}

.problem {
  margin: 8px 0 0;
  color: var(--color-danger);
}

.problem--row {
  flex: 1 1 100%;
  margin: 0;
}
</style>
