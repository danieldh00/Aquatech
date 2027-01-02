<script setup lang="ts">
import { computed, inject } from 'vue'

import UiButton from '@/components/ui/UiButton.vue'

import CheckField from '@/page-builder/CheckField.vue'
import TextField from '@/page-builder/TextField.vue'
import { asCodes, CHOOSABLE_TYPES, COLUMN_LABELS, MAX_LINKED_CATEGORIES, MAX_LINKED_PRODUCTS, PAGE_TYPE_LABELS, RUBRIEK_LABELS, pagePath } from '../content-model'
import ImagePicker from '../ImagePicker.vue'
import { SHOP_KEY } from './shop-key'
import ProductPicker from './ProductPicker.vue'
import type { PageMeta } from './use-page-draft'

/**
 * Panel "Pagina": what a page is and where it stands (kind, menu, footer), the texts for search engines with an example of the
 * search result (a place page takes the rest from its template), and throwing the draft away or going back to the version before. The start page has only the last two.
 */
const props = defineProps<{ slug: string | null, meta: PageMeta, seo: { title: string, description: string }, hasDraft: boolean, canRevert: boolean, mayPublish: boolean, status: string }>()
const emit = defineEmits<{ change: [key: keyof PageMeta, value: string | number | boolean], act: [action: 'discard' | 'revert' | 'open'] }>()

const editor = inject(SHOP_KEY)
if (editor === undefined) throw new Error('PageSettings stands outside the page builder of the shop')
const { view, setImages, fail, categories } = editor

const path = computed(() => (props.slug === null ? '' : pagePath(props.slug, props.meta.type, props.meta.rubriek)))
const chosenCategories = computed(() => asCodes(props.meta.categories))
const categoryName = (slug: string): string => categories.value.find((choice) => choice.slug === slug)?.label.replace(/^(– )+/, '') ?? slug

const isPlace = computed(() => props.meta.type === 'plaats')
const isTemplate = computed(() => props.meta.type === 'sjabloon')
const seoTitleHint = computed(() => {
  if (props.slug === null) return 'Leeg = de standaardtitel van de webshop.'
  return isPlace.value ? 'Leeg = de titel uit het sjabloon.' : 'Leeg = de titel van de pagina.'
})

const input = (event: Event): string => (event.target as HTMLInputElement | HTMLSelectElement).value

function addCategory(event: Event): void {
  const slug = input(event)
  if (slug !== '' && !chosenCategories.value.includes(slug)) emit('change', 'categories', [...chosenCategories.value, slug].join(', '))
}

function dropCategory(slug: string): void {
  emit('change', 'categories', chosenCategories.value.filter((candidate) => candidate !== slug).join(', '))
}
</script>

