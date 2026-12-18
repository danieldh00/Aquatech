<script setup lang="ts">
import ClassShippingHint from '@/components/webshop/ClassShippingHint.vue'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiField from '@/components/ui/UiField.vue'
import UiFormGrid from '@/components/ui/UiFormGrid.vue'
import UiInput from '@/components/ui/UiInput.vue'
import UiSelect from '@/components/ui/UiSelect.vue'
import { SECTION_LABELS, SECTIONS } from '@/api/quotes'
import { formatCents } from '@/utils/money'
import { useQuoteEditorContext } from './useQuoteEditor'

/** Block Regels of the quote: article search and the lines per section. */
const { addLine, amountOf, applyClassCost, articleResults, articleSearch, articleSection, classBusy, classError, classQuote, discountError, discountOptions, form, kindOf, kindOptions, lineError, linesOf, locked, marginLow, marginText, pickArticle, removeLine, saving, sectionAmount, sectionOptions, setKind, shippingLineCents, vatOptions } = useQuoteEditorContext()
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
          v-slot="{ id, describedBy }"
          label="Toevoegen aan"
        >
          <UiSelect
            :id="id"
            v-model="articleSection"
            :described-by="describedBy"
            :options="sectionOptions"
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
      v-for="section in SECTIONS"
      :key="section"
    >
      <h3 class="qt-section-title">
        <span>{{ SECTION_LABELS[section] }}</span>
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
              :error="lineError(line, 'quantity')"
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
              :error="lineError(line, 'unit_price_cents')"
            >
              <UiInput
                :id="id"
                v-model="line.price"
                inputmode="decimal"
                :described-by="describedBy"
                :invalid="invalid"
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
          </div>
          <p
            v-if="marginText(line)"
            class="qt-sub"
          >
            <span :class="{ 'qt-low': marginLow(line) }">{{ marginText(line) }}</span>
          </p>
        </div>
      </div>
      <div class="qt-actions">
        <UiButton @click="addLine(section)">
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
        v-slot="{ id, describedBy }"
        :label="form.discount_type === 'amount' ? 'Kortingsbedrag' : 'Kortingspercentage'"
      >
        <UiInput
          :id="id"
          v-model="form.discount_value"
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
  </UiCard>
</template>
