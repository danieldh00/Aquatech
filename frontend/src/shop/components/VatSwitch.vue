<script setup lang="ts">
// The switch in the header to show prices incl. or excl. VAT: plain links that remember the choice (TAK-0028).
import { useShop } from '../context'

const { layout, root } = useShop()
</script>

<template>
  <nav class="vat-switch" aria-label="Prijzen tonen" title="Prijzen tonen inclusief of exclusief 21% btw"><a :href="`${root}btw/incl/`" :aria-current="layout.shop.exclVat ? undefined : 'true'" rel="nofollow">Incl.<span class="vat-word"> btw</span></a><a :href="`${root}btw/excl/`" :aria-current="layout.shop.exclVat ? 'true' : undefined" rel="nofollow">Excl.<span class="vat-word"> btw</span></a></nav>
</template>
