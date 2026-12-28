<script setup lang="ts">
import ClassShippingHint from '@/components/webshop/ClassShippingHint.vue'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiField from '@/components/ui/UiField.vue'
import UiFormGrid from '@/components/ui/UiFormGrid.vue'
import UiInput from '@/components/ui/UiInput.vue'
import UiSelect from '@/components/ui/UiSelect.vue'
import UiPill from '@/components/ui/UiPill.vue'
import { computed, onMounted } from 'vue'
import { SECTION_LABELS, SECTIONS, type QuoteSection } from '@/api/quotes'
import { formatCents } from '@/utils/money'
import QuotePostCard from './QuotePostCard.vue'
import { useQuoteEditorContext, type LineForm } from './useQuoteEditor'
import { formatHours, inputToNumber, numberError } from './installation-form'

/** Block Regels of the quote: article search and the lines per section. */
const { addLine, amountError, amountOf, applyClassCost, articleResults, articleSearch, articleSection, classBusy, classError, classQuote, discountError, discountOptions, form, installation, kindOf, kindOptions, lineError, linesOf, locked, marginLow, marginText, pickArticle, postsOf, removeLine, removed, restoreLine, saving, sectionAmount, sectionOptions, setKind, shippingLineCents, vatOptions } = useQuoteEditorContext()
const { addFromTemplate, addLabourPost, addPost, canSaveTimes, isInstallation, lacksTime, looseLabour, saveTimeAsDefault, templateChoice, templateQuantity, templates, timeFieldId, typeTime, working } = installation

onMounted(() => { if (!isInstallation.value) articleSection.value = 'materiaal' })

/** A Handel quote has article lines, and Overig only for the shipping costs (Melding: TAK-0360). */
const sections = computed<QuoteSection[]>(() => (isInstallation.value ? [...SECTIONS] : linesOf('overig').length > 0 ? ['materiaal', 'overig'] : ['materiaal']))
/** Articles go to Materiaal or Overig; a post has its own search. */
const articleSections = computed(() => sectionOptions.filter((option) => option.value === 'materiaal' || option.value === 'overig'))
const templateOptions = computed(() => [{ value: '', label: 'Kies een sjabloon' }, ...templates.value.map((template) => ({ value: template.id, label: `${template.name} (per ${template.unit})` }))])

/** An option brings no labour, unless an optional labour post takes its hours: the customer may decline it, and other labour is in a fixed line. */
function optionLabour(line: LineForm): boolean {
  return line.optional && (inputToNumber(line.minutes) ?? 0) > 0 && ![...postsOf('post'), ...postsOf('arbeid')].some((other) => other.optional && other.post?.links.includes(line.key))
}

function heading(section: QuoteSection): string {
  return section === 'materiaal' && !isInstallation.value ? 'Artikelen' : SECTION_LABELS[section]
}
</script>

