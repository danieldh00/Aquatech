<script setup lang="ts">
import { computed, ref, watch } from 'vue'

import { saveMenu, type ContentImage, type ContentView } from '@/api/webshop-content'
import UiButton from '@/components/ui/UiButton.vue'
import UiHelp from '@/components/ui/UiHelp.vue'
import { useDirtyBlock } from '@/composables/useUnsavedChanges'

import ImagePicker from './ImagePicker.vue'
import {
  applyMove, currentTree, forServer, looseCategories, matchFrom, movesOf, placeCategory, removeAsks, rename,
  type MenuMove, type MenuNode,
} from './menu-model'
import PartActions from './PartActions.vue'
import { usePartActions } from './use-part-actions'
import { askConfirm } from '@/components/ui/ask-confirm'

/**
 * Tab "Menu": the category tree of the shop, as in the old screen. Per heading the categories and subcategories can
 * be renamed, moved, hidden, added and removed, with intro, SEO texts, picture and the shop categories that place
 * products in them. Shop categories that are not in the tree yet can be added in one click.
 */
const props = defineProps<{ view: ContentView }>()

const emit = defineEmits<{
  adopt: [view: ContentView]
  images: [images: ContentImage[]]
  notify: [message: string, isError?: boolean]
}>()

const roots = ref<MenuNode[]>(currentTree(props.view))
const { markClean } = useDirtyBlock('Menu', () => forServer(roots.value))
markClean()

function load(): void {
  roots.value = currentTree(props.view)
  markClean()
}

/** Only a changed menu on the server replaces the tree; saving another part or a new picture keeps the edits. */
watch(() => JSON.stringify(props.view.menu), load)

// The form is inert during a request: what is typed then would be lost or count as saved.
const actions = usePartActions({
  part: () => 'menu',
  save: () => saveMenu(forServer(roots.value)),
  previewPath: () => '',
  adopt: (view) => { emit('adopt', view) },
  notify: (message) => { emit('notify', message) },
  settled: load,
})

interface Row { node: MenuNode, path: number[], depth: number }

/** The visible rows: every heading and, below an open category, its subcategories. */
const rows = computed<Row[]>(() => {
  const list: Row[] = []
  const visit = (nodes: MenuNode[], path: number[]): void => {
    nodes.forEach((node, index) => {
      const here = [...path, index]
      list.push({ node, path: here, depth: here.length - 1 })
      if (node.open) visit(node.children, here)
    })
  }
  visit(roots.value, [])
  return list
})

const loose = computed(() => looseCategories(props.view.unplaced, roots.value))

const statusText = computed(() => (props.view.menu.published_at !== null
  ? `Gepubliceerd op ${new Date(props.view.menu.published_at).toLocaleString('nl-NL', { dateStyle: 'medium', timeStyle: 'short', timeZone: 'Europe/Amsterdam' })}`
  : 'Nog niet aangepast: de shop toont de standaardindeling van aquatechshop.nl'))

async function move(path: number[], action: MenuMove): Promise<void> {
  const node = rows.value.find((row) => row.path.join('.') === path.join('.'))?.node
  if (action === 'remove' && node && removeAsks(node)
    && !await askConfirm({ title: 'Categorie verwijderen', text: `"${node.name}" verwijderen${node.children.length > 0 ? ' met alle subcategorieën' : ''}?`, confirm: 'Verwijderen', danger: true })) return
  applyMove(roots.value, path, action)
}

function setName(node: MenuNode, event: Event): void {
  rename(node, (event.target as HTMLInputElement).value)
}

function setMatch(node: MenuNode, event: Event): void {
  node.match = matchFrom((event.target as HTMLInputElement).value)
}

function setText(node: MenuNode, field: 'intro' | 'seoTitle' | 'seoDescription', event: Event): void {
  node[field] = (event.target as HTMLInputElement | HTMLTextAreaElement).value
}

function setHidden(node: MenuNode, event: Event): void {
  node.hidden = (event.target as HTMLInputElement).checked
}

function uploadFailed(message: string): void {
  emit('notify', message, true)
}
</script>

