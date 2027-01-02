<script setup lang="ts">
import { computed } from 'vue'
import { RouterLink } from 'vue-router'

import type { Article, Category, CodeProposal } from '@/api/articles'
import ArticleCodeChange from '@/components/articles/ArticleCodeChange.vue'
import ArticleTextarea from '@/components/articles/ArticleTextarea.vue'
import CategoryQuickAdd from '@/components/articles/CategoryQuickAdd.vue'
import { OPTION_VALUE_INFO, OPTION_VALUE_LABEL, OPTION_VALUE_PLACEHOLDER } from '@/components/articles/optionValue'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiField from '@/components/ui/UiField.vue'
import UiFormGrid from '@/components/ui/UiFormGrid.vue'
import UiHelp from '@/components/ui/UiHelp.vue'
import UiInput from '@/components/ui/UiInput.vue'
import UiSelect from '@/components/ui/UiSelect.vue'

import { can } from '@/session'
import { numberToInput } from '@/utils/money'

import type { ArticleFormState, NewArticleMeta, SelectOption } from './article-form'

/** The Basis card of the article screen: code and kind of a new article, name, unit, category, VAT, weight, stock flags and notes. */
const props = defineProps<{
  article: Article
  isNew: boolean
  isGroup: boolean
  parentGroup: Article | null
  proposal: CodeProposal | null
  rebuilding: boolean
  categories: readonly Category[]
  kindOptions: SelectOption[]
  unitChoices: SelectOption[]
  categoryOptions: SelectOption[]
  vatOptions: SelectOption[]
  priceErrors: Record<string, string>
  fieldError: (field: string) => string | undefined
  busy: boolean
}>()
const emit = defineEmits<{ submit: []; categoryCreated: [id: string]; codeChanged: [article: Article] }>()
const form = defineModel<ArticleFormState>('form', { required: true })
const newMeta = defineModel<NewArticleMeta>('newMeta', { required: true })
/** A new composed product adds up its parts; one that already has a sale price keeps it until the user chooses (Melding: TAK-0373). */
function toggleComposed(): void {
  form.value.composed = !form.value.composed
  if (form.value.composed && form.value.sale.trim() === '') form.value.priceMode = 'onderdelen'
  if (!form.value.composed && form.value.priceMode === 'onderdelen') form.value.priceMode = 'vast'
}
/** What still needs attention while "Uitlopend" is ticked: goods on their way and composed products that need it (Melding: TAK-0589). */
const phaseOutWarning = computed(() => {
  const facts = props.article.phase_out_facts
  if (!form.value.phaseOut || !facts) return ''
  const texts: string[] = []
  if (facts.used_in.length > 0) {
    texts.push(`Dit artikel zit in ${facts.used_in.join(', ')}. ${facts.no_stock ? 'Het is op: vervang het onderdeel daar. Daarna gaat dit artikel vanzelf naar het archief.' : 'Vervang het onderdeel daar voordat het op is.'}`)
  }
  if (facts.purchase_orders.length > 0) texts.push(`Er staat nog voorraad in bestelling: ${facts.purchase_orders.join(', ')}. Annuleer die zelf als je het artikel niet meer wilt ontvangen.`)
  return texts.join(' ')
})
const inheritedMinutes = computed(() => numberToInput(props.article.install_minutes_inherited))
</script>

