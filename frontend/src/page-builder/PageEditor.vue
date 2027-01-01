<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, onMounted, ref, shallowRef, useTemplateRef, inject } from 'vue'

import { ApiError } from '@/api/errors'
import UiButton from '@/components/ui/UiButton.vue'
import UiDialog from '@/components/ui/UiDialog.vue'

import './editor.css'
import BlockPalette from './BlockPalette.vue'
import BlockSettings from './BlockSettings.vue'
import BlockTree from './BlockTree.vue'
import { kindOf, MAX_BLOCKS } from './blocks'
import { BUILDER_KEY } from './builder-key'
import EditorIcon from './EditorIcon.vue'
import type { IconName } from './icons'
import LivePage from './LivePage.vue'
import { DEVICES, type Device, type PageFrame } from './page-frame'
import RichBar from './RichBar.vue'
import type { BuilderDraft } from './use-blocks'

/**
 * The page builder (ADR 0177, ADR 0196), the same for the shop and the website: on the left the panel, on the right the page (default
 * slot). The bar on top has the choice of page, undo and redo, the screen width, the example and publishing. Every change is saved as
 * a draft by itself. On a phone the panel is a sheet above four buttons at the bottom. What differs per part comes from the screen
 * around it: the blocks (BUILDER_KEY), the draft, the page itself and the panel "Pagina" (slot `panel`).
 */
const props = withDefaults(defineProps<{
  draft: BuilderDraft
  title: string
  /** Name of the screen that the cross goes to. */
  backTo: string
  /** Every page to choose from, and the one that is open. */
  pages: { value: string, title: string }[]
  current: string
  frame: PageFrame
  /** What the page shows, to measure the places of the blocks again. */
  shown: unknown
  /** The line in the bar when everything is saved. */
  status: string
  /** An error of the part itself, such as a page that cannot be drawn. */
  error: string | null
  /** An error of something that was chosen in the panel. */
  failure: string | null
  mayPublish: boolean
  publishable: boolean
  hiddenGroups?: readonly string[]
  /** Width of the page on the screen "Pc". */
  pcWidth?: number
}>(), { hiddenGroups: () => [], pcWidth: DEVICES.pc[1] })

const emit = defineEmits<{
  publish: []
  back: []
  open: [page: string]
  'update:failure': [message: string | null]
}>()
defineSlots<{ default: (scope: { editing: boolean }) => unknown, panel: () => unknown }>()

const builder = inject(BUILDER_KEY)
if (builder === undefined) throw new Error('PageEditor needs the blocks of a part')
const { set } = builder

const { blocks, selected } = props.draft

const message = computed(() => {
  const error = props.failure ?? props.draft.saveError.value ?? props.error
  if (error !== null) return { text: error, error: true }
  return { text: props.draft.saving.value || props.draft.unsaved.value ? 'Concept opslaan…' : props.status, error: false }
})

/** Goes to another page or screen; the draft is saved first. When that fails, the screen asks. */
async function leave(where: 'back' | 'open', page = ''): Promise<void> {
  live.value?.leaveText()
  await props.draft.save()
  if (where === 'back') emit('back')
  else emit('open', page)
}

/* ---------- panel ---------- */

type Tab = 'blocks' | 'tree' | 'settings' | 'page'
const TABS: [Tab, string, IconName][] = [['blocks', 'Blokken', 'plus'], ['tree', 'Opbouw', 'layers'], ['settings', 'Instellingen', 'cog'], ['page', 'Pagina', 'page']]

const phoneQuery = window.matchMedia('(max-width: 820px)')
const narrow = ref(phoneQuery.matches)
const tab = ref<Tab>('blocks')
/** On a phone: the sheet is open. */
const sheet = ref(false)
const editing = ref(true)
const device = ref<Device>(narrow.value ? 'phone' : 'pc')
const live = useTemplateRef<InstanceType<typeof LivePage>>('live')

const setNarrow = (event: MediaQueryListEvent): void => {
  narrow.value = event.matches
  if (!event.matches && tab.value === 'tree') tab.value = 'blocks'
}

/** On a wide screen the list of blocks stands below the palette, so there are three tabs. */
const tabs = computed(() => (narrow.value ? TABS : TABS.filter(([key]) => key !== 'tree')))

function openTab(next: Tab): void {
  sheet.value = !(narrow.value && sheet.value && tab.value === next)
  tab.value = next
  if (next !== 'blocks') insertAt.value = null
}

/* ---------- blocks ---------- */

