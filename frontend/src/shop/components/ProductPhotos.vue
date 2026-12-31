<script setup lang="ts">
// The pictures of a product with more than one (Melding: TAK-0634): the main one large and below it a row of small ones.
// productfotos.js puts the chosen one in the large place; without that script a small one opens its picture.
import { productImageSrc } from '../format'

defineProps<{ images: string[]; name: string; root: string }>()
</script>

<template>
  <div class="product-photos">
    <div class="product-image large"><img v-if="images[0]" :src="productImageSrc(root, images[0], 'middel')" :alt="name" width="1100" height="1100" fetchpriority="high" data-main-photo></div>
    <ul aria-label="Foto's">
      <li v-for="(image, index) in images" :key="image"><a :href="productImageSrc(root, image, 'middel')" :aria-current="index === 0 ? 'true' : undefined"><img :src="productImageSrc(root, image, 'miniatuur')" :alt="`Foto ${String(index + 1)} van ${String(images.length)}`" width="72" height="72"></a></li>
    </ul>
  </div>
</template>
