<script setup lang="ts">
// An image from Beheer, as imageHtml() in the old storefront draws it: a picture with a WebP source when the file has
// one, otherwise a plain img. The model gives root-less addresses; the relative root is added here.
import type { HomeImage } from '../model'
import { useShop } from '../context'

const props = withDefaults(defineProps<{ image: HomeImage; sizes?: string; lazy?: boolean; width?: number; height?: number; fetchpriority?: 'auto' | 'low' | 'high' }>(), { sizes: '100vw', lazy: false, width: undefined, height: undefined, fetchpriority: undefined })
const { root } = useShop()
</script>

<template>
  <picture v-if="props.image.webp"><source type="image/webp" :srcset="props.image.webp.sources.map((source) => (source.width ? `${root}${source.src} ${source.width}w` : `${root}${source.src}`)).join(', ')" :sizes="props.image.webp.withSizes ? props.sizes : undefined"><img :src="`${root}${image.src}`" alt="" :loading="lazy ? 'lazy' : undefined" :width="width" :height="height" :fetchpriority="fetchpriority"></picture>
  <img v-else :src="`${root}${image.src}`" alt="" :loading="lazy ? 'lazy' : undefined" :width="width" :height="height" :fetchpriority="fetchpriority">
</template>
