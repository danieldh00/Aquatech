<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, onMounted, provide, ref, shallowRef, useTemplateRef } from 'vue'
import { useRouter } from 'vue-router'

import { ApiError } from '@/api/errors'
import { fetchContent, type ContentImage, type ContentView } from '@/api/webshop-content'
import { askConfirm } from '@/components/ui/ask-confirm'
import UiButton from '@/components/ui/UiButton.vue'
import UiDialog from '@/components/ui/UiDialog.vue'
import { useDirtyBlock } from '@/composables/useUnsavedChanges'
import { can } from '@/session'

import { categoryChoices, pageFields, pagePath, partStatus, PAGE_TYPE_LABELS, TEMPLATE_SLUG } from '../content-model'
import BlockPalette from './BlockPalette.vue'
import BlockSettings from './BlockSettings.vue'
import BlockTree from './BlockTree.vue'
import { BLOCK_KINDS, MAX_BLOCKS, type BlockType } from './editor-blocks'
import { EDITOR_KEY } from './editor-key'
import EditorIcon from './EditorIcon.vue'
import type { IconName } from './icons'
import LivePage from './LivePage.vue'
import { DEVICES, type Device } from './page-frame'
import PageSettings from './PageSettings.vue'
import RichBar from './RichBar.vue'
import { usePageDraft } from './use-page-draft'

/**
 * The live page editor (ADR 0177): on the left the panel, on the right the page of the shop. The bar on top has the choice of
 * page, undo and redo, the screen width, the example and publishing. Every change is saved as a draft by itself. On a
 * phone the panel is a sheet above four buttons at the bottom.
 */
const props = defineProps<{ view: ContentView, slug: string | null }>()
const emit = defineEmits<{ adopt: [view: ContentView] }>()

const router = useRouter()
/** The latest answer of the server. Kept here too, because the draft reads it right after saving. */
const view = shallowRef(props.view)

function adopt(next: ContentView): void {
  view.value = next
  emit('adopt', next)
}

const draft = usePageDraft(props.slug, view, adopt)
const { blocks, selected, page, part, meta } = draft
const { markClean } = useDirtyBlock(draft.title.value, () => draft.unsaved.value)
markClean()

const setImages = (images: ContentImage[]): void => { adopt({ ...view.value, images }) }

/* ---------- messages ---------- */

const failure = ref<string | null>(null)
const status = computed(() => {
  const error = failure.value ?? draft.saveError.value ?? draft.previewError.value
  if (error !== null) return { text: error, error: true }
  if (draft.saving.value || draft.unsaved.value) return { text: 'Concept opslaan…', error: false }
  if (part.value === null) return { text: 'Standaardpagina', error: false }
  return { text: part.value.has_draft ? 'Concept opgeslagen' : 'Alles staat live', error: false }
})
/** A page someone made here: the shop has no standard content for it. */
const isOwnPage = computed(() => props.slug !== null && props.slug !== 'over-ons' && props.slug !== TEMPLATE_SLUG && view.value.defaults.legal[props.slug] === undefined)
const partText = computed(() => (part.value === null ? 'Nog niet aangepast: de shop toont de standaardtekst' : `${partStatus({ ...part.value, isNew: isOwnPage.value }).text}${part.value.has_draft ? '. Er zijn wijzigingen die nog niet live staan.' : ''}`))

function fail(message: string): void {
  failure.value = message
}

const reason = (error: unknown): string => (error instanceof ApiError ? error.userMessage : error instanceof Error ? error.message : 'Er ging iets mis.')

/* ---------- pages ---------- */

const pages = computed(() => {
  const own = view.value.pages.map((entry) => {
    const fields = pageFields(entry.draft ?? entry.published ?? {})
    return { slug: entry.slug, title: entry.slug === TEMPLATE_SLUG ? PAGE_TYPE_LABELS.sjabloon : fields.title || entry.slug, path: pagePath(entry.slug, fields.type, fields.rubriek) }
  })
  const standard = [{ slug: 'over-ons', title: 'Over ons' }, ...Object.values(view.value.defaults.legal)]
    .filter((entry) => !own.some((known) => known.slug === entry.slug))
    .map((entry) => ({ slug: entry.slug, title: entry.title, path: pagePath(entry.slug) }))
  const template = own.some((entry) => entry.slug === TEMPLATE_SLUG) || !own.some((entry) => entry.path.startsWith('beregening/')) ? [] : [{ slug: TEMPLATE_SLUG, title: PAGE_TYPE_LABELS.sjabloon, path: pagePath(TEMPLATE_SLUG, 'sjabloon') }]
  return [...own, ...template, ...standard]
})
const path = computed(() => (props.slug === null ? '' : pagePath(props.slug, meta.value.type, meta.value.rubriek)))
const categories = computed(() => categoryChoices(view.value))
const linkChoices = computed(() => [
  ...pages.value.map((entry) => ({ path: entry.path, label: entry.title })),
  ...Object.entries(view.value.groups).map(([slug, name]) => ({ path: `groep/${slug}/`, label: name })),
  { path: 'planner/', label: 'Beregeningsplanner' },
  { path: 'contact/', label: 'Contact' },
])

provide(EDITOR_KEY, { view, setImages, fail, linkChoices, categories })

/** Goes to another page or back to Webshop-inhoud; the draft is saved first. When that fails, the screen asks. */
async function go(to: string): Promise<void> {
  await draft.save()
  await router.push(to)
}