/** The place of the plus that was chosen last; the next block goes there. */
const insertAt = ref<number | null>(null)
/** The field a click on a picture opens in the panel. */
const openPath = ref<string>()
const block = computed(() => props.draft.find(selected.value))
const used = computed(() => blocks.value.map((entry) => entry.type))

function select(uid: number | null, picture?: string): void {
  if (uid === null && selected.value === null) return
  selected.value = uid
  insertAt.value = null
  openPath.value = picture
  if (uid === null) {
    if (tab.value === 'settings') tab.value = 'blocks'
  } else if (!narrow.value || picture !== undefined) {
    tab.value = 'settings'
    if (picture !== undefined) sheet.value = true
  }
}

function add(type: string, place: number | null = insertAt.value): void {
  if (live.value?.wasDragged() === true && place === null) return
  const added = props.draft.add(type, place ?? undefined)
  insertAt.value = null
  sheet.value = false
  if (added === null) return
  if (!narrow.value) tab.value = 'settings'
  void live.value?.reveal(added.uid)
}

function dragNew(event: PointerEvent, type: string): void {
  live.value?.startDrag(event, kindOf(set, type).label, (place) => { add(type, place) })
}

function insert(place: number): void {
  selected.value = null
  tab.value = 'blocks'
  sheet.value = true
  insertAt.value = place
}

function choose(uid: number): void {
  select(uid)
  if (narrow.value) sheet.value = false
  void live.value?.reveal(uid)
}

function actOnBlock(action: 'settings' | 'copy' | 'remove'): void {
  const uid = selected.value
  if (uid === null) return
  if (action === 'settings') {
    tab.value = 'settings'
    sheet.value = true
  } else if (action === 'copy') {
    props.draft.copy(uid)
    if (selected.value !== null) void live.value?.reveal(selected.value)
  } else {
    props.draft.remove(uid)
    if (tab.value === 'settings') tab.value = 'blocks'
  }
}

/* ---------- typing on the page ---------- */

const richArea = shallowRef<HTMLElement | null>(null)
/** The address of a link or a picture is being chosen: the text on the page keeps waiting for the cursor. */
const asking = ref(false)

function setRich(area: HTMLElement | null): void {
  if (!asking.value) richArea.value = area
}

function release(): void {
  if (!asking.value) props.draft.release()
}

/* ---------- actions ---------- */

const busy = ref(false)

/** Runs an action of the bar or the panel; only one at a time. */
async function run(action: () => Promise<unknown>): Promise<void> {
  if (busy.value) return
  emit('update:failure', null)
  busy.value = true
  try {
    live.value?.leaveText()
    await nextTick()
    await action()
  } catch (error) {
    emit('update:failure', error instanceof ApiError ? error.userMessage : error instanceof Error ? error.message : 'Er ging iets mis.')
  } finally {
    busy.value = false
  }
}
defineExpose({ run })

/* ---------- keys ---------- */

function onKeydown(event: KeyboardEvent): void {
  const key = event.key.toLowerCase()
  if (!(event.ctrlKey || event.metaKey) || (key !== 'z' && key !== 'y') || document.querySelector('dialog[open]') !== null) return
  event.preventDefault()
  if (key === 'y' || event.shiftKey) props.draft.redo()
  else props.draft.undo()
}

onMounted(() => {
  window.addEventListener('keydown', onKeydown)
  phoneQuery.addEventListener('change', setNarrow)
})
onBeforeUnmount(() => {
  window.removeEventListener('keydown', onKeydown)
  phoneQuery.removeEventListener('change', setNarrow)
})
</script>

