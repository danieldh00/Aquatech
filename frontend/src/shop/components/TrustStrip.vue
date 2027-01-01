<script setup lang="ts">
// The trust strip at the decision moments: delivery time, free delivery, return, advice and payment. Only what is true.
import LeadTime from './LeadTime.vue'
import ShopIcon from './ShopIcon.vue'
import { shopPolicy, useShop } from '../context'
import { formatPrice, phoneLink } from '../format'

const props = withDefaults(defineProps<{ leadText?: string; freeFrom?: number; online?: boolean; business?: boolean | undefined }>(), { leadText: undefined, freeFrom: undefined, online: undefined, business: undefined })
const { layout, root } = useShop()
const policy = shopPolicy(layout)
const phone = layout.site.contact.phone
const business = props.business ?? layout.shop.business
const freeFrom = props.freeFrom ?? 0
const shown = Boolean(props.leadText) || freeFrom > 0 || !business || Boolean(phone) || props.online
</script>

<template>
  <ul v-if="shown" class="trust-strip" aria-label="Waarom bij ons bestellen"><li v-if="leadText"><ShopIcon name="truck" /><span><LeadTime :text="leadText" /></span></li><li v-if="freeFrom > 0"><ShopIcon name="tag" /><span>Gratis bezorgd vanaf {{ formatPrice(freeFrom) }}{{ business ? ' (incl. btw)' : '' }}</span></li><li v-if="!business"><ShopIcon name="back" /><span><a :href="`${root}${policy.withdrawal}`">{{ policy.days }} dagen bedenktijd</a> voor consumenten</span></li><li v-if="phone"><ShopIcon name="phone" /><span>Advies van vakmensen: <a :href="phoneLink(phone)">{{ phone }}</a></span></li><li v-if="online"><ShopIcon name="lock" /><span>Veilig betalen met iDEAL en andere methodes</span></li></ul>
</template>
