<script setup lang="ts">
import { computed, ref } from 'vue'

import { ApiError } from '@/api/errors'
import { deletePage, type ContentImage, type ContentView } from '@/api/webshop-content'
import UiButton from '@/components/ui/UiButton.vue'
import UiTable from '@/components/ui/UiTable.vue'

import { pagePath, when } from './content-model'
import PageEditor from './PageEditor.vue'

/**
 * Tab "Pagina's": the own pages of the shop (customer service, shipping & returns, …) with their state, and buttons to
 * adjust the default About us and legal pages. Opening a page shows the block editor.
 */
const props = defineProps<{ view: ContentView }>()

const emit = defineEmits<{
  adopt: [view: ContentView]
  images: [images: ContentImage[]]
  notify: [message: string, isError?: boolean]
  editing: [open: boolean]
}>()

const COLUMNS = [
  { key: 'title', label: 'Pagina' },
  { key: 'state', label: 'Stand' },
  { key: 'at', label: 'Laatst' },
  { key: 'actions', label: '' },
] as const

/** The page being edited; `session` keeps the editor mounted when a new page gets its name on the first save. */
const open = ref<{ slug: string, isNew: boolean, session: number } | null>(null)
let sessions = 0

const rows = computed(() => props.view.pages.map((page) => {
  const working = page.draft ?? page.published ?? {}
  const title = typeof working.title === 'string' ? working.title : page.slug
  const state = page.has_draft ? (page.published !== null ? 'Live, met wijzigingen in concept' : 'Alleen concept') : 'Live'
  return { slug: page.slug, title, path: pagePath(page.slug), state, draft: page.has_draft, at: when(page.published_at ?? page.updated_at) }
}))

const hasAbout = computed(() => props.view.pages.some((page) => page.slug === 'over-ons'))
const legalButtons = computed(() => Object.values(props.view.defaults.legal).filter((legal) => !props.view.pages.some((page) => page.slug === legal.slug)))

function edit(slug: string, isNew = false): void {
  open.value = { slug, isNew, session: ++sessions }
  emit('editing', true)
}

function back(): void {
  open.value = null
  emit('editing', false)
}

function saved(slug: string): void {
  if (open.value) open.value = { ...open.value, slug, isNew: false }
}

async function remove(slug: string): Promise<void> {
  if (!window.confirm('Deze pagina helemaal verwijderen, ook de versie die nu live staat?')) return
  try {
    emit('adopt', await deletePage(slug))
    emit('notify', 'Pagina verwijderd')
  } catch (error) {
    emit('notify', error instanceof ApiError ? error.userMessage : 'Verwijderen is mislukt.', true)
  }
}

defineExpose({ back })
</script>

<template>
  <PageEditor
    v-if="open"
    :key="open.session"
    :view="view"
    :slug="open.slug"
    :is-new="open.isNew"
    @adopt="emit('adopt', $event)"
    @images="emit('images', $event)"
    @notify="(message, isError) => emit('notify', message, isError)"
    @saved="saved"
    @back="back"
  />
  <template v-else>
    <p class="sc-muted sc-small">
      Vaste pagina's zoals Klantenservice of Verzending &amp; retour. Een pagina staat op <code>/pagina/&lt;naam&gt;/</code> en kan in het menu en/of de voet komen. Pas na Publiceren zien bezoekers de pagina.
    </p>
    <div class="sc-toolbar">
      <UiButton
        variant="primary"
        @click="edit('', true)"
      >
        Nieuwe pagina
      </UiButton>
      <UiButton
        v-if="!hasAbout"
        @click="edit('over-ons', true)"
      >
        Standaardpagina Over ons aanpassen
      </UiButton>
      <UiButton
        v-for="legal in legalButtons"
        :key="legal.slug"
        @click="edit(legal.slug, true)"
      >
        {{ legal.title }} aanpassen
      </UiButton>
    </div>
    <UiTable
      :columns="COLUMNS"
      :rows="rows"
      :row-key="(row) => row.slug"
      caption="Pagina's van de webshop"
      empty="Nog geen eigen pagina's. De standaardpagina Over ons en de juridische pagina's (voorwaarden, privacy, herroepingsrecht) staan altijd in de webshop."
    >
      <template #cell-title="{ row }">
        <b>{{ row.title }}</b><br><span class="sc-muted sc-small">{{ row.path }}</span>
      </template>
      <template #cell-state="{ row }">
        <span
          class="sc-badge"
          :class="row.draft ? 'draft' : 'live'"
        >{{ row.state }}</span>
      </template>
      <template #cell-actions="{ row }">
        <span class="sc-row-actions">
          <UiButton @click="edit(row.slug)">
            Bewerken
          </UiButton>
          <UiButton
            variant="danger"
            @click="remove(row.slug)"
          >
            Verwijderen
          </UiButton>
        </span>
      </template>
    </UiTable>
  </template>
</template>
