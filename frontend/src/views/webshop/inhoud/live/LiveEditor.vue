<script setup lang="ts">
import { computed, onMounted, provide, ref, shallowRef, useTemplateRef } from 'vue'
import { useRouter } from 'vue-router'

import type { ContentImage, ContentView } from '@/api/webshop-content'
import { BUILDER_KEY } from '@/page-builder/builder-key'
import { frameDocument } from '@/page-builder/page-frame'
import PageEditor from '@/page-builder/PageEditor.vue'
import { useDirtyBlock } from '@/composables/useUnsavedChanges'
import { can } from '@/session'

import { categoryChoices, pageFields, pagePath, partStatus, PAGE_TYPE_LABELS, TEMPLATE_SLUG } from '../content-model'
import { confirmPartAction } from '../use-part-actions'
import CategoryField from './CategoryField.vue'
import { SHOP_BLOCKS, TEMPLATE_GROUP } from './editor-blocks'
import ImageField from './ImageField.vue'
import PageContent from './PageContent.vue'
import PageSettings from './PageSettings.vue'
import ProductsField from './ProductsField.vue'
import { SHOP_KEY } from './shop-key'
import TextImages from './TextImages.vue'
import { usePageDraft, type ShownPage } from './use-page-draft'

/** A page of the webshop in the page builder (ADR 0177): which pages there are, their blocks, and the panel with the settings of a page. */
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
const { page, part, meta } = draft
const { markClean } = useDirtyBlock(draft.title.value, () => draft.unsaved.value)
markClean()

const editor = useTemplateRef<InstanceType<typeof PageEditor>>('editor')
const failure = ref<string | null>(null)
const fail = (message: string): void => { failure.value = message }

/* ---------- the page in its frame ---------- */

/** The stylesheets: those of the shop, and the marks of the editor (served next to them, no visitor loads that one). */
const STYLES = ['brand.css', 'winkel.css', 'pagina-bewerken.css']

const frame = computed(() => {
  const version = draft.version.value
  return {
    source: version === null ? '' : frameDocument(STYLES.map((name) => `/assets/${name}?v=${encodeURIComponent(version)}`)),
    title: 'De pagina zoals in de webshop',
    above: 'main',
  }
})

/** The page as it is drawn: the example leaves out the blocks that have nothing to show. */
function shownPage(editing: boolean): ShownPage | null {
  if (page.value === null || editing || !('blocks' in page.value.model.page)) return page.value
  const { model } = page.value
  return { ...page.value, model: { ...model, page: { ...model.page, blocks: page.value.model.page.blocks.filter((block) => block.type !== 'empty') } } } as ShownPage
}
const keyOf = (shown: ShownPage, editing: boolean): string => `${String(editing)}-${String(draft.pageEpoch.value)}-${shown.component}-${shown.model.page.kind}`

/* ---------- pages ---------- */

/** A page someone made here: the shop has no standard content for it. */
const isOwnPage = computed(() => props.slug !== null && props.slug !== 'over-ons' && props.slug !== TEMPLATE_SLUG && view.value.defaults.legal[props.slug] === undefined)
const partText = computed(() => (part.value === null ? 'Nog niet aangepast: de shop toont de standaardtekst' : `${partStatus({ ...part.value, isNew: isOwnPage.value }).text}${part.value.has_draft ? '. Er zijn wijzigingen die nog niet live staan.' : ''}`))
const status = computed(() => {
  if (part.value === null) return 'Standaardpagina'
  return part.value.has_draft ? 'Concept opgeslagen' : 'Alles staat live'
})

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
const choices = computed(() => [{ value: '', title: 'Startpagina' }, ...pages.value.map(({ slug, title }) => ({ value: slug, title }))])
const path = computed(() => (props.slug === null ? '' : pagePath(props.slug, meta.value.type, meta.value.rubriek)))
const linkChoices = computed(() => [
  ...pages.value.map((entry) => ({ path: entry.path, label: entry.title })),
  ...Object.entries(view.value.groups).map(([slug, name]) => ({ path: `groep/${slug}/`, label: name })),
  { path: 'planner/', label: 'Beregeningsplanner' },
  { path: 'contact/', label: 'Contact' },
])

const TEXT_BUTTONS = [
  ['h2', 'Kop'], ['h3', 'Subkop'], ['p', 'Tekst'], ['bold', 'Vet'], ['italic', 'Cursief'], ['insertUnorderedList', 'Lijst'], ['insertOrderedList', 'Genummerd'],
  ['blockquote', 'Citaat'], ['link', 'Link'], ['unlink', 'Link weg'], ['image', 'Afbeelding'], ['removeFormat', 'Opmaak wissen'],
] as const

provide(SHOP_KEY, { view, setImages: (images: ContentImage[]) => { adopt({ ...view.value, images }) }, fail, categories: computed(() => categoryChoices(view.value)) })
provide(BUILDER_KEY, {
  set: SHOP_BLOCKS,
  linkChoices,
  own: { image: ImageField, products: ProductsField, category: CategoryField, group: CategoryField },
  text: {
    buttons: () => TEXT_BUTTONS,
    isLink: (link) => /^(https?:\/\/|mailto:|tel:)/i.test(link),
    linkHint: 'Gebruik een adres dat begint met https://, mailto: of tel:',
    images: TextImages,
  },
  fail,
})

/* ---------- publishing ---------- */

const run = async (action: () => Promise<unknown>): Promise<void> => { await editor.value?.run(action) }
const publishable = computed(() => draft.unsaved.value || part.value?.has_draft === true)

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
  if (!await confirmPartAction(action)) return
  await run(() => draft.act(action))
}

onMounted(() => { void draft.refresh() })
</script>

<template>
  <PageEditor
    ref="editor"
    v-model:failure="failure"
    :draft="draft"
    :title="draft.title.value"
    back-to="Webshop-inhoud"
    :pages="choices"
    :current="slug ?? ''"
    :frame="frame"
    :shown="page"
    :status="status"
    :error="draft.previewError.value"
    :may-publish="can('webshop.publiceren')"
    :publishable="publishable"
    :hidden-groups="slug === TEMPLATE_SLUG ? [] : [TEMPLATE_GROUP]"
    @back="router.push('/beheer/webshop/inhoud')"
    @open="router.push($event === '' ? '/beheer/webshop/inhoud/bewerken' : `/beheer/webshop/inhoud/bewerken/${$event}`)"
    @publish="run(() => draft.act('publish'))"
  >
    <template #default="{ editing }">
      <PageContent
        v-for="shown in [shownPage(editing)].filter((entry) => entry !== null)"
        :key="keyOf(shown, editing)"
        :page="shown"
        :editing="editing"
      />
    </template>
    <template #panel>
      <PageSettings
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
    </template>
  </PageEditor>
</template>
