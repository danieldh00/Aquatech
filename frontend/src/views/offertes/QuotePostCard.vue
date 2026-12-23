<script setup lang="ts">
import { computed } from 'vue'
import { POST_KIND_LABELS, POST_KINDS, SITUATION_LABELS } from '@/api/quote-installation'
import UiButton from '@/components/ui/UiButton.vue'
import UiField from '@/components/ui/UiField.vue'
import UiFormGrid from '@/components/ui/UiFormGrid.vue'
import UiInput from '@/components/ui/UiInput.vue'
import UiPill from '@/components/ui/UiPill.vue'
import UiSelect from '@/components/ui/UiSelect.vue'
import { formatCents, inputToCents } from '@/utils/money'
import ArticlePicker from './ArticlePicker.vue'
import QuoteCombinations from './QuoteCombinations.vue'
import QuotePartRow from './QuotePartRow.vue'
import { countsTime, formatHours, hasOpenChoice, hasUnreadablePart, hoursToInput, numberError, type PartForm } from './installation-form'
import { useQuoteEditorContext, type LineForm } from './useQuoteEditor'

/**
 * One post of an Installatie quote (Melding: TAK-0361, TAK-0362): the customer sees the name and the amount. What is behind
 * it is internal, except the articles without prices or hours after "Inhoud tonen aan klant" (Melding: TAK-0410). Closed it is one row, open it shows articles, hours, costs, situation and notes.
 */
const line = defineModel<LineForm>('line', { required: true })

const { amountOf, form, installation, kindOf, kindOptions, lineError, lines, locked, marginLow, marginText, removeLine, setKind, vatOptions } = useQuoteEditorContext()
const { addArticle, addPart, calcOf, copyPost, movePart, openPosts, placeOptions, removePart, resetExpected, setPostKind, togglePost, typeExpected } = installation

const post = computed(() => line.value.post)
const calc = computed(() => calcOf(line.value))
const open = computed(() => openPosts.value.has(line.value.id))
const articles = computed(() => post.value?.parts.filter((part) => part.kind === 'artikel').length ?? 0)
const toFill = computed(() => line.value.section === 'post' && post.value?.kind === 'materiaal_werk' && (articles.value === 0 || hasOpenChoice(post.value)))
/** From a template with choice fields: one row per combination (Melding: TAK-0367). */
const combined = computed(() => (post.value?.choices.length ?? 0) > 0)
const timeCounts = (part: PartForm): boolean => post.value !== null && countsTime(post.value, part)
const contentsHint = computed(() => (post.value?.kind === 'werk'
  ? 'De klant ziet hoeveelheid en eenheid bij de naam. Uren, prijzen en notities blijven intern.'
  : 'De klant ziet aantal, eenheid en naam van de artikelen met een vinkje bij Tonen. Prijzen, uren, kosten en notities blijven intern.'))
const typedAmount = computed(() => post.value !== null && post.value.amount.trim() !== '')
/** What the rows leave open: labour that belongs to no row, and the difference with typed hours, a correction or a typed amount. */
const otherLabour = computed(() => calc.value?.other_labour_cents ?? 0)
const difference = computed(() => {
  const found = calc.value
  if (found === null || found.other_labour_cents === undefined || post.value === null) return 0
  const rows = Object.values(found.parts).reduce((sum, row) => sum + row.amount_cents + (row.labour_cents ?? 0), 0)
  return (inputToCents(post.value.amount) ?? found.calculated_cents) - rows - found.other_labour_cents
})
const typedHours = computed(() => post.value !== null && post.value.expected.trim() !== '')
/** The normal hours changed after the expected hours were typed. */
const changedNormal = computed(() => {
  const basis = post.value?.expected_basis ?? null
  return typedHours.value && basis !== null && calc.value !== null && basis !== calc.value.normal_minutes_hundredths ? calc.value.normal_minutes_hundredths : null
})

const kindChoices = POST_KINDS.map((kind) => ({ value: kind, label: POST_KIND_LABELS[kind] }))
const situations = [{ value: '', label: 'Geen' }, ...Object.entries(SITUATION_LABELS).map(([value, label]) => ({ value, label }))]
/** A labour post can take the hours of the material lines above it. */
const materialLines = computed(() => (line.value.section === 'arbeid' ? lines.value.filter((other) => other.section === 'materiaal' && other.article_id !== null) : []))

function targetsOf(part: { kind: string }): { value: string; label: string }[] {
  const others = placeOptions(post.value?.parts.filter((other) => other === part) ?? []).filter((option) => option.value !== String(line.value.id))
  return [...others, { value: '', label: 'Nog in te delen' }]
}

function toggleLink(key: string): void {
  const current = post.value
  if (current === null) return
  current.links = current.links.includes(key) ? current.links.filter((link) => link !== key) : [...current.links, key]
}
</script>