<template>
  <div class="live-editor">
    <header class="live-bar">
      <h1 class="live-hidden">
        Pagina bewerken: {{ title }}
      </h1>
      <template v-if="editing">
        <button
          type="button"
          class="live-bar-button"
          :aria-label="`Terug naar ${backTo}`"
          :title="`Terug naar ${backTo}`"
          @click="leave('back')"
        >
          <EditorIcon name="close" />
        </button>
        <select
          class="live-bar-pages"
          aria-label="Pagina"
          :value="current"
          @change="leave('open', ($event.target as HTMLSelectElement).value)"
        >
          <option
            v-for="entry in pages"
            :key="entry.value"
            :value="entry.value"
          >{{ entry.title }}</option>
        </select>
        <span class="live-bar-set">
          <button
            type="button"
            class="live-bar-button"
            aria-label="Ongedaan maken"
            title="Ongedaan maken (Ctrl+Z)"
            :disabled="!draft.past.value.length"
            @click="draft.undo"
          ><EditorIcon name="undo" /></button>
          <button
            type="button"
            class="live-bar-button"
            aria-label="Opnieuw"
            title="Opnieuw (Ctrl+Y)"
            :disabled="!draft.future.value.length"
            @click="draft.redo"
          ><EditorIcon name="redo" /></button>
        </span>
      </template>
      <button
        v-else
        type="button"
        class="live-bar-button wide"
        @click="editing = true"
      >
        <EditorIcon name="pencil" />Terug naar bewerken
      </button>
      <span
        class="live-bar-set live-devices"
        role="group"
        aria-label="Schermbreedte"
      >
        <button
          v-for="([label], key) in DEVICES"
          :key="key"
          type="button"
          class="live-bar-button"
          :aria-label="label"
          :title="label"
          :aria-pressed="device === key"
          @click="device = key"
        ><EditorIcon :name="key" /></button>
      </span>
      <span
        class="live-status"
        :class="{ error: message.error }"
        role="status"
      >{{ message.text }}</span>
      <template v-if="editing">
        <button
          type="button"
          class="live-bar-button wide"
          aria-label="Voorbeeld"
          title="Voorbeeld"
          @click="live?.leaveText(); editing = false; sheet = false"
        >
          <EditorIcon name="eye" /><span>Voorbeeld</span>
        </button>
        <button
          v-if="mayPublish"
          type="button"
          class="live-bar-button wide publish"
          :disabled="busy || !publishable"
          @click="emit('publish')"
        >
          Publiceren
        </button>
      </template>
    </header>

    <div class="live-work">
      <aside
        v-if="editing"
        class="live-panel"
        :class="{ open: sheet }"
        aria-label="Paneel"
      >
        <nav
          class="live-tabs"
          aria-label="Onderdelen van de editor"
        >
          <button
            v-for="[key, label, icon] in tabs"
            :key="key"
            type="button"
            :aria-pressed="tab === key && (!narrow || sheet)"
            @click="openTab(key)"
          >
            <EditorIcon
              v-if="narrow"
              :name="icon"
            />{{ label }}
          </button>
        </nav>
        <div
          class="live-scroll"
          tabindex="-1"
        >
          <template v-if="tab === 'blocks'">
            <BlockPalette
              :used="used"
              :full="blocks.length >= MAX_BLOCKS"
              :placed="insertAt !== null"
              :narrow="narrow"
              :hidden="hiddenGroups"
              @add="add($event)"
              @drag="dragNew"
            />
          </template>
          <BlockTree
            v-if="tab === 'tree' || (tab === 'blocks' && !narrow)"
            :blocks="blocks"
            :selected="selected"
            @choose="choose"
            @move="draft.moveTo"
          />
          <BlockSettings
            v-if="tab === 'settings'"
            :block="block"
            :open="openPath"
            @change="(field, value) => block && draft.setField(block.uid, field, value)"
            @look="(look) => block && draft.setLook(block.uid, look)"
          />
          <slot
            v-if="tab === 'page'"
            name="panel"
          />
        </div>
      </aside>
      <section
        class="live-view"
        aria-label="De pagina"
      >
        <RichBar
          v-if="editing && richArea"
          :area="richArea"
          @asking="asking = $event"
        />
        <LivePage
          ref="live"
          :frame="frame"
          :blocks="blocks"
          :selected="selected"
          :editing="editing"
          :width="device === 'pc' ? pcWidth : DEVICES[device][1]"
          :shown="shown"
          @select="select"
          @type="draft.typeField"
          @type-page="(field, value) => draft.typePage?.(field, value)"
          @hold="draft.hold"
          @release="release"
          @rich="setRich"
          @move="draft.moveTo"
          @insert="insert"
          @act="actOnBlock"
          @undo="draft.undo"
          @redo="draft.redo"
        >
          <slot :editing="editing" />
        </LivePage>
      </section>
    </div>

    <!-- Closed by the browser itself (Escape twice): the next save asks again. -->
    <UiDialog
      v-if="draft.conflict.value"
      open
      title="Iemand anders heeft deze pagina aangepast"
      @update:open="draft.closeConflict"
    >
      <p>Terwijl jij bezig was, is er een nieuwere versie opgeslagen. Welke versie wil je houden?</p>
      <template #actions>
        <UiButton
          :disabled="busy"
          @click="run(draft.takeTheirs)"
        >
          De andere versie laden
        </UiButton>
        <UiButton
          variant="primary"
          :disabled="busy"
          @click="run(draft.overwrite)"
        >
          Mijn versie bewaren
        </UiButton>
      </template>
    </UiDialog>
  </div>
</template>
