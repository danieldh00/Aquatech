<script setup lang="ts">
import { computed, ref, watch } from 'vue'

import { ApiError } from '@/api/errors'
import { fetchArticleShippingClass, saveArticleShippingClass, type ArticleShippingClass } from '@/api/shippingClasses'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiField from '@/components/ui/UiField.vue'
import UiFormGrid from '@/components/ui/UiFormGrid.vue'
import UiInput from '@/components/ui/UiInput.vue'
import UiSelect from '@/components/ui/UiSelect.vue'
import { useSubmit } from '@/composables/useSubmit'

/**
 * Card "Verzending (webshop)" of an article (Melding: TAK-0080, ADR 0152): the shipping class that sets the webshop
 * shipping cost (default: follows the article group or category, with the class that applies now), an optional
 * quantity switch (from this total quantity another class) and a class per packaging (default: follows the article).
 * The classes themselves are managed in Beheer > Webshop > Verzenden.
 */

const props = defineProps<{ articleId: string }>()

const FOLLOWS = ''
const loaded = ref<ArticleShippingClass | null>(null)
const loadError = ref<string | null>(null)
const notice = ref<string | null>(null)
const localError = ref<string | null>(null)
const own = ref(FOLLOWS)
const switchQty = ref('')
const switchClass = ref(FOLLOWS)
const packagingClasses = ref<Record<string, string>>({})
const saving = useSubmit()

const classOptions = computed(() => (loaded.value?.classes ?? []).map((option) => ({ value: option.id, label: option.name })))
const ownOptions = computed(() => [{ value: FOLLOWS, label: loaded.value?.is_sub_item ? 'Volgt artikelgroep of categorie' : 'Volgt categorie' }, ...classOptions.value])
const packagingOptions = computed(() => [{ value: FOLLOWS, label: 'Volgt artikel' }, ...classOptions.value])
const switchOptions = computed(() => [{ value: FOLLOWS, label: 'Geen' }, ...classOptions.value])

/** "Nu geldt: Doos/rol (DPD) (van categorie Pompen)", from what the server sent. */
const appliesText = computed(() => {
  const applies = loaded.value?.applies
  if (applies === undefined) return ''
  const name = loaded.value?.classes.find((option) => option.id === applies.class_id)?.name
  if (name === undefined) return 'Nu geldt: geen verzendklasse; de webshop rekent de gewone verzendkosten.'
  if (applies.source === 'artikelgroep') return `Nu geldt: ${name} (van artikelgroep ${applies.source_name ?? ''})`
  if (applies.source === 'categorie') return `Nu geldt: ${name} (van categorie ${applies.source_name ?? ''})`
  return `Nu geldt: ${name}`
})

/** Fills the form from what the server sent. */
function fill(data: ArticleShippingClass): void {
  loaded.value = data
  own.value = data.shipping_class_id ?? FOLLOWS
  switchQty.value = data.switch_qty === null ? '' : String(data.switch_qty)
  switchClass.value = data.switch_class_id ?? FOLLOWS
  packagingClasses.value = Object.fromEntries(data.packagings.map((packaging) => [packaging.code, packaging.shipping_class_id ?? FOLLOWS]))
}

watch(
  () => props.articleId,
  async (id) => {
    loadError.value = null
    notice.value = null
    try {
      fill(await fetchArticleShippingClass(id))
    } catch (error) {
      loadError.value = error instanceof ApiError ? error.userMessage : 'Onbekende fout'
    }
  },
  { immediate: true },
)

