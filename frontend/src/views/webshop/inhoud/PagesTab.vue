<script setup lang="ts">
import { computed, ref } from 'vue'

import { ApiError } from '@/api/errors'
import { deletePage, type ContentImage, type ContentView } from '@/api/webshop-content'
import UiButton from '@/components/ui/UiButton.vue'
import UiTable from '@/components/ui/UiTable.vue'

import { PAGE_TYPE_LABELS, pagePath, pageTypeOf, when, type PageType } from './content-model'
import PageEditor from './PageEditor.vue'
import { can } from '@/session'
import { askConfirm } from '@/components/ui/ask-confirm'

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
  { key: 'typeLabel', label: 'Soort' },
  { key: 'state', label: 'Stand' },
  { key: 'at', label: 'Laatst' },
  { key: 'actions', label: '' },
] as const

/** The page being edited; `session` keeps the editor mounted when a new page gets its name on the first save. */
const open = ref<{ slug: string, isNew: boolean, session: number, kind?: PageType } | null>(null)
const search = ref('')
const typeFilter = ref<PageType | ''>('')
const stateFilter = ref<'' | 'live' | 'draft'>('')
let sessions = 0

const rows = computed(() => props.view.pages.map((page) => {
  const working = page.draft ?? page.published ?? {}
  const title = typeof working.title === 'string' ? working.title : page.slug
  const state = page.has_draft ? (page.published !== null ? 'Live, met wijzigingen in concept' : 'Alleen concept') : 'Live'
  const type = pageTypeOf(working.type)
  const rubriek = working.rubriek === 'installatiegidsen' || working.rubriek === 'blog' ? working.rubriek : 'tips'
  return { slug: page.slug, title, type, typeLabel: PAGE_TYPE_LABELS[type], path: pagePath(page.slug, type, rubriek), state, draft: page.has_draft, at: when(page.published_at ?? page.updated_at) }
}))

const shown = computed(() => {
  const needle = search.value.trim().toLowerCase()
  return rows.value.filter((row) => (typeFilter.value === '' || row.type === typeFilter.value)
    && (stateFilter.value === '' || (stateFilter.value === 'draft') === row.draft)
    && (needle === '' || `${row.title} ${row.slug}`.toLowerCase().includes(needle)))
})

const hasAbout = computed(() => props.view.pages.some((page) => page.slug === 'over-ons'))
const legalButtons = computed(() => Object.values(props.view.defaults.legal).filter((legal) => !props.view.pages.some((page) => page.slug === legal.slug)))

function edit(slug: string, isNew = false, kind?: PageType): void {
  open.value = { slug, isNew, session: ++sessions, kind }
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
  if (!await askConfirm({ title: 'Pagina verwijderen', text: 'Deze pagina helemaal verwijderen, ook de versie die nu live staat?', confirm: 'Verwijderen', danger: true })) return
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
    :kind="open.kind"
    @adopt="emit('adopt', $event)"
    @images="emit('images', $event)"
    @notify="(message, isError) => emit('notify', message, isError)"
    @saved="saved"
    @back="back"
  />
  <template v-else>
    <p class="sc-muted sc-small">
      Artikelen voor de kennisbank, landingspagina's en vaste informatiepagina's zoals Verzending &amp; retour. Pas na Publiceren zien bezoekers de pagina; een concept is nooit zichtbaar.
    </p>
    <div v-if="can('webshop.bewerken')" class="sc-toolbar">
      <UiButton
        variant="primary"
        @click="edit('', true, 'artikel')"
      >
        + Nieuw artikel
      </UiButton>
      <UiButton @click="edit('', true, 'landing')">
        + Nieuwe landingspagina
      </UiButton>
      <UiButton @click="edit('', true, 'informatie')">
        + Nieuwe informatiepagina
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
    <div class="sc-pair">
      <label class="sc-field">
        Zoeken
        <input
          v-model="search"
          type="search"
          placeholder="Titel of naam in het adres"
        >
      </label>
      <label class="sc-field">
        Soort
        <select v-model="typeFilter">
          <option value="">Alle</option>
          <option
            v-for="(label, key) in PAGE_TYPE_LABELS"
            :key="key"
            :value="key"
          >{{ label }}</option>
        </select>
      </label>
      <label class="sc-field">
        Stand
        <select v-model="stateFilter">
          <option value="">Alle</option>
          <option value="live">Live</option>
          <option value="draft">Concept</option>
        </select>
      </label>
    </div>
    <p class="sc-muted sc-small">
      Pagina Verzenden en retouren: gebruik de koppen (H2) Verzending, Retourneren en Herroepingsrecht. De links onderaan de webshop gaan naar die delen. Het deel Herroepingsrecht vervangt de standaardpagina zodra het modelformulier erin staat en de pagina live is.
    </p>
    <UiTable
      :columns="COLUMNS"
      :rows="shown"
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
          <UiButton v-if="can('webshop.bewerken')" @click="edit(row.slug)">
            Bewerken
          </UiButton>
          <UiButton
            v-if="can('webshop.volledig')"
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
