<script setup lang="ts">
// The form that puts an item in the cart; a disabled button when ordering is off.
import { useShop } from '../context'
import { sendsEvents } from '../measuring'

defineProps<{
  /** Article code (or cart code of a packaging). */
  code: string
  inStock: boolean
  /** Class of the form (card-order or product-order). */
  formClass: string
  /** The GA4 item as JSON for add_to_cart; empty without measuring. */
  item?: string
}>()
const { layout, root } = useShop()
</script>

<template>
  <div v-if="!layout.shop.ordering" :class="formClass"><input type="number" value="1" min="1" aria-label="Aantal" disabled><button class="button" type="button" disabled>In winkelwagen</button></div>
  <form v-else :class="formClass" method="post" :action="`${root}winkelwagen/`" :data-item="item && sendsEvents(layout.shop) ? item : undefined">
    <input type="hidden" name="action" value="add"><input type="hidden" name="code" :value="code" data-order-code>
    <input type="number" name="qty" value="1" min="1" max="99" aria-label="Aantal" :disabled="!inStock"><button class="button" type="submit" :disabled="!inStock">In winkelwagen</button>
  </form>
</template>