<template>
  <div class="live-pane">
    <h2>Pagina</h2>
    <p class="live-note">
      {{ status }}
    </p>
    <template v-if="slug !== null">
      <TextField
        :label="isPlace ? 'Naam van de plaats' : 'Titel'"
        :max="120"
        :model-value="meta.title"
        @update:model-value="emit('change', 'title', $event)"
      />
      <p class="live-note">
        Adres: /{{ path }}
      </p>
      <p
        v-if="isPlace"
        class="live-note"
      >
        Zet hier alleen de eigen tekst van deze plaats: grondsoort, waterdruk, een klus die jullie er deden. De rest komt uit het sjabloon. Vanaf 80 eigen woorden mag Google de pagina tonen.
      </p>
      <p
        v-if="isTemplate"
        class="live-note"
      >
        Dit is de opzet van alle plaatspagina's. Typ {plaats} waar de naam van de plaats moet komen. Na Publiceren verandert elke plaats mee.
      </p>
      <label
        v-if="!isPlace && !isTemplate"
        class="sc-field"
      >
        Soort pagina
        <select
          :value="meta.type"
          @change="emit('change', 'type', input($event))"
        >
          <option
            v-for="key in CHOOSABLE_TYPES"
            :key="key"
            :value="key"
          >{{ PAGE_TYPE_LABELS[key] }}</option>
        </select>
      </label>
      <label
        v-if="meta.type === 'artikel'"
        class="sc-field"
      >
        Rubriek
        <select
          :value="meta.rubriek"
          @change="emit('change', 'rubriek', input($event))"
        >
          <option
            v-for="(label, key) in RUBRIEK_LABELS"
            :key="key"
            :value="key"
          >{{ label }}</option>
        </select>
      </label>
      <template v-if="meta.type !== 'informatie' && !isPlace">
        <label
          v-if="!isTemplate"
          class="sc-field"
        >
          Publicatiedatum
          <input
            type="date"
            :value="meta.publishedOn"
            @change="emit('change', 'publishedOn', input($event))"
          >
        </label>
        <TextField
          :label="isTemplate ? 'Inleiding' : 'Inleiding (ook op het overzicht)'"
          long
          :max="400"
          :model-value="meta.intro"
          @update:model-value="emit('change', 'intro', $event)"
        />
        <div
          v-if="!isTemplate"
          class="sc-field"
        >
          Omslagafbeelding
          <ImagePicker
            optional
            label="Omslagafbeelding"
            :model-value="meta.cover"
            :images="view.images"
            :assets="view.assets"
            @images="setImages"
            @error="fail"
            @update:model-value="emit('change', 'cover', $event)"
          />
        </div>
        <ProductPicker
          label="Gekoppelde artikelen"
          :max="MAX_LINKED_PRODUCTS"
          :model-value="asCodes(meta.codes)"
          @update:model-value="emit('change', 'codes', $event.join(', '))"
        />
        <label class="sc-field">
          Gekoppelde categorieën
          <select
            value=""
            :disabled="chosenCategories.length >= MAX_LINKED_CATEGORIES"
            @change="addCategory"
          >
            <option value="">Categorie toevoegen…</option>
            <option
              v-for="choice in categories"
              :key="choice.slug"
              :value="choice.slug"
            >{{ choice.label }}</option>
          </select>
        </label>
        <p
          v-if="chosenCategories.length"
          class="live-chips"
        >
          <button
            v-for="chosen in chosenCategories"
            :key="chosen"
            type="button"
            :aria-label="`${categoryName(chosen)} weghalen`"
            @click="dropCategory(chosen)"
          >{{ categoryName(chosen) }} ×</button>
        </p>
      </template>
      <CheckField
        v-if="!isPlace && !isTemplate"
        label="In het menu"
        :model-value="meta.menu"
        @update:model-value="emit('change', 'menu', $event)"
      />
      <label
        v-if="!isPlace"
        class="sc-field"
      >
        {{ isTemplate ? 'Overzicht van plaatsen tonen in voet' : 'Tonen in voet' }}
        <select
          :value="meta.column"
          @change="emit('change', 'column', input($event))"
        >
          <option
            v-for="(label, key) in COLUMN_LABELS"
            :key="key"
            :value="key"
          >{{ label }}</option>
        </select>
      </label>
      <label
        v-if="!isPlace"
        class="sc-field"
      >
        Volgorde in menu en voet
        <input
          type="number"
          min="0"
          max="999"
          :value="meta.order"
          @change="emit('change', 'order', Number(input($event)))"
        >
      </label>
    </template>
    <h3>Zoekmachines</h3>
    <TextField
      label="Titel voor zoekmachines"
      :max="70"
      :hint="seoTitleHint"
      :model-value="meta.seoTitle"
      @update:model-value="emit('change', 'seoTitle', $event)"
    />
    <TextField
      label="Korte omschrijving"
      long
      :max="200"
      :model-value="meta.description"
      @update:model-value="emit('change', 'description', $event)"
    />
    <div class="live-field">
      <span class="live-label">Zo ziet Google het ongeveer</span>
      <div class="live-google">
        <small>aquatechshop.nl/{{ path }}</small>
        <b>{{ meta.seoTitle || seo.title }}</b>
        <span>{{ meta.description || seo.description }}</span>
      </div>
    </div>
    <h3>Versies</h3>
    <UiButton @click="emit('act', 'open')">
      Concept bekijken in de webshop
    </UiButton>
    <UiButton
      v-if="mayPublish && canRevert"
      @click="emit('act', 'revert')"
    >
      Vorige versie terugzetten
    </UiButton>
    <UiButton
      v-if="mayPublish && hasDraft"
      variant="danger"
      @click="emit('act', 'discard')"
    >
      Concept weggooien
    </UiButton>
  </div>
</template>
