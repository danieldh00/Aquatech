<script setup lang="ts">
import { computed, ref } from 'vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiField from '@/components/ui/UiField.vue'
import UiInput from '@/components/ui/UiInput.vue'
import UiPill from '@/components/ui/UiPill.vue'
import UiSelect from '@/components/ui/UiSelect.vue'
import { formatCents, numberToInput } from '@/utils/money'
import ArticlePicker from './ArticlePicker.vue'
import { formatHours, inputToNumber, numberError, type PartForm } from './installation-form'
import { useQuoteEditorContext } from './useQuoteEditor'

/** One row behind a post or in "Nog in te delen": an article, a cost or hours. Internal, except an article the customer may see (TAK-0410). */
const props = defineProps<{
  list: PartForm[]
  calc?: { amount_cents: number; minutes_hundredths: number; labour_cents?: number | undefined; total_cents?: number | undefined }
  /** Where the row can go: value and name per post, plus '' for "Nog in te delen". */
  targets: { value: string; label: string }[]
  /** A template already has a time per unit: the times of the articles do not count. */
  timeless?: boolean
  /** The number of units of the combination this row belongs to. */
  units?: string
  /** The customer sees the contents of the post, so an article can be left out of it. */
  shown?: boolean
}>()
const part = defineModel<PartForm>('part', { required: true })
const emit = defineEmits<{ remove: []; move: [target: string] }>()

const { form, installation, locked } = useQuoteEditorContext()
const { canSaveTimes, lacksTime, linkArticle, saveTimeAsDefault, splitPart, stockOf, timeFieldId, typeTime } = installation

const NOWHERE = 'kies'
const moves = computed(() => [{ value: NOWHERE, label: 'Verplaatsen naar…' }, ...props.targets])
/** "€ 82,92 + € 22,92 arbeid (25 min) = € 105,84": what the row costs with its labour (Melding: TAK-0361). */
const total = computed(() => {
  const calc = props.calc
  if (calc === undefined) return ''
  const material = part.value.kind === 'arbeid' ? null : calc.amount_cents
  const labour = calc.labour_cents
  // A quote from before the labour per row: only its hours.
  if (labour === undefined) return [material === null ? '' : formatCents(material), calc.minutes_hundredths > 0 && !props.timeless ? `${formatHours(calc.minutes_hundredths)} u` : ''].filter((text) => text !== '').join(' · ')
  if (labour === 0) return material === null ? '' : formatCents(material)
  const work = `${formatCents(labour)} arbeid (${numberToInput(calc.minutes_hundredths)} min)`
  return material === null ? work : `${formatCents(material)} + ${work} = ${formatCents(calc.total_cents)}`
})
const stock = computed(() => (part.value.kind === 'artikel' ? stockOf(part.value) : null))
/** The post needs more than there is. */
const short = computed(() => stock.value !== null && stock.value * 100 < (inputToNumber(part.value.quantity) ?? 0))
const splitting = ref(false)
const splitQuantity = ref('')
const splitError = ref<string | undefined>()

/** In a combination a typed quantity changes what one unit takes, so it stays right when the number of units changes. */
function typeQuantity(quantity: string): void {
  part.value.quantity = quantity
  const total = inputToNumber(quantity)
  const units = inputToNumber(props.units ?? '')
  if (part.value.row !== null && total !== null && units !== null && units > 0) part.value.per_unit_hundredths = Math.round((total * 100) / units)
}

function split(): void {
  if (splitPart(props.list, part.value, splitQuantity.value)) {
    splitting.value = false
    splitQuantity.value = ''
    splitError.value = undefined
  } else {
    splitError.value = 'Typ een aantal kleiner dan het totaal.'
  }
}
</script>

