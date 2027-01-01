<script setup lang="ts">
import type { SubItemRowCheck } from '@/api/articles'
import UiButton from '@/components/ui/UiButton.vue'

/** Cell "Melding" of the Subartikelen list: what saving does with the row, and the choice for a doubtful row (TAK-0643). */
defineProps<{ id: string; check: SubItemRowCheck | undefined; linked: boolean }>()
const emit = defineEmits<{ link: [articleId: string]; unlink: []; confirm: [] }>()
</script>

<template>
  <div class="message">
    <span
      :id="id"
      :class="`message__text message__text--${check?.action ?? 'none'}`"
      role="status"
    >{{ check?.message }}</span>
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
