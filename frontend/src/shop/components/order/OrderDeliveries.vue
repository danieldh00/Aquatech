<script setup lang="ts">
// The card Levering of the order page (Melding: TAK-0649): per supplier delivery the heading, the steps, the lines and the
// address. Drawn once by the server, so the place in the list is a stable key. It shows only what the model gives: no carrier, number or sender,
// apart from the line that DHL asks for next to its own data (`credit`).
import type { OrderDelivery } from '../../model'

defineProps<{
  deliveries: OrderDelivery[]
  /** The delivery address of the order; empty for an order that is picked up. */
  address: string[]
}>()
</script>

<template>
  <div class="order-card order-deliveries"><h2>Levering</h2>
<section v-for="(delivery, index) in deliveries" :key="`levering-${index}`" class="order-delivery"><h3>{{ delivery.heading }}</h3>
<ol class="delivery-steps"><li v-for="(step, position) in delivery.steps" :key="step.label" :class="{ done: step.done }" :aria-current="position === delivery.reached - 1 ? 'step' : undefined">{{ step.label }}</li></ol>
<ul class="delivery-lines"><li v-for="(line, position) in delivery.lines" :key="position">{{ line.qty }} {{ line.name }}</li></ul>
<p v-if="delivery.credit" class="muted small">{{ delivery.credit }}</p></section>
<p v-if="address.length > 0" class="muted">Bezorgadres: {{ address.join(', ') }}</p></div>
</template>
