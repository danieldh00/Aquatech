<script setup lang="ts">
import { computed, ref, watch } from 'vue'

import { contentImageUrl, savePage, type ContentImage, type ContentView } from '@/api/webshop-content'
import UiButton from '@/components/ui/UiButton.vue'
import { useDirtyBlock } from '@/composables/useUnsavedChanges'

import CheckField from './CheckField.vue'
import {
  BLOCK_LABELS, COLUMN_LABELS, PAGE_TYPE_LABELS, RUBRIEK_LABELS, SLUG_PATTERN, categoryChoices, newBlock, pageForServer, pagePath, startFields,
  type BlockType, type PageBlock, type PageFields, type PageType,
} from './content-model'
import ImagePicker from './ImagePicker.vue'
import PartActions from './PartActions.vue'
import PartStatus from './PartStatus.vue'
import RichText from './RichText.vue'
import TextField from './TextField.vue'
import { usePartActions } from './use-part-actions'
import { rowKey } from '@/utils/row-key'
import { askConfirm, askText } from '@/components/ui/ask-confirm'

/**
 * One page of the shop in the block editor of the old screen: title, address, search engine texts, menu/footer and the
 * blocks (text with a simple layout bar, picture, articles, frequently asked questions, button with text).
 */
const props = defineProps<{ view: ContentView, slug: string, isNew: boolean, kind?: PageType }>()

const emit = defineEmits<{
  adopt: [view: ContentView]
  images: [images: ContentImage[]]
  notify: [message: string, isError?: boolean]
  saved: [slug: string]
  back: []
}>()

interface EditorBlock { uid: number, block: PageBlock }

let nextUid = 0
const wrap = (block: PageBlock): EditorBlock => ({ uid: nextUid++, block })

const slugText = ref(props.slug)
const currentSlug = (): string => slugText.value.trim().toLowerCase()
const stored = computed(() => props.view.pages.find((page) => page.slug === props.slug))
const fields = ref<Omit<PageFields, 'blocks'>>({ title: '', description: '', seoTitle: '', menu: false, footer: true, order: 100, type: 'informatie', rubriek: 'tips', intro: '', cover: '', publishedOn: '', codes: '', categories: '', column: 'over-ons' })
const blocks = ref<EditorBlock[]>([])
const { dirty, markClean } = useDirtyBlock('Pagina', () => [currentSlug(), fields.value, blocks.value.map((entry) => entry.block)])

function load(): void {
  const start = startFields(props.view, props.slug)
  const { blocks: startBlocks, ...rest } = start
  fields.value = props.isNew && props.kind !== undefined && stored.value === undefined ? { ...rest, type: props.kind, column: props.kind === 'informatie' ? rest.column : 'niet' } : rest
  blocks.value = startBlocks.map(wrap)
  markClean()
}
load()

const slugLocked = computed(() => !props.isNew || props.slug === 'over-ons' || props.view.defaults.legal[props.slug] !== undefined)
const choices = computed(() => categoryChoices(props.view))

// The form is inert during a request: what is typed then would be lost or count as saved.
const actions = usePartActions({
  part: () => `page:${currentSlug()}`,
  save: async () => {
    const slug = currentSlug()
    if (!SLUG_PATTERN.test(slug)) throw new Error('slug')
    const view = await savePage(slug, pageForServer({ ...fields.value, blocks: blocks.value.map((entry) => entry.block) }))
    emit('saved', slug)
    return view
  },
  previewPath: () => pagePath(currentSlug(), fields.value.type, fields.value.rubriek),
  adopt: (view) => { emit('adopt', view) },
  notify: (message) => { emit('notify', message) },
  // After saving, the editor keeps its text blocks (and the cursor); the other two bring back another text.
  settled: (action) => { if (action === 'discard' || action === 'revert') load(); else markClean() },
})

watch(() => stored.value?.updated_at, (now, before) => { if (now !== before && !actions.busy.value) load() })

async function act(action: 'save' | 'preview' | 'publish' | 'discard' | 'revert'): Promise<void> {
  if ((action === 'save' || action === 'publish' || action === 'preview') && !SLUG_PATTERN.test(currentSlug())) {
    actions.error.value = 'De naam in het adres bestaat uit 3 tot 60 kleine letters, cijfers en streepjes.'
    return
  }
  // A new page never replaces the draft of an existing page with the same name.
  if (props.isNew && action !== 'discard' && action !== 'revert' && props.view.pages.some((page) => page.slug === currentSlug())) {
    actions.error.value = 'Er bestaat al een pagina met deze naam in het adres. Kies een andere naam of bewerk die pagina.'
    return
  }
  await actions.act(action)
}

async function goBack(): Promise<void> {
  if (dirty.value && !await askConfirm({ title: 'Pagina verlaten', text: 'Deze pagina heeft niet-opgeslagen wijzigingen. Die gaan verloren.', confirm: 'Doorgaan' })) return
  emit('back')
}