function choosePage(event: Event): void {
  const slug = (event.target as HTMLSelectElement).value
  void go(slug === '' ? '/beheer/webshop/inhoud/bewerken' : `/beheer/webshop/inhoud/bewerken/${slug}`)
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
const block = computed(() => draft.find(selected.value))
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

function add(type: BlockType, place: number | null = insertAt.value): void {
  if (live.value?.wasDragged() === true && place === null) return
  const added = draft.add(type, place ?? undefined)
  insertAt.value = null
  sheet.value = false
  if (!narrow.value) tab.value = 'settings'
  void live.value?.reveal(added.uid)
}

function dragNew(event: PointerEvent, type: BlockType): void {
  live.value?.startDrag(event, BLOCK_KINDS[type].label, (place) => { add(type, place) })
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
    draft.copy(uid)
    if (selected.value !== null) void live.value?.reveal(selected.value)
  } else {
    draft.remove(uid)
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
  if (!asking.value) draft.release()
}

/* ---------- publishing ---------- */

const busy = ref(false)
const publishable = computed(() => draft.unsaved.value || part.value?.has_draft === true)

/** Runs an action of the bar or the panel; only one at a time. */
async function run(action: () => Promise<unknown>): Promise<void> {
  if (busy.value) return
  failure.value = null
  busy.value = true
  try {
    live.value?.leaveText()
    await nextTick()
    await action()
  } catch (error) {
    fail(reason(error))
  } finally {
    busy.value = false
  }
}

const publish = (): Promise<void> => run(() => draft.act('publish'))

async function actOnPage(action: 'discard' | 'revert' | 'open'): Promise<void> {
  if (action === 'open') {
    // The tab opens at the click, otherwise the browser blocks it.
    const shop = window.open('about:blank', '_blank')
    await run(async () => {
      if (await draft.save()) {
        if (shop !== null) shop.location.href = `/${path.value}?voorbeeld=1`
      } else {
        shop?.close()
      }
    })
    return
  }
  if (action === 'discard' && !await askConfirm({ title: 'Concept weggooien', text: 'Je wijzigingen sinds de laatste publicatie gaan verloren.', confirm: 'Weggooien', danger: true })) return
  await run(() => draft.act(action))
}

/** Loads what someone else saved, in place of the changes made here. */
const takeTheirs = (): Promise<void> => run(async () => {
  adopt(await fetchContent())
  draft.reload()
})
const keepMine = (): Promise<void> => run(() => draft.overwrite())

/* ---------- keys ---------- */

function onKeydown(event: KeyboardEvent): void {
  const key = event.key.toLowerCase()
  if (!(event.ctrlKey || event.metaKey) || (key !== 'z' && key !== 'y') || document.querySelector('dialog[open]') !== null) return
  event.preventDefault()
  if (key === 'y' || event.shiftKey) draft.redo()
  else draft.undo()
}

onMounted(() => {
  void draft.refresh()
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
        Pagina bewerken: {{ draft.title.value }}
      </h1>
      <template v-if="editing">
        <button
          type="button"
          class="live-bar-button"
          aria-label="Terug naar Webshop-inhoud"
          title="Terug naar Webshop-inhoud"
          @click="go('/beheer/webshop/inhoud')"
        >
          <EditorIcon name="close" />
        </button>
        <select
          class="live-bar-pages"
          aria-label="Pagina"
          :value="slug ?? ''"
          @change="choosePage"
        >
          <option value="">Startpagina</option>
          <option
            v-for="entry in pages"
            :key="entry.slug"
            :value="entry.slug"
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
        :class="{ error: status.error }"
        role="status"
      >{{ status.text }}</span>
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
          v-if="can('webshop.publiceren')"
          type="button"
          class="live-bar-button wide publish"
          :disabled="busy || !publishable"
          @click="publish"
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
              :template="slug === TEMPLATE_SLUG"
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
          <PageSettings
            v-if="tab === 'page'"
            :slug="slug"
            :meta="meta"
            :seo="{ title: page?.model.head.title ?? '', description: page?.model.head.description ?? '' }"
            :has-draft="part?.has_draft ?? false"
            :can-revert="part?.can_revert ?? false"
            :may-publish="can('webshop.publiceren')"
            :status="partText"
            @change="(key, value) => draft.setMeta(key, value as never)"
            @act="actOnPage"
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
          :images="view.images"
          @asking="asking = $event"
          @images="setImages"
          @error="fail"
        />
        <LivePage
          ref="live"
          :page="page"
          :blocks="blocks"
          :selected="selected"
          :editing="editing"
          :device="device"
          :page-epoch="draft.pageEpoch.value"
          @select="select"
          @type="draft.typeField"
          @type-page="draft.typePage"
          @hold="draft.hold"
          @release="release"
          @rich="setRich"
          @move="draft.moveTo"
          @insert="insert"
          @act="actOnBlock"
          @undo="draft.undo"
          @redo="draft.redo"
        />
      </section>
    </div>

    <!-- Closed by the browser itself (Escape twice): the next save asks again. -->
    <UiDialog
      v-if="draft.conflict.value"
      open
      title="Iemand anders heeft deze pagina aangepast"
      @update:open="draft.conflict.value = false"
    >
      <p>Terwijl jij bezig was, is er een nieuwere versie opgeslagen. Welke versie wil je houden?</p>
      <template #actions>
        <UiButton
          :disabled="busy"
          @click="takeTheirs"
        >
          De andere versie laden
        </UiButton>
        <UiButton
          variant="primary"
          :disabled="busy"
          @click="keepMine"
        >
          Mijn versie bewaren
        </UiButton>
      </template>
    </UiDialog>
  </div>
</template>
