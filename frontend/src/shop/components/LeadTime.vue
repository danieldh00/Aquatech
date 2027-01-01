<script setup lang="ts">
// A text that may be a lead time, with the "?" behind it when it is one (Melding: TAK-0633). Not inside a link.
import { useId } from 'vue'
import SpecHelp from './SpecHelp.vue'
import { useShop } from '../context'
import { isLeadTime, leadHelp } from '../lead-time'

defineProps<{ text: string }>()
const { layout } = useShop()
const id = `uitleg-levertijd-${useId()}`
</script>

<template>
  {{ text }}<SpecHelp v-if="isLeadTime(text)" :id="id" name="de levertijd" :text="leadHelp(layout)" />
</template>