<template>
  <div
    v-if="post"
    class="qt-post"
  >
    <div class="qt-post__head">
      <button
        type="button"
        class="qt-post__toggle"
        :aria-expanded="open"
        :aria-label="`${line.description || 'Post'} ${open ? 'inklappen' : 'uitklappen'}`"
        @click="togglePost(line)"
      >
        {{ open ? '▾' : '▸' }}
      </button>
      <UiField
        v-slot="{ id, describedBy, invalid }"
        class="qt-post__name"
        label="Naam (ziet de klant)"
        :error="line.description.trim() === '' ? 'Typ een naam, anders telt de post niet mee.' : lineError(line, 'description')"
      >
        <UiInput
          :id="id"
          v-model="line.description"
          :described-by="describedBy"
          :invalid="invalid"
        />
      </UiField>
      <UiField
        v-slot="{ id, describedBy }"
        label="Normaal (u)"
      >
        <output
          :id="id"
          class="qt-line-total"
          :aria-describedby="describedBy"
        >{{ calc ? formatHours(calc.normal_minutes_hundredths) : '–' }}</output>
      </UiField>
      <UiField
        v-slot="{ id, describedBy, invalid }"
        label="Verwacht (u)"
        :error="numberError(post.expected)"
      >
        <UiInput
          :id="id"
          :model-value="post.expected"
          :invalid="invalid"
          inputmode="decimal"
          :placeholder="hoursToInput(calc?.normal_minutes_hundredths)"
          :described-by="describedBy"
          @update:model-value="typeExpected(line, $event)"
        />
      </UiField>
      <UiField
        v-slot="{ id, describedBy, invalid }"
        label="Bedrag excl."
        :error="numberError(post.amount)"
      >
        <UiInput
          :id="id"
          v-model="post.amount"
          :invalid="invalid"
          inputmode="decimal"
          :placeholder="calc ? formatCents(calc.calculated_cents) : ''"
          :described-by="describedBy"
        />
      </UiField>
      <UiField
        v-slot="{ id }"
        label="Klant ziet"
      >
        <output
          :id="id"
          class="qt-line-total"
        >{{ formatCents(amountOf(line)) }}</output>
      </UiField>
      <UiButton
        class="qt-line-remove"
        variant="ghost"
        aria-label="Post verwijderen"
        @click="removeLine(line.id)"
      >
        ×
      </UiButton>
    </div>

    <p class="qt-post__facts">
      <UiPill
        v-if="toFill"
        tone="warning"
      >
        nog in te vullen
      </UiPill>
      <span
        v-else-if="articles > 0"
        class="qt-sub"
      >{{ articles }} {{ articles === 1 ? 'artikel' : 'artikelen' }}</span>
      <template v-if="typedAmount">
        <UiPill tone="info">
          aangepast
        </UiPill>
        <span class="qt-sub">berekend {{ formatCents(calc?.calculated_cents) }}</span>
        <button
          v-if="!locked"
          type="button"
          class="qt-textlink"
          @click="post.amount = ''"
        >
          Berekend bedrag gebruiken
        </button>
      </template>
      <button
        v-if="typedHours && !locked"
        type="button"
        class="qt-textlink"
        @click="resetExpected(line)"
      >
        Uren herstel
      </button>
      <span
        v-if="changedNormal !== null"
        class="qt-hint"
      >Berekening gewijzigd: normaal nu {{ formatHours(changedNormal) }}</span>
      <span
        v-if="marginText(line)"
        class="qt-sub"
        :class="{ 'qt-low': marginLow(line) }"
      >{{ marginText(line) }}</span>
    </p>

    <div
      v-if="open"
      class="qt-post__body"
    >
      <div>
        <label class="qt-check">
          <input
            v-model="post.show_contents"
            type="checkbox"
            role="switch"
          >
          Inhoud tonen aan klant
        </label>
        <p class="qt-sub">
          {{ post.show_contents ? contentsHint : 'Alleen intern: de klant ziet niets van dit blok.' }}
        </p>
      </div>
      <QuoteCombinations
        v-if="combined"
        :line="line"
      />
      <component
        :is="combined ? 'details' : 'div'"
        v-if="post.parts.length > 0"
        class="qt-post__parts"
      >
        <summary v-if="combined">
          Alle artikelen, uren en kosten ({{ post.parts.length }})<template v-if="hasUnreadablePart(post.parts, timeCounts)"> · een getal is niet te lezen</template>
        </summary>
        <QuotePartRow
          v-for="part in post.parts"
          :key="part.key"
          :part="part"
          :list="post.parts"
          :calc="calc?.parts[part.key]"
          :targets="targetsOf(part)"
          :shown="post.show_contents"
          :timeless="!timeCounts(part)"
          :units="post.rows.find((row) => row.key === part.row)?.quantity"
          @remove="removePart(line, part.key)"
          @move="movePart(line, part, $event)"
        />
        <p
          v-if="otherLabour !== 0"
          class="qt-sub"
        >
          Arbeid per eenheid of van gekoppelde regels {{ formatCents(otherLabour) }}
        </p>
        <p
          v-if="difference !== 0 && !Number.isNaN(difference)"
          class="qt-sub"
        >
          Afwijking verwacht/aangepast {{ difference > 0 ? '+' : '−' }} {{ formatCents(Math.abs(difference)) }}
        </p>
      </component>
      <div
        v-if="!locked"
        class="qt-actions"
      >
        <ArticlePicker
          v-if="post.kind === 'materiaal_werk'"
          label="+ Uit voorraad"
          :customer-id="form.customer_id"
          @pick="addArticle(line, $event)"
        />
        <UiButton @click="addPart(line, 'arbeid')">
          + Uren
        </UiButton>
        <UiButton @click="addPart(line, 'kosten')">
          + Machine of kosten
        </UiButton>
        <UiButton @click="copyPost(line)">
          Post kopiëren
        </UiButton>
      </div>
      <fieldset
        v-if="materialLines.length > 0"
        class="qt-links"
      >
        <legend>Uren van materiaalregels in deze post</legend>
        <label
          v-for="other in materialLines"
          :key="other.key"
          class="qt-check"
        >
          <input
            type="checkbox"
            :checked="post.links.includes(other.key)"
            @change="toggleLink(other.key)"
          >
          {{ other.description }}
        </label>
      </fieldset>
      <p
        v-if="calc"
        class="qt-sub"
      >
        Materiaal {{ formatCents(calc.material_cents) }} + arbeid {{ formatCents(calc.labour_cents) }}<template v-if="calc.correction_cents !== 0"> + correctie {{ formatCents(calc.correction_cents) }}</template> + kosten {{ formatCents(calc.other_cents) }} = {{ formatCents(calc.calculated_cents) }}
      </p>
      <UiFormGrid :columns="3">
        <UiField
          v-if="line.section === 'post'"
          v-slot="{ id }"
          label="Soort post"
        >
          <UiSelect
            :id="id"
            :model-value="post.kind"
            :options="kindChoices"
            @update:model-value="setPostKind(line, $event)"
          />
        </UiField>
        <UiField
          v-if="typedHours"
          v-slot="{ id }"
          label="Reden van de verwachte uren"
        >
          <UiInput
            :id="id"
            v-model="post.reason"
          />
        </UiField>
        <UiField
          v-slot="{ id }"
          label="Situatie"
        >
          <UiSelect
            :id="id"
            v-model="post.situation"
            :options="situations"
          />
        </UiField>
        <UiField
          v-slot="{ id }"
          label="Toelichting situatie"
        >
          <UiInput
            :id="id"
            v-model="post.situation_text"
          />
        </UiField>
        <template v-if="post.kind === 'werk' || post.unit_minutes !== '' || combined">
          <UiField
            v-if="!combined"
            v-slot="{ id, invalid }"
            label="Hoeveelheid"
            :error="numberError(post.quantity, 'quantity')"
          >
            <UiInput
              :id="id"
              v-model="post.quantity"
              :invalid="invalid"
              inputmode="decimal"
            />
          </UiField>
          <UiField
            v-slot="{ id }"
            label="Eenheid"
          >
            <UiInput
              :id="id"
              v-model="post.unit"
            />
          </UiField>
          <UiField
            v-slot="{ id, invalid }"
            :label="combined ? 'Tijd zonder artikeltijd (min)' : 'Tijd per eenheid (min)'"
            :error="numberError(post.unit_minutes)"
          >
            <UiInput
              :id="id"
              v-model="post.unit_minutes"
              :invalid="invalid"
              inputmode="decimal"
            />
          </UiField>
        </template>
        <UiField
          v-slot="{ id }"
          label="Interne notitie"
          hint="De monteur ziet dit op de werkorder."
        >
          <UiInput
            :id="id"
            v-model="line.note"
          />
        </UiField>
        <UiField
          v-slot="{ id }"
          label="Btw"
        >
          <UiSelect
            :id="id"
            v-model="line.vat_rate"
            :options="vatOptions"
          />
        </UiField>
        <UiField
          v-slot="{ id }"
          label="Soort regel"
        >
          <UiSelect
            :id="id"
            :model-value="kindOf(line)"
            :options="kindOptions"
            @update:model-value="setKind(line, $event)"
          />
        </UiField>
      </UiFormGrid>
    </div>
  </div>
</template>
