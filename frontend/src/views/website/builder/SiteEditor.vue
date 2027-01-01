<script setup lang="ts">
import { computed, provide, ref, useTemplateRef } from 'vue'
import { useRouter } from 'vue-router'

import type { BuilderAction, SitePageBuilder } from '@/api/website-builder'
import { askConfirm } from '@/components/ui/ask-confirm'
import { useDirtyBlock } from '@/composables/useUnsavedChanges'
import { BUILDER_KEY } from '@/page-builder/builder-key'
import { frameDocument } from '@/page-builder/page-frame'
import PageEditor from '@/page-builder/PageEditor.vue'
import { can } from '@/session'

import { siteText } from '../site-text'
import PageContent from './PageContent.vue'
import PagePanel from './PagePanel.vue'
import SiteImageField from './SiteImageField.vue'
import { SITE_BLOCKS } from './site-blocks'
import { useSiteDraft } from './use-site-draft'

/** A page of the website in the page builder (ADR 0196). */
const props = defineProps<{ page: SitePageBuilder }>()

const router = useRouter()
const draft = useSiteDraft(props.page)
const { state } = draft
const { markClean } = useDirtyBlock(props.page.title, () => draft.unsaved.value)
markClean()

const editor = useTemplateRef<InstanceType<typeof PageEditor>>('editor')
const failure = ref<string | null>(null)
const address = computed(() => props.page.address ?? '/')
const mayPublish = can('website.publiceren')

const frame = { source: frameDocument(props.page.styles), title: 'De pagina zoals op de website', above: '.edit-around', still: true }

const status = computed(() => {
  if (state.value.has_draft) return 'Concept opgeslagen'
  if (props.page.is_draft) return 'Pagina is een concept'
  return state.value.live ? 'Alles staat live' : 'Gewone pagina'
})
const publishable = computed(() => !draft.isEmpty.value && (draft.unsaved.value || state.value.has_draft || !state.value.live))

const linkChoices = computed(() => [
  ...props.page.pages.flatMap((entry) => (entry.address === null ? [] : [{ path: encodeURI(entry.address), label: entry.name }])),
  ...props.page.lists.services.map((tile) => ({ path: tile.path, label: `Dienst: ${tile.title}` })),
  ...props.page.lists.projects.map((tile) => ({ path: tile.path, label: `Project: ${tile.title}` })),
])
const text = siteText(linkChoices)

provide(BUILDER_KEY, {
  set: SITE_BLOCKS,
  linkChoices,
  linkError: (link) => (link === '' || text.isLink(link) ? null : 'Dit adres werkt niet. Kies een pagina of plak een adres met https://'),
  own: { image: SiteImageField },
  text,
  fail: (message) => { failure.value = message },
})

/* ---------- publishing ---------- */

const QUESTIONS = {
  publish: {
    title: 'Pagina uit de paginabouwer tonen',
    text: 'Vanaf nu zien bezoekers deze pagina zoals je hem hier maakt. De teksten en foto\'s in de gewone bewerker tellen dan niet meer voor deze pagina. Je kunt altijd terug bij Pagina.',
    confirm: 'Publiceren',
  },
  discard: { title: 'Concept weggooien', text: 'Alles wat nog niet gepubliceerd is, gaat weg.', confirm: 'Weggooien', danger: true },
  revert: { title: 'Vorige versie terugzetten', text: 'Bezoekers zien meteen weer de vorige versie. Een concept gaat weg.', confirm: 'Terugzetten' },
  off: {
    title: 'Terug naar de gewone pagina',
    text: 'Bezoekers zien meteen weer de pagina uit de gewone bewerker. Wat je hier hebt gemaakt, blijft bewaard.',
    confirm: 'Terug naar de gewone pagina',
  },
}

async function act(action: BuilderAction): Promise<void> {
  // The page is from the page builder already, or no visitor sees it yet.
  const known = action === 'publish' && (state.value.live || props.page.is_draft)
  if (!known && !await askConfirm(QUESTIONS[action])) return
  await editor.value?.run(() => draft.act(action))
}
</script>

<template>
  <PageEditor
    ref="editor"
    v-model:failure="failure"
    :draft="draft"
    :title="page.title"
    back-to="Website"
    :pages="page.pages.map((entry) => ({ value: entry.id, title: `${entry.name}${entry.address === null ? '' : ` (${entry.address})`}` }))"
    :current="page.id"
    :frame="frame"
    :shown="draft.drawn.value"
    :status="status"
    :error="null"
    :may-publish="mayPublish"
    :publishable="publishable"
    :pc-width="1400"
    @back="router.push('/website/paginas')"
    @open="router.push(`/website/paginas/${$event}/bouwer`)"
    @publish="act('publish')"
  >
    <template #default="{ editing }">
      <PageContent
        :key="String(editing)"
        :blocks="editing ? draft.drawn.value : draft.example.value"
        :path="address"
        :footer="page.footer"
        :editing="editing"
      />
    </template>
    <template #panel>
      <PagePanel
        :address="address"
        :site="page.site"
        :form-path="`/website/paginas/${page.id}`"
        :is-draft="page.is_draft"
        :state="state"
        :may-publish="mayPublish"
        @act="act"
      />
    </template>
  </PageEditor>
</template>
