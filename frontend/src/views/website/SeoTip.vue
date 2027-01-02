<script setup lang="ts">
import { computed } from 'vue'

import type { SeoCheck } from '@/api/website-tips'

import { LEVELS, photosFor } from './seo'

/** What one SEO check says: how sure it is, why it matters and the page of Google it comes from. */
const { check } = defineProps<{ check: SeoCheck }>()
defineSlots<{ default(): unknown }>()
const level = computed(() => LEVELS[check.level])
const photos = computed(() => photosFor(check.check))
</script>

<template>
  <div
    class="seo-tip"
    :class="`seo-tip--${check.level}`"
  >
    <p class="seo-head">
      <span class="seo-level">{{ level.label }}</span>
      <strong>{{ check.title }}</strong>
    </p>
    <slot />
    <RouterLink
      v-if="photos"
      class="seo-link"
      :to="photos.to"
    >
      {{ photos.label }}
    </RouterLink>
    <p class="seo-hint">
      {{ check.advice }}
      <a
        v-if="check.source"
        :href="check.source"
        target="_blank"
        rel="noopener"
        :aria-label="`Uitleg van Google: ${check.title}`"
      >Uitleg van Google</a>
    </p>
  </div>
</template>

<style scoped>
.seo-tip {
  display: grid;
  min-width: 0;
  grid-template-columns: minmax(0, 1fr);
  gap: 6px;
  padding-left: 12px;
  border-left: 4px solid var(--tone);
  overflow-wrap: anywhere;
}

.seo-tip--error {
  --tone: var(--color-danger);
}

.seo-tip--advice {
  --tone: var(--color-warning);
}

.seo-tip--rule {
  --tone: var(--at-teal);
}

.seo-head {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  margin: 0;
  gap: 4px 8px;
}

.seo-level {
  padding: 1px 8px;
  border-radius: 999px;
  background: color-mix(in srgb, var(--tone) 14%, var(--color-surface));
  font-size: 0.75rem;
  font-weight: 600;
}

.seo-hint {
  max-width: 90ch;
  margin: 0;
  color: var(--color-text-muted);
  font-size: 0.875rem;
}

.seo-link {
  display: inline-block;
  min-height: 24px;
}
</style>
