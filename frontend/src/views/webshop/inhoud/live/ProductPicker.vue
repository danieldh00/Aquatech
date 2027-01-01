<script setup lang="ts">
import { computed, onBeforeUnmount, ref, useId, watch } from 'vue'

import UiHelp from '@/components/ui/UiHelp.vue'
import { fetchShopProducts, searchShopProducts, type PickedProduct } from '@/api/webshop-content'
import { formatPrice, productImageSrc } from '@/shop/format'

import EditorIcon from '@/page-builder/EditorIcon.vue'

/**
 * Picks articles of the webshop by name, picture and price instead of typing codes (ADR 0177). The chosen ones stand on top
 * in their order; searching shows the articles that a visitor can buy.
 */
const props = defineProps<{ modelValue: string[], max: number, label: string, hint?: string }>()
const emit = defineEmits<{ 'update:modelValue': [codes: string[]] }>()

const hintId = useId()
const known = ref(new Map<string, PickedProduct>())
const query = ref('')
const found = ref<PickedProduct[]>([])
const failed = ref(false)
const searched = ref(false)

function remember(products: readonly PickedProduct[]): void {
  const next = new Map(known.value)
  products.forEach((product) => { next.set(product.code, product) })
  known.value = next
}

/** The chosen codes with their article; a code the shop does not have (any more) stays visible to take it out. */
const chosen = computed(() => props.modelValue.map((code) => known.value.get(code) ?? { code, name: 'Niet in de webshop', image: '', price_cents: null }))
const full = computed(() => props.modelValue.length >= props.max)

watch(() => props.modelValue.filter((code) => !known.value.has(code)).join(), async (missing) => {
  if (missing === '') return
  try {
    remember(await fetchShopProducts(props.modelValue))
  } catch {
    failed.value = true
  }
}, { immediate: true })

let timer: ReturnType<typeof setTimeout> | undefined
let request: AbortController | null = null

async function search(): Promise<void> {
  request?.abort()
  const current = new AbortController()
  request = current
  try {
    const products = await searchShopProducts(query.value.trim(), current.signal)
    remember(products)
    found.value = products
    searched.value = true
    failed.value = false
  } catch {
    failed.value = !current.signal.aborted
  }
}

/** Searches a moment after the last key; the empty box shows the first articles. */
function type(event: Event): void {
  query.value = (event.target as HTMLInputElement).value
  clearTimeout(timer)
  timer = setTimeout(() => { void search() }, 250)
}

function toggle(code: string): void {
  if (props.modelValue.includes(code)) emit('update:modelValue', props.modelValue.filter((candidate) => candidate !== code))
  else if (!full.value) emit('update:modelValue', [...props.modelValue, code])
}

function up(index: number): void {
  const codes = [...props.modelValue]
  const [code] = codes.splice(index, 1)
  if (code !== undefined) codes.splice(index - 1, 0, code)
  emit('update:modelValue', codes)
}

onBeforeUnmount(() => {
  clearTimeout(timer)
  request?.abort()
})
</script>

<template>
  <div
    class="live-field"
    role="group"
    :aria-label="label"
    :aria-describedby="hint ? hintId : undefined"
  >
    <UiHelp
      :id="hintId"
      :text="hint"
    >
      <span class="live-label">{{ label }} ({{ modelValue.length }} van {{ max }})</span>
    </UiHelp>
    <ul
      v-if="chosen.length"
      class="live-products"
    >
      <li
        v-for="(product, index) in chosen"
        :key="product.code"
      >
        <img
          v-if="product.image"
          :src="productImageSrc('/', product.image, 'miniatuur')"
          alt=""
        >
        <span
          v-else
          class="live-no-photo"
        />
        <span class="live-product-name">{{ product.name }}<small>{{ product.code }}</small></span>
        <button
          type="button"
          class="live-mini"
          :disabled="index === 0"
          :aria-label="`${product.name} omhoog`"
          @click="up(index)"
        >
          <EditorIcon name="up" />
        </button>
        <button
          type="button"
          class="live-mini"
          :aria-label="`${product.name} weghalen`"
          @click="toggle(product.code)"
        >
          <EditorIcon name="close" />
        </button>
      </li>
    </ul>
    <input
      type="search"
      class="live-input"
      placeholder="Zoek op naam of artikelnummer"
      aria-label="Zoek een artikel"
      :value="query"
      @focus="searched || search()"
      @input="type"
    >
    <p
      v-if="failed"
      class="live-error"
    >
      De artikelen kunnen niet worden geladen.
    </p>
    <ul
      v-else-if="found.length"
      class="live-products found"
    >
      <li
        v-for="product in found"
        :key="product.code"
      >
        <label>
          <input
            type="checkbox"
            :checked="modelValue.includes(product.code)"
            :disabled="full && !modelValue.includes(product.code)"
            @change="toggle(product.code)"
          >
          <img
            v-if="product.image"
            :src="productImageSrc('/', product.image, 'miniatuur')"
            alt=""
            loading="lazy"
          >
          <span
            v-else
            class="live-no-photo"
          />
          <span class="live-product-name">{{ product.name }}<small>{{ product.code }}</small></span>
          <b>{{ formatPrice(product.price_cents / 100) }}</b>
        </label>
      </li>
    </ul>
    <p
      v-else-if="searched"
      class="live-note"
    >
      Geen artikelen gevonden.
    </p>
  </div>
</template>
