<script setup lang="ts">
import { ref } from 'vue'

/** Shows recovery codes once, with a copy button. Each code works one time when the authenticator is lost. */
const props = defineProps<{ codes: string[] }>()
const emit = defineEmits<{ done: [] }>()
const copied = ref(false)
const copyFailed = ref(false)

async function copy(): Promise<void> {
  try {
    await navigator.clipboard.writeText(props.codes.join('\n'))
    copied.value = true
    copyFailed.value = false
  } catch {
    // No permission or no secure context: the codes stay visible for manual selection.
    copyFailed.value = true
  }
}
</script>

<template>
  <div class="recovery">
    <p>
      Bewaar deze herstelcodes op een veilige plek, bijvoorbeeld in je wachtwoordmanager. Elke code werkt één keer
      als je je authenticator-app kwijt bent.
    </p>
    <ul aria-label="Herstelcodes">
      <li
        v-for="code in codes"
        :key="code"
      >
        <code>{{ code }}</code>
      </li>
    </ul>
    <p
      v-if="copyFailed"
      class="form-error"
      role="alert"
    >
      Kopiëren lukte niet, selecteer de codes handmatig.
    </p>
    <div class="actions">
      <button
        class="btn btn-secondary"
        type="button"
        @click="copy"
      >
        {{ copied ? 'Gekopieerd' : 'Kopiëren' }}
      </button>
      <button
        class="btn btn-primary"
        type="button"
        @click="emit('done')"
      >
        Ik heb ze bewaard
      </button>
    </div>
  </div>
</template>

<style scoped>
.recovery p {
  margin: 0 0 12px;
}

ul {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(150px, 1fr));
  gap: 8px;
  margin: 0 0 16px;
  padding: 0;
  list-style: none;
}

code {
  display: block;
  padding: 6px 10px;
  border-radius: var(--radius-sm);
  background: var(--color-column);
  font-size: 0.875rem;
}

.actions {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
}
</style>
