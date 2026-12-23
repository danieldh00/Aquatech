<script setup lang="ts">
import { ref, watch } from 'vue'

import { saveSite, type ContentImage, type ContentView } from '@/api/webshop-content'
import UiButton from '@/components/ui/UiButton.vue'
import { useDirtyBlock } from '@/composables/useUnsavedChanges'

import CheckField from './CheckField.vue'
import { LIST_LIMITS, newRow, workingSite, type Banner, type Benefit, type Brand, type Column, type SiteList } from './content-model'
import ImagePicker from './ImagePicker.vue'
import PartActions from './PartActions.vue'
import PartStatus from './PartStatus.vue'
import TextField from './TextField.vue'
import { usePartActions } from './use-part-actions'
import { rowKey } from '@/utils/row-key'

/**
 * Tab "Startpagina en gegevens": the blocks of the shop's home page, header and footer (notice bar, hero, banners,
 * product columns, benefits, brands, quote, business block, contact details), in the order of the old screen.
 */
const props = defineProps<{ view: ContentView }>()

const emit = defineEmits<{
  adopt: [view: ContentView]
  images: [images: ContentImage[]]
  notify: [message: string, isError?: boolean]
}>()

const site = ref(workingSite(props.view))
const { markClean } = useDirtyBlock('Startpagina en gegevens', () => site.value)
markClean()

function load(): void {
  site.value = workingSite(props.view)
  markClean()
}

/** Only a changed site on the server replaces the form; saving another part or a new picture keeps the edits. */
watch(() => JSON.stringify(props.view.site), load)

// The form is inert during a request: what is typed then would be lost or count as saved.
const actions = usePartActions({
  part: () => 'site',
  save: () => saveSite(JSON.parse(JSON.stringify(site.value)) as Record<string, unknown>),
  previewPath: () => '',
  adopt: (view) => { emit('adopt', view) },
  notify: (message) => { emit('notify', message) },
  settled: load,
})

function addRow(list: SiteList): void {
  const row = newRow(list, props.view.assets)
  if (list === 'banners') site.value.banners.items.push(row as Banner)
  else if (list === 'columns') site.value.columns.items.push(row as Column)
  else if (list === 'benefits') site.value.benefits.items.push(row as Benefit)
  else site.value.brands.items.push(row as Brand)
}

function removeRow(list: SiteList, index: number): void {
  site.value[list].items.splice(index, 1)
}

function uploadFailed(message: string): void {
  emit('notify', message, true)
}
</script>

