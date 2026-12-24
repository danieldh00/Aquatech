<script setup lang="ts">
import { computed, ref } from 'vue'
import { useRouter } from 'vue-router'

import { ApiError } from '@/api/errors'
import { deletePage, publishPlaces, type ContentPage, type ContentView, type PlacesAdded } from '@/api/webshop-content'
import { askConfirm } from '@/components/ui/ask-confirm'
import UiButton from '@/components/ui/UiButton.vue'
import UiTable from '@/components/ui/UiTable.vue'
import { can } from '@/session'

import AddPlacesDialog from './AddPlacesDialog.vue'
import { pageFields, pagePath, partStatus, TEMPLATE_SLUG, when } from './content-model'
import PartStatus from './PartStatus.vue'

/**
 * Tab "Plaatsen" (ADR 0178): the place pages of the shop. One template holds what every place shares; a list of names
 * makes a page per place, and all drafts can go live in one go. A place without enough text of its own stays out of
 * search engines, which the list says.
 */
const props = defineProps<{ view: ContentView }>()

const emit = defineEmits<{
  adopt: [view: ContentView]
  notify: [message: string, isError?: boolean]
}>()

const COLUMNS = [
  { key: 'name', label: 'Plaats' },
  { key: 'state', label: 'Stand' },
  { key: 'google', label: 'Google' },
  { key: 'at', label: 'Laatst', sortKey: 'moment' },
  { key: 'actions', label: '' },
] as const

const GOOGLE: Record<NonNullable<ContentPage['google']>, string> = {
  ok: 'Mag in Google',
  short: 'Nog niet in Google: eigen tekst ontbreekt of is korter dan 80 woorden',
  same: 'Nog niet in Google: de eigen tekst lijkt te veel op die van een andere plaats',
}

const router = useRouter()
const adding = ref(false)
const busy = ref(false)

const template = computed(() => props.view.pages.find((page) => page.slug === TEMPLATE_SLUG))
const rows = computed(() => props.view.pages.flatMap((page) => {
  const fields = pageFields(page.draft ?? page.published ?? {})
  if (fields.type !== 'plaats') return []
  const moment = page.published_at ?? page.updated_at ?? ''
  return [{
    slug: page.slug, seen: page.updated_at, name: fields.title, path: pagePath(page.slug, 'plaats'), draft: page.has_draft,
    state: partStatus({ ...page, isNew: true }).live ? 'Live' : page.published !== null ? 'Live, met wijzigingen in concept' : 'Alleen concept',
    google: GOOGLE[page.google ?? 'short'], ready: page.google === 'ok', moment, at: when(page.published_at ?? page.updated_at),
  }]
}).sort((left, right) => left.name.localeCompare(right.name, 'nl')))
const drafts = computed(() => rows.value.filter((row) => row.draft).map((row) => ({ slug: row.slug, seen: row.seen })))

const amount = (count: number): string => (count === 1 ? '1 plaats' : `${String(count)} plaatsen`)

function edit(slug: string): void {
  void router.push(`/beheer/webshop/inhoud/bewerken/${slug}`)
}

function added(answer: PlacesAdded): void {
  adding.value = false
  emit('adopt', answer.view)
  const names = (reason: 'exists' | 'invalid'): string => answer.skipped.filter((entry) => entry.reason === reason).map((entry) => entry.name).join(', ')
  const parts = [`${amount(answer.added)} toegevoegd als concept.`]
  if (names('exists') !== '') parts.push(`Bestond al: ${names('exists')}.`)
  if (names('invalid') !== '') parts.push(`Geen geldige naam (minstens 3 letters of cijfers): ${names('invalid')}.`)
  emit('notify', parts.join(' '), answer.added === 0)
}

/** Runs one action at a time and shows why it failed. */
async function run(action: () => Promise<void>, failed: string): Promise<void> {
  if (busy.value) return
  busy.value = true
  try {
    await action()
  } catch (error) {
    emit('notify', error instanceof ApiError ? error.userMessage : failed, true)
  } finally {
    busy.value = false
  }
}

