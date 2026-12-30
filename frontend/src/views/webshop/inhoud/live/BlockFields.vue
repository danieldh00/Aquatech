<script setup lang="ts">
import { inject, useId } from 'vue'

import UiButton from '@/components/ui/UiButton.vue'
import UiHelp from '@/components/ui/UiHelp.vue'

import { rowKey } from '@/utils/row-key'

import CheckField from '../CheckField.vue'
import ImagePicker from '../ImagePicker.vue'
import TextField from '../TextField.vue'
import { asCodes, asItems, asText, copyOf, type BlockField, type Loose } from './editor-blocks'
import { EDITOR_KEY } from './editor-key'
import EditorIcon from './EditorIcon.vue'
import ProductPicker from './ProductPicker.vue'

/**
 * The fields of a block in the settings panel, drawn from their description (editor-blocks.ts). A list of items, such as
 * banners or questions, uses this component once more for the fields of each item.
 */
const props = defineProps<{ fields: BlockField[], data: Loose, path?: string, open?: string }>()
const emit = defineEmits<{ change: [path: string, value: unknown] }>()

const editor = inject(EDITOR_KEY)
if (editor === undefined) throw new Error('BlockFields stands outside the page editor')
const { view, setImages, fail, linkChoices, categories } = editor
const listId = useId()

const pathOf = (key: string): string => `${props.path ?? ''}${key}`
const visible = (field: BlockField): boolean => !('when' in field) || field.when === undefined || field.when(props.data)
const nameOf = (item: Loose, one: string, index: number): string => asText(item.title) || asText(item.question) || asText(item.name) || `${one} ${String(index + 1)}`

function setItems(key: string, change: (items: Loose[]) => void): void {
  // The items themselves stay the same objects, so each keeps its row (rowKey) and stays open.
  const items = [...asItems(props.data[key])]
  change(items)
  emit('change', pathOf(key), items)
}

function moveUp(key: string, index: number): void {
  setItems(key, (items) => {
    const [item] = items.splice(index, 1)
    if (item !== undefined) items.splice(index - 1, 0, item)
  })
}

const input = (event: Event): string => (event.target as HTMLInputElement | HTMLSelectElement).value
</script>

