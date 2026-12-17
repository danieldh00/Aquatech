<script setup lang="ts">
import UiCard from '@/components/ui/UiCard.vue'

/**
 * A block of the article screen shown on a new article before it exists on the server (TAK-0166): same title and place as
 * on an existing article, with one line that says what to fill in first. As soon as the background draft exists the real
 * block replaces it, so "+ Artikel" and "+ Nieuw subartikel" show every block of an existing article from the start.
 */
defineProps<{ title: string; message: string }>()
</script>

<template>
  <UiCard :title="title">
    <p
      class="hint"
      data-testid="article-pending"
    >
      {{ message }}
    </p>
  </UiCard>
</template>

