<script setup lang="ts">
import type { SubItemRowCheck } from '@/api/articles'
import UiButton from '@/components/ui/UiButton.vue'

/**
 * Cell "Melding" of the Subartikelen list: what saving does with the row, what the PDF says about its number, and the choice for a
 * doubtful row (TAK-0643).
 */
defineProps<{ id: string; check: SubItemRowCheck | undefined; linked: boolean; remark: string }>()
const emit = defineEmits<{ link: [articleId: string]; unlink: []; confirm: [] }>()
</script>

<template>
  <div class="message">
    <div
      :id="id"
      class="message__texts"
      role="status"
    >
      <span
        v-if="check?.message"
        :class="`message__text--${check.action}`"
      >{{ check.message }}</span>
      <span
        v-if="remark"
        class="message__text--ask"
      >{{ remark }}</span>
    </div>
    <div
      v-if="check?.action === 'ask' || linked"
      class="message__choice"
    >
      <UiButton
        v-if="linked"
        @click="emit('unlink')"
      >
        Niet koppelen
      </UiButton>
      <template v-else-if="check">
        <UiButton
          v-if="check.linkable && check.article"
          @click="emit('link', check.article.id)"
        >
          Koppelen
        </UiButton>
        <UiButton @click="emit('confirm')">
          Toch nieuw
        </UiButton>
      </template>
    </div>
  </div>
</template>

<style scoped>
.message {
  display: grid;
  gap: 6px;
  min-width: 14rem;
  white-space: normal;
  font-size: 0.8125rem;
}

.message__texts {
  display: grid;
  gap: 4px;
}

.message__text--refuse {
  color: var(--color-danger);
}

.message__text--ask,
.message__text--incomplete {
  padding: 4px 8px;
  border-radius: 6px;
  background: var(--color-warn-soft);
}

.message__choice {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
}
</style>