<template>
  <div
    class="sc-form"
    :inert="actions.busy.value"
  >
    <p class="sc-muted sc-small">
      Pas hier de indeling van het menu en de categoriepagina's aan. De koppen (Beregening, Pomp &amp; techniek, …) kun je hernoemen; daaronder maak je zelf categorieën en subcategorieën. Wijzigingen blijven een concept totdat je op <b>Publiceren</b> klikt.
    </p>
    <p class="sc-status">
      <span
        class="sc-badge"
        :class="view.menu.has_draft ? 'draft' : 'live'"
      >{{ view.menu.has_draft ? 'Concept' : 'Live' }}</span>
      {{ statusText }}<template v-if="view.menu.has_draft">
        · <b>er zijn wijzigingen die nog niet live staan</b>
      </template>
    </p>

    <div class="mn-tree">
      <template
        v-for="row in rows"
        :key="row.node.uid"
      >
        <div
          class="mn-row"
          :class="[`mn-depth-${String(row.depth)}`, { 'mn-root': row.depth === 0 }]"
        >
          <UiButton
            variant="ghost"
            :aria-label="row.node.open ? 'Inklappen' : 'Uitklappen'"
            :aria-expanded="row.node.open"
            :disabled="row.node.children.length === 0"
            @click="row.node.open = !row.node.open"
          >
            {{ row.node.open ? '▾' : '▸' }}
          </UiButton>
          <input
            class="mn-name"
            :value="row.node.name"
            maxlength="80"
            aria-label="Naam"
            autocomplete="off"
            @input="setName(row.node, $event)"
          >
          <span
            v-if="row.depth === 0"
            class="sc-muted sc-small"
          >kop in het menu</span>
          <label
            v-else
            class="sc-check"
          >
            <input
              type="checkbox"
              :checked="row.node.hidden"
              @change="setHidden(row.node, $event)"
            >
            Verbergen
          </label>
          <span class="mn-actions">
            <template v-if="row.depth > 0">
              <UiButton
                title="Omhoog"
                aria-label="Omhoog"
                :disabled="!movesOf(roots, row.path).up"
                @click="move(row.path, 'up')"
              >↑</UiButton>
              <UiButton
                title="Omlaag"
                aria-label="Omlaag"
                :disabled="!movesOf(roots, row.path).down"
                @click="move(row.path, 'down')"
              >↓</UiButton>
              <UiButton
                title="Een niveau terug"
                aria-label="Een niveau terug"
                :disabled="!movesOf(roots, row.path).out"
                @click="move(row.path, 'out')"
              >←</UiButton>
              <UiButton
                title="Onder de categorie erboven"
                aria-label="Onder de categorie erboven"
                :disabled="!movesOf(roots, row.path).into"
                @click="move(row.path, 'into')"
              >→</UiButton>
            </template>
            <UiButton
              title="Subcategorie toevoegen"
              aria-label="Subcategorie toevoegen"
              :disabled="!movesOf(roots, row.path).add"
              @click="move(row.path, 'add')"
            >+</UiButton>
            <UiButton
              :variant="row.node.detail ? 'primary' : 'secondary'"
              :aria-expanded="row.node.detail"
              @click="row.node.detail = !row.node.detail"
            >Details</UiButton>
            <UiButton
              v-if="row.depth > 0"
              variant="danger"
              @click="move(row.path, 'remove')"
            >Verwijderen</UiButton>
          </span>
        </div>
        <div
          v-if="row.node.detail"
          class="mn-detail-wrap"
          :class="`mn-depth-${String(row.depth)}`"
        >
          <div class="mn-detail">
            <div class="sc-field">
              <UiHelp
                :id="`menu-intro-${String(row.node.uid)}-hint`"
                text="Een lege regel begint een nieuwe alinea; een regel die met ## begint is een tussenkop."
              >
                <label :for="`menu-intro-${String(row.node.uid)}`">Uitleg boven de pagina</label>
              </UiHelp>
              <textarea
                :id="`menu-intro-${String(row.node.uid)}`"
                :aria-describedby="`menu-intro-${String(row.node.uid)}-hint`"
                :value="row.node.intro"
                rows="3"
                maxlength="2000"
                @input="setText(row.node, 'intro', $event)"
              />
            </div>
            <div class="sc-field">
              <UiHelp
                :id="`menu-title-${String(row.node.uid)}-hint`"
                text="Maximaal 70 tekens; langere titels worden in zoekresultaten afgekapt."
              >
                <label :for="`menu-title-${String(row.node.uid)}`">Titel voor zoekmachines</label>
              </UiHelp>
              <input
                :id="`menu-title-${String(row.node.uid)}`"
                :aria-describedby="`menu-title-${String(row.node.uid)}-hint`"
                :value="row.node.seoTitle"
                maxlength="70"
                autocomplete="off"
                :placeholder="`Leeg = ${row.node.name} – Aquatechshop.nl`"
                @input="setText(row.node, 'seoTitle', $event)"
              >
            </div>
            <div class="sc-field">
              <UiHelp
                :id="`menu-description-${String(row.node.uid)}-hint`"
                text="Maximaal 160 tekens. Zichtbaar in zoekresultaten, niet op de pagina."
              >
                <label :for="`menu-description-${String(row.node.uid)}`">Omschrijving voor zoekmachines</label>
              </UiHelp>
              <textarea
                :id="`menu-description-${String(row.node.uid)}`"
                :aria-describedby="`menu-description-${String(row.node.uid)}-hint`"
                :value="row.node.seoDescription"
                rows="2"
                maxlength="160"
                placeholder="Leeg = een korte tekst met de naam en het aantal producten"
                @input="setText(row.node, 'seoDescription', $event)"
              />
            </div>
            <div class="sc-field">
              <UiHelp
                :id="`menu-image-${String(row.node.uid)}-hint`"
                text="Eigen foto's upload je eerst bij het tabblad Afbeeldingen."
              >
                <span>Afbeelding in het blok</span>
              </UiHelp>
              <ImagePicker
                v-model="row.node.image"
                :described-by="`menu-image-${String(row.node.uid)}-hint`"
                :images="view.images"
                :assets="view.assets"
                optional
                @images="emit('images', $event)"
                @error="uploadFailed"
              />
            </div>
            <div
              v-if="row.depth > 0"
              class="sc-field"
            >
              <UiHelp
                :id="`menu-match-${String(row.node.uid)}-hint`"
                text="Producten met een van deze categorieën in de webshop komen in deze categorie; meerdere namen scheid je met |. Een andere naam hierboven verandert dit niet."
              >
                <label :for="`menu-match-${String(row.node.uid)}`">Webshopcategorieën</label>
              </UiHelp>
              <input
                :id="`menu-match-${String(row.node.uid)}`"
                :aria-describedby="`menu-match-${String(row.node.uid)}-hint`"
                :value="row.node.match.join(' | ')"
                maxlength="400"
                autocomplete="off"
                placeholder="Leeg = de naam hierboven"
                @change="setMatch(row.node, $event)"
              >
            </div>
            <p
              v-if="!row.node.isNew"
              class="sc-muted sc-small"
            >
              Adres: <code>/{{ row.depth === 0 ? 'groep' : 'categorie' }}/{{ row.depth === 0 ? row.node.group : row.node.slug }}/</code> (blijft gelijk bij hernoemen)
            </p>
          </div>
        </div>
      </template>
    </div>

    <fieldset
      v-if="loose.length > 0"
      class="sc-block"
    >
      <legend>Nog niet ingedeeld</legend>
      <p class="sc-muted sc-small">
        Deze categorieën uit de webshop staan nog niet in het menu. Producten erin staan nu los onder de kop die het best past; voeg ze toe en verplaats ze naar de juiste plek.
      </p>
      <div
        v-for="entry in loose"
        :key="entry.name"
        class="mn-loose"
      >
        <span>{{ entry.name }} <span class="sc-muted sc-small">({{ entry.count }} {{ entry.count === 1 ? 'product' : 'producten' }})</span></span>
        <UiButton
          @click="placeCategory(roots, entry)"
        >Toevoegen aan het menu</UiButton>
      </div>
    </fieldset>

    <PartActions
      :has-draft="view.menu.has_draft"
      :can-revert="view.menu.can_revert"
      :busy="actions.busy.value"
      :error="actions.error.value"
      @act="actions.act"
    />
  </div>
</template>