/* ---------- blocks ---------- */

function addBlock(type: BlockType): void {
  blocks.value.push(wrap(newBlock(type)))
}

function move(index: number, step: -1 | 1): void {
  const other = index + step
  const list = blocks.value
  const here = list[index]
  const there = list[other]
  if (here === undefined || there === undefined) return
  list[index] = there
  list[other] = here
}

function removeBlock(index: number): void {
  blocks.value.splice(index, 1)
}

/* ---------- text layout ---------- */

const lastEditor = ref<HTMLElement | null>(null)
const showImages = ref(false)

const TOOLBAR: [string, string][] = [
  ['h2', 'Kop'], ['h3', 'Subkop'], ['p', 'Tekst'], ['bold', 'Vet'], ['italic', 'Cursief'], ['ul', 'Lijst'], ['ol', 'Genummerd'],
  ['blockquote', 'Citaat'], ['link', 'Link'], ['unlink', 'Link weg'], ['image', 'Afbeelding'], ['clear', 'Opmaak wissen'],
]

/** The text block typed in last (or the first one); null without a text block. */
function activeEditor(): HTMLElement | null {
  if (lastEditor.value !== null && document.contains(lastEditor.value)) return lastEditor.value
  return document.querySelector<HTMLElement>('.pb-list .sc-editor')
}

/* eslint-disable @typescript-eslint/no-deprecated -- the editable area of the old screen works with execCommand; there is no replacement with undo. */
function format(command: string): void {
  const editor = activeEditor()
  if (editor === null) { emit('notify', 'Voeg eerst een tekstblok toe.', true); return }
  if (command === 'image') { showImages.value = !showImages.value; return }
  editor.focus()
  const blockTags: Record<string, string> = { h2: 'h2', h3: 'h3', p: 'p', blockquote: 'blockquote' }
  const tag = blockTags[command]
  if (tag !== undefined) document.execCommand('formatBlock', false, tag)
  else if (command === 'bold') document.execCommand('bold')
  else if (command === 'italic') document.execCommand('italic')
  else if (command === 'ul') document.execCommand('insertUnorderedList')
  else if (command === 'ol') document.execCommand('insertOrderedList')
  else if (command === 'unlink') document.execCommand('unlink')
  else if (command === 'clear') document.execCommand('removeFormat')
  else if (command === 'link') void insertLink(editor)
}

/** Asks the address and turns the selected text into a link; the dialog takes the focus, so the selection is put back. */
async function insertLink(editor: HTMLElement): Promise<void> {
  const selection = window.getSelection()
  const range = selection !== null && selection.rangeCount > 0 ? selection.getRangeAt(0).cloneRange() : null
  const address = await askText({
    title: 'Link toevoegen',
    text: 'Gebruik een adres dat begint met https://, mailto: of tel:',
    label: 'Adres van de link',
    value: 'https://',
    inputmode: 'url',
    confirm: 'Link toevoegen',
  })
  editor.focus()
  if (range !== null) {
    selection?.removeAllRanges()
    selection?.addRange(range)
  }
  if (address === null) return
  if (!/^(https?:\/\/|mailto:|tel:)/i.test(address.trim())) {
    if (address) emit('notify', 'Gebruik een adres dat begint met https://, mailto: of tel:', true)
    return
  }
  document.execCommand('createLink', false, address.trim())
}

function insertImage(id: string): void {
  const editor = activeEditor()
  if (editor === null) return
  editor.focus()
  document.execCommand('insertImage', false, contentImageUrl(id))
  showImages.value = false
}
/* eslint-enable @typescript-eslint/no-deprecated */

function uploadedForText(reference: string): void {
  if (reference.startsWith('media:')) insertImage(reference.slice(6))
}

function setLimit(block: PageBlock, event: Event): void {
  if (block.type === 'products') block.limit = Number((event.target as HTMLInputElement).value) || 6
}

function setOrder(event: Event): void {
  fields.value.order = Number((event.target as HTMLInputElement).value)
}

function addFaq(block: PageBlock): void {
  if (block.type === 'faq') block.items.push({ topic: '', question: '', answer: '' })
}

function removeFaq(block: PageBlock, index: number): void {
  if (block.type === 'faq') block.items.splice(index, 1)
}
</script>

