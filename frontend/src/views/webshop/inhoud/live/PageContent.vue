<script setup lang="ts">
import { provide } from 'vue'

import { EDIT_KEY } from '@/shop/edit-context'
import CmsPage from '@/shop/pages/CmsPage.vue'
import HomePage from '@/shop/pages/HomePage.vue'

import type { ShownPage } from './use-page-draft'

/**
 * The page itself, drawn by the components of the shop (ADR 0177). While editing it gives them the marks by which the editor
 * finds the blocks, texts and pictures; for the example (`editing` off) they draw exactly what a visitor gets.
 */
const props = defineProps<{ page: ShownPage, editing: boolean }>()

const line = { contenteditable: 'plaintext-only', spellcheck: 'false' }

if (props.editing) {
  provide(EDIT_KEY, {
    block: (key) => ({ 'data-block': key }),
    text: (path, placeholder) => ({ ...line, 'data-text': path, 'data-placeholder': placeholder }),
    rich: (path) => ({ contenteditable: 'true', spellcheck: 'false', 'data-rich': path, 'data-placeholder': 'Typ hier je tekst' }),
    picture: (path) => ({ 'data-picture': path }),
    page: (field, placeholder) => ({ ...line, 'data-page': field, 'data-placeholder': placeholder }),
  })
}
</script>

<template>
  <HomePage
    v-if="page.component === 'home'"
    :model="page.model"
  />
  <CmsPage
    v-else
    :model="page.model"
  />
</template>