<template>
  <form
    novalidate
    @submit.prevent="emit('submit')"
  >
    <UiCard
      title="Basis"
      start-open
    >
      <UiFormGrid>
        <template v-if="isNew">
          <template v-if="parentGroup !== null">
            <p class="full">
              Hoofdproduct:
              <RouterLink :to="{ name: 'article', params: { id: parentGroup.id } }">
                {{ parentGroup.code }} {{ parentGroup.name }}
              </RouterLink>
            </p>
            <UiField
              v-for="option in parentGroup.options ?? []"
              :key="option.name"
              v-slot="{ id, describedBy }"
              :label="(parentGroup.options ?? []).length === 1 ? OPTION_VALUE_LABEL : option.name"
              :hint="(parentGroup.options ?? []).length === 1 ? OPTION_VALUE_INFO : undefined"
              :status="option.values.length > 0 ? `Bestaand: ${option.values.join(', ')}. Een nieuwe waarde mag ook.` : undefined"
              :error="fieldError(`values.${option.name}`)"
            >
              <UiInput
                :id="id"
                v-model="newMeta.values[option.name]"
                :disabled="rebuilding"
                :described-by="describedBy"
                :placeholder="OPTION_VALUE_PLACEHOLDER"
                autocomplete="off"
              />
            </UiField>
          </template>
          <label
            v-else
            class="full checkbox"
          >
            <input
              v-model="newMeta.isGroup"
              type="checkbox"
              :disabled="rebuilding"
            >
            Artikelgroep (met subartikelen, zonder eigen voorraad)
          </label>
          <UiField
            v-if="parentGroup === null"
            v-slot="{ id, describedBy, invalid }"
            class="full"
            label="Soort"
            hint="Met een soort bouwt het systeem de code: MERK.SOORT.DIAMETER.DRAADMAAT."
            :error="fieldError('sub_group_id')"
          >
            <UiSelect
              :id="id"
              v-model="newMeta.kind"
              :disabled="rebuilding"
              :described-by="describedBy"
              :invalid="invalid"
              :options="kindOptions"
            />
          </UiField>
          <template v-if="newMeta.kind !== ''">
            <UiField
              v-slot="{ id, describedBy, invalid }"
              label="Diameter"
              :error="fieldError('diameter')"
            >
              <UiInput
                :id="id"
                v-model="newMeta.diameter"
                :disabled="rebuilding"
                inputmode="numeric"
                :described-by="describedBy"
                :invalid="invalid"
                autocomplete="off"
              />
            </UiField>
            <UiField
              v-slot="{ id, describedBy, invalid }"
              label="Draadmaat"
              hint="Bijvoorbeeld ¾&quot; of 1 1/4&quot;."
              :error="fieldError('thread')"
            >
              <UiInput
                :id="id"
                v-model="newMeta.thread"
                :disabled="rebuilding"
                :described-by="describedBy"
                :invalid="invalid"
                autocomplete="off"
              />
            </UiField>
            <p
              class="full"
              aria-live="polite"
            >
              <template v-if="proposal?.code">
                Code: <strong>{{ proposal.code }}</strong>
                <span v-if="proposal.taken"> (al in gebruik)</span>
              </template>
              <template v-else-if="proposal?.error">
                {{ proposal.error }}
              </template>
            </p>
          </template>
          <UiField
            v-else
            v-slot="{ id, describedBy, invalid }"
            class="full"
            label="Code"
            hint="Een uitgegeven code verandert nooit."
            :error="fieldError('code')"
          >
            <UiInput
              :id="id"
              v-model="newMeta.code"
              :disabled="rebuilding"
              :described-by="describedBy"
              :invalid="invalid"
              autocomplete="off"
            />
          </UiField>
        </template>
        <UiField
          v-else
          v-slot="{ id, describedBy }"
          label="Code"
          status="Alleen een beheerder kan de code wijzigen."
        >
          <UiInput
            :id="id"
            :model-value="article.code"
            :described-by="describedBy"
            disabled
          />
          <ArticleCodeChange
            :article="article"
            @saved="emit('codeChanged', $event)"
          />
        </UiField>
        <UiField
          v-slot="{ id, describedBy, invalid }"
          label="Naam"
          required
          :error="fieldError('name')"
        >
          <UiInput
            :id="id"
            v-model="form.name"
            :described-by="describedBy"
            :invalid="invalid"
            autocomplete="off"
          />
        </UiField>
        <UiField
          v-slot="{ id, describedBy, invalid }"
          label="Eenheid"
          :error="fieldError('unit')"
        >
          <UiSelect
            :id="id"
            v-model="form.unit"
            :described-by="describedBy"
            :invalid="invalid"
            :options="unitChoices"
          />
        </UiField>
        <UiField
          v-slot="{ id, describedBy, invalid }"
          label="EAN-code"
          hint="De streepjescode op het product, één per artikel. Niet de Fabrikantcode en niet de Leverancierscode."
          :error="fieldError('ean')"
        >
          <UiInput
            :id="id"
            v-model="form.ean"
            inputmode="numeric"
            :described-by="describedBy"
            :invalid="invalid"
            autocomplete="off"
          />
        </UiField>
        <UiField
          v-slot="{ id, describedBy, invalid }"
          label="Categorie"
          :error="fieldError('category_id')"
        >
          <UiSelect
            :id="id"
            v-model="form.categoryId"
            :described-by="describedBy"
            :invalid="invalid"
            :options="categoryOptions"
          />
        </UiField>
        <CategoryQuickAdd
          :categories="categories"
          @created="emit('categoryCreated', $event)"
        />
        <UiField
          v-slot="{ id, describedBy, invalid }"
          label="Btw"
          :error="fieldError('vat_rate')"
        >
          <UiSelect
            :id="id"
            v-model="form.vat"
            :described-by="describedBy"
            :invalid="invalid"
            :options="vatOptions"
          />
        </UiField>
        <UiField
          v-slot="{ id, describedBy, invalid }"
          label="Omzetgroep"
          :error="fieldError('revenue_group')"
        >
          <UiInput
            :id="id"
            v-model="form.revenueGroup"
            :described-by="describedBy"
            :invalid="invalid"
            autocomplete="off"
          />
        </UiField>
        <UiField
          v-slot="{ id, describedBy, invalid }"
          label="Gewicht (gram)"
          :error="priceErrors.weight ?? fieldError('weight_grams')"
        >
          <UiInput
            :id="id"
            v-model="form.weight"
            inputmode="numeric"
            :described-by="describedBy"
            :invalid="invalid"
          />
        </UiField>
        <UiField
          v-slot="{ id, describedBy, invalid }"
          label="Inhoud per eenheid"
          :error="priceErrors.unitContent ?? fieldError('unit_content')"
        >
          <UiInput
            :id="id"
            v-model="form.unitContent"
            :described-by="describedBy"
            :invalid="invalid"
            autocomplete="off"
          />
        </UiField>
        <UiField
          v-slot="{ id, describedBy, invalid }"
          label="Installatietijd per eenheid (min)"
          hint="Voor de uren op een installatie-offerte."
          :status="inheritedMinutes === '' ? undefined : `Leeg = ${inheritedMinutes} min uit groep.`"
          :error="priceErrors.installMinutes ?? fieldError('install_minutes_hundredths')"
        >
          <UiInput
            :id="id"
            v-model="form.installMinutes"
            inputmode="decimal"
            :placeholder="inheritedMinutes === '' ? undefined : `${inheritedMinutes} (uit groep)`"
            :described-by="describedBy"
            :invalid="invalid"
          />
        </UiField>
        <div
          v-if="!isGroup"
          class="full checkbox"
        >
          <UiHelp
            id="composed-hint"
            text="Opgebouwd uit andere artikelen. Kies de onderdelen hieronder in het blok Samenstelling."
          >
            <label>
              <input
                :checked="form.composed"
                type="checkbox"
                aria-describedby="composed-hint"
                :disabled="!can('artikelen.prijzen')"
                @change="toggleComposed"
              >
              Samengesteld product
            </label>
          </UiHelp>
        </div>
        <div class="full checkbox">
          <label>
            <input
              v-model="form.stockManaged"
              type="checkbox"
            >
            Voorraad bijhouden
          </label>
        </div>
        <div
          v-if="!isGroup"
          class="full checkbox"
        >
          <UiHelp
            id="supplier-delivers-hint"
            text="Een webshopbestelling met dit artikel zet een inkooporder klaar bij de voorkeursleverancier, met het adres van de klant."
          >
            <label>
              <input
                v-model="form.supplierDelivers"
                type="checkbox"
                aria-describedby="supplier-delivers-hint"
              >
              Laten leveren door leverancier
            </label>
          </UiHelp>
        </div>
        <div
          v-if="!isNew && !isGroup && (!form.composed || form.phaseOut)"
          class="full checkbox"
        >
          <UiHelp
            id="phase-out-hint"
            text="Wordt niet meer bijbesteld en is te koop zolang de voorraad strekt. Is alles verkocht en geleverd, dan gaat het vanzelf naar het archief."
          >
            <label>
              <input
                v-model="form.phaseOut"
                type="checkbox"
                aria-describedby="phase-out-hint"
              >
              Uitlopend
            </label>
          </UiHelp>
          <UiAlert
            v-if="fieldError('phase_out')"
            tone="error"
          >
            {{ fieldError('phase_out') }}
          </UiAlert>
          <UiAlert
            v-if="phaseOutWarning"
            tone="warning"
          >
            {{ phaseOutWarning }}
          </UiAlert>
        </div>
        <UiField
          v-slot="{ id, describedBy, invalid }"
          class="full"
          label="Notities"
          :error="fieldError('notes')"
        >
          <ArticleTextarea
            :id="id"
            v-model="form.notes"
            :described-by="describedBy"
            :invalid="invalid"
            :rows="3"
          />
        </UiField>
      </UiFormGrid>
    <div class="card-actions">
      <UiButton
        type="submit"
        variant="primary"
        :busy="busy"
      >
        Opslaan
      </UiButton>
    </div>
    </UiCard>
  </form>
</template>

<style scoped>
.checkbox label {
  display: inline-flex;
  align-items: center;
  gap: 8px;
  min-height: var(--target-min);
}

.checkbox :deep(.ui-help + .ui-alert) {
  margin-top: 8px;
}

.card-actions {
  margin-top: 16px;
}
</style>
