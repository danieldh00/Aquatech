<script setup lang="ts">
import { useRoute } from 'vue-router'

import AanvraagView from './AanvraagView.vue'

/** Route screen of one aanvraag. The key remounts it when "Eerder gehad" opens another one (Melding: TAK-0627). */
const route = useRoute()
</script>

<template>
  <AanvraagView :key="String(route.params.id)" />
</template>