<template>
  <form
    class="sc-form"
    :inert="actions.busy.value"
    autocomplete="off"
    @submit.prevent
  >
    <p>
      <UiButton @click="goBack">
        ← Alle pagina's
      </UiButton>
    </p>
    <PartStatus
      :has-draft="stored?.has_draft ?? false"
      :published-at="stored?.published_at ?? null"
      :is-default="stored === undefined ? false : stored.is_default"
      :is-new="stored === undefined"
    />
    <div class="sc-pair">
      <TextField
        v-model="fields.title"
        label="Titel"
        :max="120"
      />
      <label class="sc-field">
        Naam in het adres
        <input
          v-model="slugText"
          maxlength="60"
          :readonly="slugLocked"
          placeholder="bijv. klantenservice"
          autocomplete="off"
        >
        <span class="sc-hint">Kleine letters, cijfers en streepjes: /{{ pagePath(slugText || 'naam', fields.type, fields.rubriek) }}</span>
      </label>
    </div>
    <div class="sc-pair">
      <label class="sc-field">
        Soort pagina
        <select v-model="fields.type">
          <option
            v-for="(label, key) in PAGE_TYPE_LABELS"
            :key="key"
            :value="key"
          >{{ label }}</option>
        </select>
      </label>
      <label
        v-if="fields.type === 'artikel'"
        class="sc-field"
      >
        Rubriek
        <select v-model="fields.rubriek">
          <option
            v-for="(label, key) in RUBRIEK_LABELS"
            :key="key"
            :value="key"
          >{{ label }}</option>
        </select>
      </label>
      <label
        v-if="fields.type !== 'informatie'"
        class="sc-field"
      >
        Publicatiedatum
        <input
          v-model="fields.publishedOn"
          type="date"
        >
      </label>
    </div>
    <template v-if="fields.type !== 'informatie'">
      <TextField
        v-model="fields.intro"
        label="Inleiding (ook op het overzicht)"
        :max="400"
      />
      <div class="sc-field">
        Omslagafbeelding
        <ImagePicker
          v-model="fields.cover"
          :images="view.images"
          :assets="view.assets"
          optional
          @images="emit('images', $event)"
          @error="emit('notify', $event, true)"
        />
      </div>
      <TextField
        v-model="fields.codes"
        label="Gekoppelde artikelcodes (komma's)"
        :max="600"
      />
      <TextField
        v-model="fields.categories"
        label="Gekoppelde categorieën (namen uit het adres, komma's)"
        :max="600"
      />
    </template>
    <TextField
      v-model="fields.seoTitle"
      label="Titel voor zoekmachines (leeg = de titel hierboven)"
      :max="70"
    />
    <TextField
      v-model="fields.description"
      label="Korte omschrijving (voor zoekmachines)"
      :max="200"
    />
    <div class="sc-pair">
      <CheckField
        v-model="fields.menu"
        label="In het menu"
      />
      <label class="sc-field">
        Tonen in voet
        <select v-model="fields.column">
          <option
            v-for="(label, key) in COLUMN_LABELS"
            :key="key"
            :value="key"
          >{{ label }}</option>
        </select>
      </label>
      <label class="sc-field">
        Volgorde
        <input
          type="number"
          min="0"
          max="999"
          :value="fields.order"
          @input="setOrder"
        >
      </label>
    </div>

    <h3 class="pb-title">
      Inhoud van de pagina
    </h3>
    <p class="sc-muted sc-small">
      Bouw de pagina uit blokken. Met de pijltjes verander je de volgorde; het voorbeeld toont de pagina zoals bezoekers hem straks zien.
    </p>
    <div
      class="sc-toolbar-rich"
      role="toolbar"
      aria-label="Opmaak van het tekstblok waar je in typt"
    >
      <UiButton
        v-for="[command, label] in TOOLBAR"
        :key="command"
        @mousedown.prevent
        @click="format(command)"
      >
        {{ label }}
      </UiButton>
    </div>
    <div
      v-if="showImages"
      class="sc-image-pick"
    >
      <button
        v-for="image in view.images"
        :key="image.id"
        type="button"
        class="sc-pick"
        :title="image.name"
        @mousedown.prevent
        @click="insertImage(image.id)"
      >
        <img
          :src="contentImageUrl(image.id)"
          :alt="image.name"
        >
      </button>
      <ImagePicker
        model-value=""
        :images="[]"
        :assets="[]"
        upload-only
        @images="emit('images', $event)"
        @update:model-value="uploadedForText"
        @error="emit('notify', $event, true)"
      />
    </div>

    <div class="pb-list">
      <p
        v-if="!blocks.length"
        class="sc-muted"
      >
        Nog geen blokken. Voeg hieronder een blok toe.
      </p>
      <section
        v-for="(entry, index) in blocks"
        :key="entry.uid"
        class="pb-block"
      >
        <div class="pb-head">
          <b>{{ BLOCK_LABELS[entry.block.type] }}</b>
          <span class="pb-tools">
            <UiButton
              :disabled="index === 0"
              aria-label="Omhoog"
              @click="move(index, -1)"
            >↑</UiButton>
            <UiButton
              :disabled="index === blocks.length - 1"
              aria-label="Omlaag"
              @click="move(index, 1)"
            >↓</UiButton>
            <UiButton
              variant="danger"
              aria-label="Blok verwijderen"
              @click="removeBlock(index)"
            >Verwijderen</UiButton>
          </span>
        </div>

        <RichText
          v-if="entry.block.type === 'text'"
          v-model="entry.block.html"
          @focused="lastEditor = $event"
        />

        <div
          v-else-if="entry.block.type === 'image'"
          class="pb-fields"
        >
          <div class="sc-field">
            Afbeelding
            <ImagePicker
              v-model="entry.block.image"
              :images="view.images"
              :assets="view.assets"
              optional
              @images="emit('images', $event)"
              @error="emit('notify', $event, true)"
            />
          </div>
          <TextField
            v-model="entry.block.alt"
            label="Beschrijving (voor slechtzienden en zoekmachines)"
          />
          <TextField
            v-model="entry.block.caption"
            label="Bijschrift (zichtbaar onder de afbeelding)"
            :max="200"
          />
          <TextField
            v-model="entry.block.link"
            label="Link (leeg = geen)"
            :max="300"
            hint="Een pad in de shop (bijv. groep/beregening/) of een https-adres."
          />
        </div>

        <div
          v-else-if="entry.block.type === 'products'"
          class="pb-fields"
        >
          <TextField
            v-model="entry.block.title"
            label="Kop (leeg = geen)"
            :max="120"
          />
          <label class="sc-field">
            Welke artikelen
            <select v-model="entry.block.mode">
              <option value="codes">Eigen keuze (artikelcodes)</option>
              <option value="category">Uit een categorie</option>
            </select>
          </label>
          <TextField
            v-if="entry.block.mode === 'codes'"
            v-model="entry.block.codes"
            label="Artikelcodes (gescheiden door komma's, maximaal 12)"
            :max="400"
          />
          <template v-else>
            <label class="sc-field">
              Categorie
              <select v-model="entry.block.category">
                <option value="">Kies een categorie…</option>
                <option
                  v-for="choice in choices"
                  :key="choice.slug"
                  :value="choice.slug"
                >{{ choice.label }}</option>
              </select>
            </label>
            <label class="sc-field">
              Aantal artikelen
              <input
                type="number"
                min="3"
                max="12"
                :value="entry.block.limit"
                @input="setLimit(entry.block, $event)"
              >
            </label>
          </template>
        </div>

        <div
          v-else-if="entry.block.type === 'faq'"
          class="pb-fields"
        >
          <TextField
            v-model="entry.block.title"
            label="Kop (leeg = geen)"
            :max="120"
          />
          <div
            v-for="(item, itemIndex) in entry.block.items"
            :key="rowKey(item)"
            class="pb-faq pb-wide"
          >
            <TextField
              v-model="item.topic"
              label="Onderwerp (optioneel, vragen met hetzelfde onderwerp staan bij elkaar)"
              :max="60"
            />
            <TextField
              v-model="item.question"
              label="Vraag"
              :max="200"
            />
            <label class="sc-field">
              Antwoord
              <textarea
                v-model="item.answer"
                rows="3"
                maxlength="2000"
              />
            </label>
            <UiButton
              variant="danger"
              @click="removeFaq(entry.block, itemIndex)"
            >Vraag verwijderen</UiButton>
          </div>
          <div class="pb-wide">
            <UiButton @click="addFaq(entry.block)">
              Vraag toevoegen
            </UiButton>
          </div>
          <p class="sc-hint pb-wide">
            De vragen komen ook als gestructureerde gegevens (FAQPage) in de pagina, zodat zoekmachines ze kunnen tonen.
          </p>
        </div>

        <div
          v-else
          class="pb-fields"
        >
          <TextField
            v-model="entry.block.title"
            label="Titel"
            :max="120"
          />
          <TextField
            v-model="entry.block.text"
            label="Tekst"
            long
            :max="400"
          />
          <TextField
            v-model="entry.block.button"
            label="Tekst op de knop"
            :max="60"
          />
          <TextField
            v-model="entry.block.link"
            label="Link van de knop"
            :max="300"
            hint="Een pad in de shop (bijv. pagina/contact/) of een https-adres. Zonder link geen knop."
          />
        </div>
      </section>
    </div>
    <div
      class="pb-add"
      role="group"
      aria-label="Blok toevoegen"
    >
      <UiButton
        v-for="(label, type) in BLOCK_LABELS"
        :key="type"
        @click="addBlock(type)"
      >
        + {{ label }}
      </UiButton>
    </div>

    <PartActions
      :has-draft="stored?.has_draft ?? false"
      :can-revert="stored?.can_revert ?? false"
      :busy="actions.busy.value"
      :error="actions.error.value"
      @act="act"
    />
  </form>
</template>
