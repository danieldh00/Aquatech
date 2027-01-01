<script setup lang="ts">
import { computed } from 'vue'

import type { PreviewText } from '@/api/website-places'
import UiButton from '@/components/ui/UiButton.vue'
import UiDialog from '@/components/ui/UiDialog.vue'

/** What a copy of the example gets for one place, with every replaced name marked. */
const { texts } = defineProps<{ place: string, old: string, texts: PreviewText[] }>()
defineEmits<{ close: [] }>()

const count = (kind: string): number => texts.reduce((sum, text) => sum + text.segments.filter((part) => part.kind === kind).length, 0)
const kept = computed(() => count('kept'))
/** Two texts can have the same label. */
const shown = computed(() => texts.map((text, number) => ({ ...text, key: `text ${String(number)}`, segments: text.segments.map((part, at) => ({ ...part, key: `part ${String(at)}` })) })))
</script>

<template>
  <UiDialog
    open
    wide
    :title="`Voorbeeld: ${place}`"
    @update:open="$emit('close')"
  >
    <p>
      <mark class="site-new">{{ count('new') }} keer aangepast</mark><template v-if="kept > 0">
        en <mark class="site-kept">{{ kept }} keer blijft de naam {{ old }} staan</mark>, zoals in "uit Nunspeet" en in ons adres. Klopt een plek niet? Pas hem aan in het concept.
      </template><template v-else>.</template>
      Al het andere is gelijk aan de voorbeeldpagina.
    </p>
    <dl class="site-texts">
      <template
        v-for="text in shown"
        :key="text.key"
      >
        <dt>{{ text.label }}</dt>
        <dd>
          <template
            v-for="part in text.segments"
            :key="part.key"
          >
            <mark
              v-if="part.kind"
              :class="part.kind === 'new' ? 'site-new' : 'site-kept'"
            >{{ part.text }}</mark><template v-else>{{ part.text }}</template>
          </template>
        </dd>
      </template>
    </dl>
    <template #actions>
      <UiButton
        variant="primary"
        @click="$emit('close')"
      >
        Sluiten
      </UiButton>
    </template>
  </UiDialog>
</template>

<style scoped>
.site-texts {
  max-height: 60vh;
  margin-bottom: 0;
  overflow-y: auto;
}

.site-texts dt {
  font-weight: 600;
}

.site-texts dd {
  margin: 0 0 12px;
  overflow-wrap: anywhere;
  white-space: pre-line;
}

mark {
  padding: 0 4px;
  border-radius: 4px;
  color: inherit;
}

.site-new {
  background: color-mix(in srgb, var(--color-success) 25%, transparent);
}

.site-kept {
  background: color-mix(in srgb, var(--color-warning) 30%, transparent);
}
</style>