async function save(): Promise<void> {
  notice.value = null
  localError.value = null
  const qtyText = switchQty.value.trim()
  const qty = qtyText === '' ? null : Number(qtyText)
  if (qty !== null && (!Number.isInteger(qty) || qty < 2)) {
    localError.value = 'Vul bij Vanaf aantal een heel getal van 2 of meer in.'
    return
  }
  if ((qty === null) !== (switchClass.value === FOLLOWS)) {
    localError.value = 'Vul Vanaf aantal én Verzendklasse vanaf dat aantal in, of laat beide leeg.'
    return
  }
  const data = loaded.value
  if (data === null) return
  const result: { saved: ArticleShippingClass | null } = { saved: null }
  const ok = await saving.run(async () => {
    result.saved = await saveArticleShippingClass(props.articleId, {
      shipping_class_id: own.value === FOLLOWS ? null : own.value,
      switch_qty: qty,
      switch_class_id: switchClass.value === FOLLOWS ? null : switchClass.value,
      packagings: data.packagings.map((packaging) => {
        const chosen = packagingClasses.value[packaging.code] ?? FOLLOWS
        return { code: packaging.code, shipping_class_id: chosen === FOLLOWS ? null : chosen }
      }),
    })
  })
  if (!ok || result.saved === null) return
  fill(result.saved)
  notice.value = 'De verzendklasse is opgeslagen.'
}
</script>

<template>
  <UiCard
    v-if="loadError"
    title="Verzending (webshop)"
  >
    <UiAlert tone="error">
      De verzendklasse kon niet worden geladen: {{ loadError }}
    </UiAlert>
  </UiCard>
  <form
    v-else-if="loaded"
    novalidate
    @submit.prevent="save"
  >
    <UiCard title="Verzending (webshop)">
      <UiAlert
        v-if="notice"
        tone="success"
      >
        {{ notice }}
      </UiAlert>
      <UiAlert
        v-if="localError ?? saving.error.value"
        tone="error"
      >
        {{ localError ?? saving.error.value }}
      </UiAlert>
      <p class="muted">
        De verzendklasse bepaalt de verzendkosten in de webshop. De klassen en tarieven staan in Beheer &gt; Webshop &gt;
        Verzenden.
      </p>
      <UiFormGrid :columns="3">
        <UiField
          v-slot="{ id, describedBy, invalid }"
          label="Verzendklasse"
          :hint="appliesText"
          :error="saving.fieldErrors.value.shipping_class_id?.[0]"
        >
          <UiSelect
            :id="id"
            v-model="own"
            :options="ownOptions"
            :described-by="describedBy"
            :invalid="invalid"
          />
        </UiField>
        <UiField
          v-slot="{ id, describedBy, invalid }"
          label="Vanaf aantal"
          hint="Optioneel: totaal in de winkelwagen, in basiseenheden."
          :error="saving.fieldErrors.value.switch_qty?.[0]"
        >
          <UiInput
            :id="id"
            v-model="switchQty"
            inputmode="numeric"
            autocomplete="off"
            :described-by="describedBy"
            :invalid="invalid"
          />
        </UiField>
        <UiField
          v-slot="{ id, describedBy, invalid }"
          label="Verzendklasse vanaf dat aantal"
          :error="saving.fieldErrors.value.switch_class_id?.[0]"
        >
          <UiSelect
            :id="id"
            v-model="switchClass"
            :options="switchOptions"
            :described-by="describedBy"
            :invalid="invalid"
          />
        </UiField>
        <UiField
          v-for="packaging in loaded.packagings"
          :key="packaging.code"
          v-slot="{ id, describedBy, invalid }"
          :label="`Verzendklasse ${packaging.name} (${packaging.factor} ×)`"
        >
          <UiSelect
            :id="id"
            v-model="packagingClasses[packaging.code]"
            :options="packagingOptions"
            :described-by="describedBy"
            :invalid="invalid"
          />
        </UiField>
      </UiFormGrid>
      <div class="form-actions">
        <UiButton
          type="submit"
          variant="primary"
          :busy="saving.busy.value"
        >
          Opslaan
        </UiButton>
      </div>
    </UiCard>
  </form>
</template>

<style scoped>
.muted {
  color: var(--color-text-muted);
}

.form-actions {
  display: flex;
  margin-top: 12px;
}
</style>