<template>
  <UiCard title="Regels">
    <UiAlert
      v-if="saving.fieldError('lines')"
      tone="error"
    >
      {{ saving.fieldError('lines') }}
    </UiAlert>
    <div class="qt-stack">
      <UiFormGrid :columns="2">
        <UiField
          v-slot="{ id, describedBy }"
          label="Artikel zoeken"
          hint="Een artikel wordt een nieuwe regel."
        >
          <UiInput
            :id="id"
            v-model="articleSearch"
            type="search"
            :described-by="describedBy"
            placeholder="Code of naam"
            autocomplete="off"
          />
        </UiField>
        <UiField
          v-if="isInstallation"
          v-slot="{ id, describedBy }"
          label="Toevoegen aan"
        >
          <UiSelect
            :id="id"
            v-model="articleSection"
            :described-by="describedBy"
            :options="articleSections"
          />
        </UiField>
      </UiFormGrid>
      <ul
        v-if="articleResults.length > 0"
        class="qt-results"
      >
        <li
          v-for="hit in articleResults"
          :key="hit.id"
        >
          <UiButton
            variant="ghost"
            @click="pickArticle(hit)"
          >
            {{ hit.code ? `${hit.code} · ` : '' }}{{ hit.name }} · {{ formatCents(hit.unit_price_cents) }}
          </UiButton>
        </li>
      </ul>
    </div>

    <template
      v-for="section in sections"
      :key="section"
    >
      <h3 class="qt-section-title">
        <span>{{ heading(section) }}</span>
        <span>{{ formatCents(sectionAmount(section)) }}</span>
      </h3>
      <div class="qt-lines">
        <div
          v-for="line in linesOf(section)"
          :key="line.id"
          class="qt-line"
        >
          <div class="qt-line-main">
            <UiField
              v-slot="{ id, describedBy, invalid }"
              label="Omschrijving"
              :error="lineError(line, 'description')"
            >
              <UiInput
                :id="id"
                v-model="line.description"
                :described-by="describedBy"
                :invalid="invalid"
              />
            </UiField>
            <UiField
              v-slot="{ id, describedBy, invalid }"
              label="Aantal"
              :error="numberError(line.quantity, 'quantity') ?? lineError(line, 'quantity')"
            >
              <UiInput
                :id="id"
                v-model="line.quantity"
                inputmode="decimal"
                :described-by="describedBy"
                :invalid="invalid"
              />
            </UiField>
            <UiField
              v-slot="{ id, describedBy }"
              label="Eenheid"
            >
              <UiInput
                :id="id"
                v-model="line.unit"
                :described-by="describedBy"
              />
            </UiField>
            <UiField
              v-slot="{ id, describedBy, invalid }"
              label="Prijs excl."
              :error="numberError(line.price, 'signed') ?? lineError(line, 'unit_price_cents')"
            >
              <UiInput
                :id="id"
                :model-value="line.price"
                inputmode="decimal"
                :described-by="describedBy"
                :invalid="invalid"
                @update:model-value="line.price = $event; line.price_manual = true"
              />
            </UiField>
            <UiField
              v-slot="{ id, describedBy, invalid }"
              label="Korting"
              :error="discountError(line) ?? lineError(line, 'discount_bp') ?? lineError(line, 'discount_cents')"
            >
              <UiInput
                :id="id"
                v-model="line.discount"
                inputmode="decimal"
                placeholder="10% of 2,50"
                :described-by="describedBy"
                :invalid="invalid"
              />
            </UiField>
            <UiField
              v-slot="{ id, describedBy }"
              label="Btw"
            >
              <UiSelect
                :id="id"
                v-model="line.vat_rate"
                :described-by="describedBy"
                :options="vatOptions"
              />
            </UiField>
            <UiField
              v-slot="{ id, describedBy }"
              label="Soort regel"
            >
              <UiSelect
                :id="id"
                :model-value="kindOf(line)"
                title="Een optie kiest de klant zelf; Optie (aan) staat standaard aangevinkt."
                :described-by="describedBy"
                :options="kindOptions"
                @update:model-value="setKind(line, $event)"
              />
            </UiField>
            <UiField
              v-slot="{ id }"
              label="Totaal"
            >
              <output
                :id="id"
                class="qt-line-total"
              >{{ amountOf(line) === null ? '' : formatCents(amountOf(line)) }}</output>
            </UiField>
            <UiButton
              class="qt-line-remove"
              variant="ghost"
              aria-label="Regel verwijderen"
              @click="removeLine(line.id)"
            >
              ×
            </UiButton>
          </div>
          <div class="qt-line-extra">
            <UiField
              v-slot="{ id, describedBy }"
              label="Interne notitie bij de regel"
            >
              <UiInput
                :id="id"
                v-model="line.note"
                :described-by="describedBy"
              />
            </UiField>
            <label
              v-if="line.note"
              class="qt-check"
            >
              <input
                v-model="line.note_checked"
                type="checkbox"
              >
              Nagekeken
            </label>
            <label
              v-if="isInstallation && section === 'materiaal'"
              class="qt-check"
            >
              <input
                v-model="line.prefab"
                type="checkbox"
                :aria-label="`${line.description} voorbereiden in de werkplaats`"
              >
              Prefab
            </label>
            <div
              v-if="isInstallation && section === 'materiaal' && line.article_id !== null"
              class="qt-part__extra"
            >
              <UiField
                v-slot="{ describedBy, invalid }"
                label="Installatietijd per eenheid (min)"
                :error="numberError(line.minutes)"
              >
                <UiInput
                  :id="timeFieldId(line.key)"
                  v-model="line.minutes"
                  :invalid="invalid"
                  inputmode="decimal"
                  aria-label="Installatietijd per eenheid in minuten"
                  :described-by="describedBy"
                  @change="typeTime(line)"
                />
              </UiField>
              <UiPill
                v-if="lacksTime(line)"
                tone="warning"
              >
                geen tijd
              </UiPill>
              <UiPill
                v-else-if="optionLabour(line)"
                tone="warning"
              >
                arbeid van deze optie telt niet mee
              </UiPill>
              <template v-if="line.time_manual && !lacksTime(line)">
                <UiPill tone="info">
                  tijd alleen op deze offerte
                </UiPill>
                <button
                  v-if="canSaveTimes"
                  type="button"
                  class="qt-textlink"
                  @click="saveTimeAsDefault(line)"
                >
                  Opslaan als standaard
                </button>
              </template>
            </div>
          </div>
          <p
            v-if="marginText(line)"
            class="qt-sub"
          >
            <span :class="{ 'qt-low': marginLow(line) }">{{ marginText(line) }}</span>
          </p>
        </div>
      </div>
      <QuotePostCard
        v-for="line in postsOf(section)"
        :key="line.id"
        :line="line"
      />
      <p
        v-if="section === 'arbeid' && looseLabour"
        class="qt-loose"
      >
        <span>Arbeid van losse materiaalregels · {{ formatHours(looseLabour.minutes_hundredths) }} u<span class="qt-sub">Automatisch uit de installatietijden. Andere uren: maak een arbeidspost en koppel de regels.</span></span>
        <strong>{{ formatCents(looseLabour.amount_cents) }}</strong>
      </p>
      <div
        v-if="section === 'post'"
        class="qt-place"
      >
        <UiButton @click="addPost">
          + Post
        </UiButton>
        <template v-if="templates.length > 0 && !locked">
          <UiField
            v-slot="{ id }"
            label="Uit sjabloon"
          >
            <UiSelect
              :id="id"
              v-model="templateChoice"
              :options="templateOptions"
            />
          </UiField>
          <UiField
            v-slot="{ id }"
            label="Aantal eenheden"
          >
            <UiInput
              :id="id"
              v-model="templateQuantity"
              inputmode="decimal"
            />
          </UiField>
          <UiButton
            :busy="working.busy.value"
            :disabled="templateChoice === ''"
            @click="addFromTemplate"
          >
            + Uit sjabloon
          </UiButton>
        </template>
      </div>
      <div
        v-else-if="isInstallation"
        class="qt-actions"
      >
        <UiButton
          v-if="section === 'arbeid'"
          @click="addLabourPost"
        >
          + Arbeidspost
        </UiButton>
        <UiButton
          v-else
          @click="addLine(section)"
        >
          + Regel {{ SECTION_LABELS[section].toLowerCase() }}
        </UiButton>
      </div>
    </template>

    <ClassShippingHint
      v-if="!locked && (classQuote || classError)"
      :quote="classQuote"
      :current="shippingLineCents"
      :busy="classBusy"
      :error="classError"
      @recalculate="applyClassCost"
    />

    <UiFormGrid :columns="3">
      <UiField
        v-slot="{ id, describedBy }"
        label="Korting"
      >
        <UiSelect
          :id="id"
          v-model="form.discount_type"
          :described-by="describedBy"
          :options="discountOptions"
        />
      </UiField>
      <UiField
        v-slot="{ id, describedBy, invalid }"
        :label="form.discount_type === 'amount' ? 'Kortingsbedrag' : 'Kortingspercentage'"
        :error="amountError(form.discount_value, form.discount_type)"
      >
        <UiInput
          :id="id"
          v-model="form.discount_value"
          :invalid="invalid"
          inputmode="decimal"
          :described-by="describedBy"
        />
      </UiField>
      <UiField
        v-slot="{ id, describedBy }"
        label="Kortingstekst"
      >
        <UiInput
          :id="id"
          v-model="form.discount_note"
          :described-by="describedBy"
        />
      </UiField>
    </UiFormGrid>
    <div
      v-if="removed && !locked"
      class="qt-undo"
    >
      <UiAlert tone="info">
        <div class="qt-notice">
          <span>Regel “{{ removed.line.description || 'zonder naam' }}” verwijderd.</span>
          <UiButton @click="restoreLine">
            Ongedaan maken
          </UiButton>
        </div>
      </UiAlert>
    </div>
  </UiCard>
</template>