<template>
  <template
    v-for="field in fields"
    :key="`${field.kind}-${field.key}`"
  >
    <template v-if="visible(field)">
      <p
        v-if="field.kind === 'hint'"
        class="live-note"
      >
        {{ field.label }}
      </p>
      <TextField
        v-else-if="field.kind === 'text' || field.kind === 'area'"
        :label="field.label"
        :long="field.kind === 'area'"
        :max="field.max"
        :hint="field.hint"
        :model-value="asText(data[field.key])"
        @update:model-value="emit('change', pathOf(field.key), $event)"
      />
      <div
        v-else-if="field.kind === 'link'"
        class="sc-field"
      >
        <UiHelp
          :id="`${listId}-${pathOf(field.key)}-hint`"
          :text="field.hint"
        >
          <label :for="`${listId}-${pathOf(field.key)}`">{{ field.label }}</label>
        </UiHelp>
        <input
          :id="`${listId}-${pathOf(field.key)}`"
          :aria-describedby="field.hint ? `${listId}-${pathOf(field.key)}-hint` : undefined"
          :value="asText(data[field.key])"
          :list="listId"
          maxlength="300"
          placeholder="Kies een pagina of plak een adres"
          autocomplete="off"
          @input="emit('change', pathOf(field.key), input($event))"
        >
      </div>
      <div
        v-else-if="field.kind === 'image'"
        class="sc-field"
      >
        {{ field.label }}
        <ImagePicker
          :model-value="asText(data[field.key])"
          :images="view.images"
          :assets="view.assets"
          :optional="field.optional"
          :label="field.label"
          @images="setImages"
          @error="fail"
          @update:model-value="emit('change', pathOf(field.key), $event)"
        />
      </div>
      <CheckField
        v-else-if="field.kind === 'check'"
        :label="field.label"
        :model-value="data[field.key] === true"
        @update:model-value="emit('change', pathOf(field.key), $event)"
      />
      <div
        v-else-if="field.kind === 'choice'"
        class="live-field"
        role="group"
        :aria-label="field.label"
      >
        <span class="live-label">{{ field.label }}</span>
        <span class="live-choice">
          <button
            v-for="[value, label] in field.options"
            :key="value"
            type="button"
            :aria-pressed="(asText(data[field.key]) || field.options[0]?.[0]) === value"
            @click="emit('change', pathOf(field.key), value)"
          >{{ label }}</button>
        </span>
      </div>
      <label
        v-else-if="field.kind === 'number'"
        class="sc-field"
      >
        {{ field.label }}
        <input
          type="number"
          :min="field.min"
          :max="field.max"
          :value="asText(data[field.key])"
          @change="emit('change', pathOf(field.key), Number(input($event)) || field.min)"
        >
      </label>
      <ProductPicker
        v-else-if="field.kind === 'products'"
        :label="field.label"
        :hint="field.hint"
        :max="field.max"
        :model-value="asCodes(data[field.key])"
        @update:model-value="emit('change', pathOf(field.key), $event)"
      />
      <label
        v-else-if="field.kind === 'category' || field.kind === 'group'"
        class="sc-field"
      >
        {{ field.label }}
        <select
          :value="asText(data[field.key])"
          @change="emit('change', pathOf(field.key), input($event))"
        >
          <option value="">{{ field.kind === 'group' ? 'Geen' : 'Kies een categorie…' }}</option>
          <template v-if="field.kind === 'group'">
            <option
              v-for="(name, slug) in view.groups"
              :key="slug"
              :value="slug"
            >{{ name }}</option>
          </template>
          <template v-else>
            <option
              v-for="choice in categories"
              :key="choice.slug"
              :value="choice.slug"
            >{{ choice.label }}</option>
          </template>
        </select>
      </label>
      <div
        v-else-if="field.kind === 'items'"
        class="live-field"
        role="group"
        :aria-label="field.label"
      >
        <span class="live-label">{{ field.label }}</span>
        <details
          v-for="(item, index) in asItems(data[field.key])"
          :key="rowKey(item)"
          class="live-item"
          :open="open?.startsWith(`${field.key}.${String(index)}.`) || undefined"
        >
          <summary>
            <span>{{ nameOf(item, field.one, index) }}</span>
            <button
              type="button"
              class="live-mini"
              :disabled="index === 0"
              :aria-label="`${nameOf(item, field.one, index)} omhoog`"
              @click.prevent="moveUp(field.key, index)"
            >
              <EditorIcon name="up" />
            </button>
            <button
              type="button"
              class="live-mini"
              :aria-label="`${nameOf(item, field.one, index)} verwijderen`"
              @click.prevent="setItems(field.key, (items) => { items.splice(index, 1) })"
            >
              <EditorIcon name="bin" />
            </button>
          </summary>
          <div class="live-item-fields">
            <BlockFields
              :fields="field.fields"
              :data="item"
              :path="`${pathOf(field.key)}.${String(index)}.`"
              @change="(path, value) => emit('change', path, value)"
            />
          </div>
        </details>
        <UiButton
          v-if="asItems(data[field.key]).length < field.max"
          @click="setItems(field.key, (items) => { items.push(copyOf(field.start)) })"
        >
          {{ field.one }} toevoegen
        </UiButton>
      </div>
    </template>
  </template>
  <datalist
    v-if="fields.some((field) => field.kind === 'link')"
    :id="listId"
  >
    <option
      v-for="choice in linkChoices"
      :key="choice.path"
      :value="choice.path"
    >{{ choice.label }}</option>
  </datalist>
</template>
