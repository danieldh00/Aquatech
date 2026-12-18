<script setup lang="ts">
// The block that promotes the free planner (main categories about irrigation); shown only while the planner is on.
import { useShop } from '../context'

const { layout, root } = useShop()
</script>

<template>
  <section v-if="layout.plannerOn" class="planner-promo"><div class="wrap"><div class="planner-promo-card"><div class="planner-promo-top"><div><h2>Ontwerp je beregening gratis</h2><p>Teken je tuin in onze planner en bestel de complete materiaallijst in één keer.</p></div><a class="button" :href="`${root}planner/`">Naar de planner <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14M13 6l6 6-6 6" /></svg></a></div><ol class="planner-promo-steps"><li><span class="planner-promo-num">1</span><div><b>Teken je tuin</b><span>Upload een foto of plattegrond, of teken zelf.</span></div></li><li><span class="planner-promo-num">2</span><div><b>Sproeiers plaatsen</b><span>De planner rekent druk, debiet en zones uit.</span></div></li><li><span class="planner-promo-num">3</span><div><b>Bestel alles in één keer</b><span>Complete materiaallijst direct in je winkelwagen.</span></div></li></ol></div></div></section>
</template>