async function publishAll(): Promise<void> {
  // What the list shows now; a draft that changes while the question is open must not go live unseen.
  const chosen = drafts.value
  if (!await askConfirm({ title: 'Plaatsen publiceren', text: `${amount(chosen.length)} met een concept live zetten in de webshop?`, confirm: 'Publiceren' })) return
  await run(async () => {
    const answer = await publishPlaces(chosen)
    emit('adopt', answer.view)
    const newer = answer.newer === 0 ? '' : ` ${amount(answer.newer)} niet: daar is net nog iets gewijzigd. Bekijk het concept en publiceer opnieuw.`
    emit('notify', `${amount(answer.published)} gepubliceerd.${newer}`, answer.published === 0)
  }, 'Publiceren is mislukt.')
}

async function remove(slug: string, name: string): Promise<void> {
  if (!await askConfirm({ title: 'Plaats verwijderen', text: `De pagina van ${name} helemaal verwijderen, ook uit de webshop?`, confirm: 'Verwijderen', danger: true })) return
  await run(async () => {
    emit('adopt', await deletePage(slug))
    emit('notify', `${name} is verwijderd.`)
  }, 'Verwijderen is mislukt.')
}
</script>

<template>
  <AddPlacesDialog
    v-if="adding"
    @close="adding = false"
    @added="added"
  />
  <section class="sc-block">
    <h2 class="sc-title">
      Sjabloon
    </h2>
    <PartStatus
      :has-draft="template?.has_draft ?? false"
      :published-at="template?.published_at ?? null"
      :is-default="template?.is_default ?? true"
    />
    <p>
      Eén opzet voor alle plaatspagina's. Wat je hier verandert, verandert op elke plaats mee.
    </p>
    <div v-if="can('webshop.bewerken')">
      <UiButton @click="edit(TEMPLATE_SLUG)">
        Sjabloon bewerken
      </UiButton>
    </div>
  </section>
  <p class="sc-muted sc-small">
    Google toont een plaats pas met minstens 80 woorden eigen tekst. Pagina's die alleen in de plaatsnaam verschillen, ziet Google als spam. Bezoekers kunnen een gepubliceerde plaats altijd bekijken.
  </p>
  <div class="sc-toolbar">
    <UiButton
      v-if="can('webshop.bewerken')"
      variant="primary"
      @click="adding = true"
    >
      + Plaatsen toevoegen
    </UiButton>
    <UiButton
      v-if="can('webshop.publiceren') && drafts.length > 0"
      :busy="busy"
      @click="publishAll"
    >
      Alle concepten publiceren ({{ drafts.length }})
    </UiButton>
  </div>
  <UiTable
    :columns="COLUMNS"
    :rows="rows"
    :row-key="(row) => row.slug"
    caption="Plaatspagina's van de webshop"
    empty="Nog geen plaatsen. Voeg er een of meer tegelijk toe."
  >
    <template #cell-name="{ row }">
      <b>{{ row.name }}</b><br><span class="sc-muted sc-small">{{ row.path }}</span>
    </template>
    <template #cell-state="{ row }">
      <span
        class="sc-badge"
        :class="row.draft ? 'draft' : 'live'"
      >{{ row.state }}</span>
    </template>
    <template #cell-google="{ row }">
      <span :class="{ 'sc-muted': !row.ready }">{{ row.google }}</span>
    </template>
    <template #cell-actions="{ row }">
      <span class="sc-row-actions">
        <UiButton
          v-if="can('webshop.bewerken')"
          @click="edit(row.slug)"
        >
          Bewerken
        </UiButton>
        <UiButton
          v-if="can('webshop.volledig')"
          variant="danger"
          @click="remove(row.slug, row.name)"
        >
          Verwijderen
        </UiButton>
      </span>
    </template>
  </UiTable>
</template>