<template>
  <div class="qt-part">
    <div class="qt-part__main">
      <UiField
        v-slot="{ id }"
        label="Omschrijving"
      >
        <UiInput
          :id="id"
          v-model="part.description"
        />
      </UiField>
      <UiField
        v-slot="{ id, invalid }"
        label="Aantal"
        :error="numberError(part.quantity, 'quantity')"
      >
        <UiInput
          :id="id"
          :model-value="part.quantity"
          :invalid="invalid"
          inputmode="decimal"
          @update:model-value="typeQuantity"
        />
      </UiField>
      <UiField
        v-slot="{ id }"
        label="Eenheid"
      >
        <UiInput
          :id="id"
          v-model="part.unit"
        />
      </UiField>
      <UiField
        v-if="part.kind !== 'arbeid'"
        v-slot="{ id, invalid }"
        label="Prijs excl."
        :error="numberError(part.price)"
      >
        <UiInput
          :id="id"
          :model-value="part.price"
          :invalid="invalid"
          inputmode="decimal"
          @update:model-value="part.price = $event; part.price_manual = true"
        />
      </UiField>
      <UiField
        v-if="part.kind !== 'kosten' && !timeless"
        v-slot="{ id, invalid }"
        label="Min. per eenheid"
        :error="numberError(part.minutes)"
      >
        <UiInput
          :id="part.kind === 'artikel' ? timeFieldId(part.key) : id"
          v-model="part.minutes"
          :invalid="invalid"
          inputmode="decimal"
          aria-label="Installatietijd per eenheid in minuten"
          @change="typeTime(part)"
        />
      </UiField>
      <UiField
        v-slot="{ id }"
        label="Totaal"
      >
        <output
          :id="id"
          class="qt-line-total qt-part__total"
        >{{ total }}</output>
      </UiField>
      <UiButton
        class="qt-line-remove"
        variant="ghost"
        aria-label="Regel verwijderen"
        @click="emit('remove')"
      >
        ×
      </UiButton>
    </div>
    <div class="qt-part__extra">
      <label
        v-if="shown && part.kind === 'artikel'"
        class="qt-check"
      >
        <input
          type="checkbox"
          :checked="!part.hidden"
          :aria-label="`${part.description} tonen aan de klant`"
          @change="part.hidden = !part.hidden"
        >
        Tonen
      </label>
      <label
        v-if="part.kind === 'artikel'"
        class="qt-check"
      >
        <input
          v-model="part.prefab"
          type="checkbox"
          :aria-label="`${part.description} voorbereiden in de werkplaats`"
        >
        Prefab
      </label>
      <span
        v-if="part.code"
        class="qt-sub"
      >{{ part.code }}</span>
      <span
        v-if="stock !== null"
        class="qt-sub"
        :class="{ 'qt-low': short }"
      >{{ stock }} op voorraad</span>
      <UiPill
        v-if="part.kind === 'artikel' && part.article_id === null"
        tone="warning"
      >
        niet gekoppeld
      </UiPill>
      <UiPill
        v-if="!timeless && part.kind === 'artikel' && lacksTime(part)"
        tone="warning"
      >
        geen tijd
      </UiPill>
      <template v-if="!timeless && part.article_id !== null && part.time_manual && part.minutes !== ''">
        <UiPill tone="info">
          tijd alleen op deze offerte
        </UiPill>
        <button
          v-if="canSaveTimes"
          type="button"
          class="qt-textlink"
          @click="saveTimeAsDefault(part)"
        >
          Opslaan als standaard
        </button>
      </template>
      <ArticlePicker
        v-if="part.kind === 'artikel' && part.article_id === null && !locked"
        label="Artikel kiezen"
        :customer-id="form.customer_id"
        @pick="linkArticle(part, $event)"
      />
      <UiInput
        v-model="part.note"
        class="qt-part__note"
        aria-label="Interne notitie"
        placeholder="Interne notitie"
      />
      <template v-if="!locked">
        <UiSelect
          v-if="targets.length > 0"
          class="qt-part__move"
          aria-label="Verplaatsen naar"
          :model-value="NOWHERE"
          :options="moves"
          @update:model-value="$event === NOWHERE || emit('move', $event)"
        />
        <button
          v-if="!splitting && part.row === null"
          type="button"
          class="qt-textlink"
          @click="splitting = true"
        >
          Aantal splitsen
        </button>
        <UiField
          v-else-if="splitting"
          v-slot="{ id, describedBy, invalid }"
          label="Aantal in de nieuwe regel"
          :error="splitError"
        >
          <span class="qt-picker__row">
            <UiInput
              :id="id"
              v-model="splitQuantity"
              inputmode="decimal"
              :described-by="describedBy"
              :invalid="invalid"
            />
            <UiButton @click="split">
              Splitsen
            </UiButton>
          </span>
        </UiField>
      </template>
    </div>
  </div>
</template>
