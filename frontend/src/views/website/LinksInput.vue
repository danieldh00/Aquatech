<script setup lang="ts">
import { nextTick, ref, useTemplateRef, watch } from 'vue'

import UiButton from '@/components/ui/UiButton.vue'
import UiInput from '@/components/ui/UiInput.vue'

import { readLinks, writeLinks, type FooterLink } from './footer-links'

/** A list of links to add, change, move and remove. Its value is text with one link per line. */
defineProps<{ id: string, label: string, describedBy?: string, invalid?: boolean }>()
const model = defineModel<string>({ required: true })

let made = 0
const rows = ref<(FooterLink & { key: number })[]>([])
const list = useTemplateRef<HTMLElement>('list')

// Only when the value changes from outside, such as after saving: a row that is still empty stays on the screen.
watch(model, (value) => {
  if (value !== writeLinks(rows.value)) rows.value = readLinks(value).map((link) => ({ ...link, key: made++ }))
}, { immediate: true })

function changed(): void {
  model.value = writeLinks(rows.value)
}

async function add(): Promise<void> {
  rows.value.push({ label: '', path: '', key: made++ })
  await nextTick()
  list.value?.querySelector<HTMLInputElement>('li:last-child input')?.focus()
}

function moveUp(index: number): void {
  const [row] = rows.value.splice(index, 1)
  if (row) rows.value.splice(index - 1, 0, row)
  changed()
}

function remove(index: number): void {
  rows.value.splice(index, 1)
  changed()
}
</script>

<template>
  <div
    :id="id"
    class="links"
    role="group"
    :aria-label="label"
    :aria-describedby="describedBy"
  >
    <ol
      v-if="rows.length > 0"
      ref="list"
    >
      <li
        v-for="(row, index) in rows"
        :key="row.key"
      >
        <UiInput
          v-model="row.label"
          placeholder="Tekst"
          :aria-label="`Tekst van link ${index + 1}`"
          :invalid="invalid && row.label.trim() === ''"
          @update:model-value="changed"
        />
        <UiInput
          v-model="row.path"
          placeholder="/adres"
          inputmode="url"
          :aria-label="`Adres van link ${index + 1}`"
          :invalid="invalid && row.path.trim() === ''"
          @update:model-value="changed"
        />
        <span class="links-buttons">
          <UiButton
            :disabled="index === 0"
            :aria-label="`Link ${index + 1} omhoog`"
            @click="moveUp(index)"
          >
            ↑
          </UiButton>
          <UiButton
            :aria-label="`Link ${index + 1} weghalen`"
            @click="remove(index)"
          >
            ×
          </UiButton>
        </span>
      </li>
    </ol>
    <div>
      <UiButton @click="add">
        Link toevoegen
      </UiButton>
    </div>
  </div>
</template>

<style scoped>
.links,
ol {
  display: grid;
  min-width: 0;
  margin: 0;
  padding: 0;
  grid-template-columns: minmax(0, 1fr);
  gap: 8px;
  list-style: none;
}

li {
  display: grid;
  grid-template-columns: minmax(0, 2fr) minmax(0, 3fr) auto;
  gap: 8px;
}

.links-buttons {
  display: flex;
  gap: 4px;
}

@media (width <= 600px) {
  li {
    grid-template-columns: minmax(0, 1fr) auto;
    padding-bottom: 8px;
    border-bottom: 1px solid var(--color-border);
  }

  li > :nth-child(2) {
    grid-row: 2;
  }
}
</style>