<template>
  <form
    class="sc-form"
    :inert="actions.busy.value"
    autocomplete="off"
    @submit.prevent
  >
    <PartStatus
      :has-draft="view.site.has_draft"
      :published-at="view.site.published_at"
      :is-default="view.site.is_default"
    />

    <fieldset class="sc-block">
      <legend>Mededelingenbalk</legend>
      <CheckField
        v-model="site.notice.enabled"
        label="Toon de balk bovenaan de shop"
      />
      <TextField
        v-model="site.notice.text"
        label="Tekst"
        long
        :max="300"
      />
      <label class="sc-field">
        Achtergrondkleur
        <select v-model="site.notice.color">
          <option
            v-for="(name, key) in view.notice_colors"
            :key="key"
            :value="key"
          >{{ name }}</option>
        </select>
      </label>
    </fieldset>

    <fieldset class="sc-block">
      <legend>Hero (grote afbeelding bovenaan)</legend>
      <div class="sc-field">
        Afbeelding
        <ImagePicker
          v-model="site.hero.image"
          :images="view.images"
          :assets="view.assets"
          @images="emit('images', $event)"
          @error="uploadFailed"
        />
      </div>
      <TextField
        v-model="site.hero.title"
        label="Kop"
        :max="120"
      />
      <TextField
        v-model="site.hero.text"
        label="Tekst"
        long
        :max="300"
      />
      <div class="sc-pair">
        <TextField
          v-model="site.hero.button"
          label="Knoptekst"
          :max="40"
          hint="Leeg = &quot;Bekijk <eerste productgroep>&quot;."
        />
        <TextField
          v-model="site.hero.link"
          label="Link van de knop"
          :max="300"
          hint="Leeg = eerste productgroep. Een volledig adres (https://…) of een pad in de shop, bijv. pagina/verzending/."
        />
      </div>
    </fieldset>

    <fieldset class="sc-block">
      <legend>Banners (twee afbeeldingen onder de producten)</legend>
      <CheckField
        v-model="site.banners.enabled"
        label="Toon dit blok"
      />
      <div>
        <div
          v-for="(item, index) in site.banners.items"
          :key="rowKey(item)"
          class="sc-row"
        >
          <ImagePicker
            v-model="item.image"
            :images="view.images"
            :assets="view.assets"
            @images="emit('images', $event)"
            @error="uploadFailed"
          />
          <TextField
            v-model="item.title"
            label="Kop"
            :max="120"
          />
          <TextField
            v-model="item.button"
            label="Knoptekst"
            :max="40"
          />
          <TextField
            v-model="item.link"
            label="Link van de knop"
            :max="300"
          />
          <UiButton
            variant="danger"
            @click="removeRow('banners', index)"
          >Verwijderen</UiButton>
        </div>
      </div>
      <div>
        <UiButton
          :disabled="site.banners.items.length >= LIST_LIMITS.banners"
          @click="addRow('banners')"
        >Banner toevoegen</UiButton>
      </div>
    </fieldset>

    <fieldset class="sc-block">
      <legend>Kolommen met producten (bijv. Beregening, Speciale producten)</legend>
      <CheckField
        v-model="site.columns.enabled"
        label="Toon dit blok"
      />
      <div>
        <div
          v-for="(item, index) in site.columns.items"
          :key="rowKey(item)"
          class="sc-row"
        >
          <TextField
            v-model="item.title"
            label="Kop"
            :max="60"
          />
          <label class="sc-field">
            Productgroep
            <select v-model="item.group">
              <option value="">Geen (alleen de lijst hieronder)</option>
              <option
                v-for="(name, key) in view.groups"
                :key="key"
                :value="key"
              >{{ name }}</option>
            </select>
          </label>
          <TextField
            v-model="item.codes"
            label="Eigen artikelcodes"
            :max="300"
            hint="Maximaal 6, gescheiden door komma's. Leeg = de eerste producten van de productgroep."
          />
          <UiButton
            variant="danger"
            @click="removeRow('columns', index)"
          >Verwijderen</UiButton>
        </div>
      </div>
      <div>
        <UiButton
          :disabled="site.columns.items.length >= LIST_LIMITS.columns"
          @click="addRow('columns')"
        >Kolom toevoegen</UiButton>
      </div>
    </fieldset>

    <fieldset class="sc-block">
      <legend>Voordelen (onder de producten)</legend>
      <CheckField
        v-model="site.benefits.enabled"
        label="Toon dit blok"
      />
      <div>
        <div
          v-for="(item, index) in site.benefits.items"
          :key="rowKey(item)"
          class="sc-row"
        >
          <ImagePicker
            v-model="item.image"
            :images="view.images"
            :assets="view.assets"
            optional
            @images="emit('images', $event)"
            @error="uploadFailed"
          />
          <TextField
            v-model="item.title"
            label="Kop"
            :max="80"
          />
          <TextField
            v-model="item.text"
            label="Tekst"
          />
          <UiButton
            variant="danger"
            @click="removeRow('benefits', index)"
          >Verwijderen</UiButton>
        </div>
      </div>
      <div>
        <UiButton
          :disabled="site.benefits.items.length >= LIST_LIMITS.benefits"
          @click="addRow('benefits')"
        >Voordeel toevoegen</UiButton>
      </div>
    </fieldset>

    <fieldset class="sc-block">
      <legend>Merken</legend>
      <CheckField
        v-model="site.brands.enabled"
        label="Toon dit blok"
      />
      <TextField
        v-model="site.brands.title"
        label="Titel"
        :max="80"
      />
      <div>
        <div
          v-for="(item, index) in site.brands.items"
          :key="rowKey(item)"
          class="sc-row"
        >
          <ImagePicker
            v-model="item.image"
            :images="view.images"
            :assets="view.assets"
            @images="emit('images', $event)"
            @error="uploadFailed"
          />
          <TextField
            v-model="item.name"
            label="Naam (alt-tekst)"
            :max="60"
          />
          <UiButton
            variant="danger"
            @click="removeRow('brands', index)"
          >Verwijderen</UiButton>
        </div>
      </div>
      <div>
        <UiButton
          :disabled="site.brands.items.length >= LIST_LIMITS.brands"
          @click="addRow('brands')"
        >Merk toevoegen</UiButton>
      </div>
    </fieldset>

    <fieldset class="sc-block">
      <legend>Citaat (boven het zakelijke blok)</legend>
      <CheckField
        v-model="site.quote.enabled"
        label="Toon het citaat"
      />
      <TextField
        v-model="site.quote.text"
        label="Tekst"
        :max="200"
      />
    </fieldset>

    <fieldset class="sc-block">
      <legend>Zakelijk account (blok onderaan)</legend>
      <CheckField
        v-model="site.business.enabled"
        label="Toon dit blok"
      />
      <CheckField
        v-model="site.business.form"
        label="Toon het aanvraagformulier (bedrijfsnaam, e-mail, telefoon, bericht; komt per mail binnen)"
      />
      <div class="sc-field">
        Achtergrondafbeelding
        <ImagePicker
          v-model="site.business.image"
          :images="view.images"
          :assets="view.assets"
          optional
          @images="emit('images', $event)"
          @error="uploadFailed"
        />
      </div>
      <TextField
        v-model="site.business.title"
        label="Kop"
        :max="120"
      />
      <TextField
        v-model="site.business.text"
        label="Tekst"
        long
        :max="300"
      />
      <div class="sc-pair">
        <TextField
          v-model="site.business.button"
          label="Knoptekst"
          :max="40"
          hint="Leeg = geen knop."
        />
        <TextField
          v-model="site.business.link"
          label="Link van de knop"
          :max="300"
          hint="Leeg = account aanmaken."
        />
      </div>
    </fieldset>

    <fieldset class="sc-block">
      <legend>Contactgegevens en voet</legend>
      <div class="sc-pair">
        <TextField
          v-model="site.contact.phone"
          label="Telefoon"
          :max="30"
        />
        <TextField
          v-model="site.contact.email"
          label="E-mail"
          :max="120"
        />
        <TextField
          v-model="site.contact.kvk"
          label="K.v.k.-nummer"
          :max="20"
        />
      </div>
      <TextField
        v-model="site.contact.address"
        label="Adres"
        :max="120"
      />
      <TextField
        v-model="site.footer.about"
        label="Korte tekst bij &quot;Over ons&quot; in de voet"
        long
        :max="300"
      />
    </fieldset>

    <PartActions
      :has-draft="view.site.has_draft"
      :can-revert="view.site.can_revert"
      :busy="actions.busy.value"
      :error="actions.error.value"
      @act="actions.act"
    />
  </form>
</template>
