<script setup lang="ts">
import { computed, ref, watch } from 'vue'

import { changeArticleCode, type Article } from '@/api/articles'
import { ApiError, ApiValidationError } from '@/api/errors'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiDialog from '@/components/ui/UiDialog.vue'
import UiField from '@/components/ui/UiField.vue'
import UiInput from '@/components/ui/UiInput.vue'
import { can } from '@/session'

/**
 * "Code wijzigen" next to the code of an article (TAK-0083, admins only) and the read-only list "Oude codes" with date
 * and user. The server follows the open documents and keeps the old code searchable.
 */
const props = defineProps<{ article: Article }>()
const emit = defineEmits<{ saved: [article: Article] }>()

const open = ref(false)
const code = ref('')
const busy = ref(false)
const error = ref<string | null>(null)

const oldCodes = computed(() => props.article.aliases.filter((entry) => entry.kind === 'oud' && entry.created_at))

watch(open, (isOpen) => {
  if (isOpen) {
    code.value = ''
    error.value = null
  }
})

function dateOf(value: string | null | undefined): string {
  return value ? new Date(value).toLocaleDateString('nl-NL', { dateStyle: 'medium' }) : ''
}

async function confirm(): Promise<void> {
  if (code.value.trim() === '') {
    error.value = 'Vul de nieuwe code in.'
    return
  }
  busy.value = true
  error.value = null
  try {
    const saved = await changeArticleCode(props.article.id, code.value.trim())
    open.value = false
    emit('saved', saved)
  } catch (caught) {
    if (caught instanceof ApiValidationError) error.value = Object.values(caught.fieldErrors).flat().join(' ')
    else error.value = caught instanceof ApiError ? caught.userMessage : 'Onbekende fout'
  } finally {
    busy.value = false
  }
}
</script>

<template>
  <div class="code-change">
    <UiButton
      v-if="can('artikelen.volledig')"
      @click="open = true"
    >
      Code wijzigen
    </UiButton>
    <p
      v-if="oldCodes.length > 0"
      class="old-codes"
    >
      Oude codes:
      <span
        v-for="entry in oldCodes"
        :key="entry.alias"
      >{{ entry.alias }} ({{ dateOf(entry.created_at) }}<template v-if="entry.by">, {{ entry.by }}</template>)</span>
    </p>
    <UiDialog
      v-model:open="open"
      title="Code wijzigen"
    >
      <p>Huidige code: <strong>{{ article.code }}</strong></p>
      <UiField
        v-slot="{ id, describedBy }"
        label="Nieuwe code"
      >
        <UiInput
          :id="id"
          v-model="code"
          autocomplete="off"
          :described-by="describedBy"
        />
      </UiField>
      <p class="warning">
        De code wordt overal aangepast (voorraad, orders, offertes, webshop). Oude code blijft vindbaar.
      </p>
      <UiAlert
        v-if="error"
        tone="error"
      >
        {{ error }}
      </UiAlert>
      <template #actions>
        <UiButton @click="open = false">
          Annuleren
        </UiButton>
        <UiButton
          variant="primary"
          :busy="busy"
          @click="confirm"
        >
          Wijzigen
        </UiButton>
      </template>
    </UiDialog>
  </div>
</template>

<style scoped>
.code-change {
  display: flex;
  flex-direction: column;
  align-items: flex-start;
  gap: 6px;
  margin-top: 6px;
}

.old-codes {
  margin: 0;
  font-size: var(--text-sm, 0.875rem);
}

.old-codes span + span::before {
  content: ', ';
}

.warning {
  margin: 12px 0 0;
}
</style>
