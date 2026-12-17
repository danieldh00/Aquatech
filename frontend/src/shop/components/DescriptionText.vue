<script setup lang="ts">
// The blocks of a formatted description: headings, paragraphs with line breaks and lists, with bold parts.
import type { DescriptionBlock, DescriptionPart } from '../description'

defineProps<{ blocks: DescriptionBlock[] }>()
const key = (parts: DescriptionPart[], index: number): string => `${String(index)}:${parts.map((part) => part.text).join('')}`
</script>

<template>
  <template v-for="(block, index) in blocks" :key="index">
    <h3 v-if="block.kind === 'heading'"><template v-for="(part, partIndex) in block.parts" :key="partIndex"><strong v-if="part.bold">{{ part.text }}</strong><template v-else>{{ part.text }}</template></template></h3>
    <p v-else-if="block.kind === 'paragraph'"><template v-for="(line, lineIndex) in block.lines" :key="key(line, lineIndex)"><br v-if="lineIndex"><template v-for="(part, partIndex) in line" :key="partIndex"><strong v-if="part.bold">{{ part.text }}</strong><template v-else>{{ part.text }}</template></template></template></p>
    <ul v-else><li v-for="(item, itemIndex) in block.items" :key="key(item, itemIndex)"><template v-for="(part, partIndex) in item" :key="partIndex"><strong v-if="part.bold">{{ part.text }}</strong><template v-else>{{ part.text }}</template></template></li></ul>
  </template>
</template>
