<script setup lang="ts">
import { computed, ref, watch } from 'vue'

import { saveSiteSettings, type SettingForm, type SettingPart } from '@/api/website-settings'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiField from '@/components/ui/UiField.vue'
import UiHelp from '@/components/ui/UiHelp.vue'
import UiInput from '@/components/ui/UiInput.vue'
import UiTextarea from '@/components/ui/UiTextarea.vue'
import { useSubmit } from '@/composables/useSubmit'
import { useDirtyBlock } from '@/composables/useUnsavedChanges'

import { sectionsOf } from './content-form'
import LinksInput from './LinksInput.vue'

/** One part of the settings with its own save button. */
const props = defineProps<{ part: SettingPart, title: string, text: string, start: SettingForm }>()

const form = ref(props.start)
const values = ref({ ...props.start.values })
const saved = ref(false)
const { busy, error, fieldError, run } = useSubmit()
const { dirty, markClean } = useDirtyBlock(props.title, () => values.value)
markClean()
watch(dirty, (is) => { if (is) saved.value = false })

const sections = computed(() => sectionsOf(form.value.fields))

/* Who gets the aanvragen only changes with the password and a code. */
const RECIPIENTS = 'contact_recipients'
const password = ref('')
const code = ref('')
const mustConfirm = computed(() => (values.value[RECIPIENTS] ?? '') !== (form.value.values[RECIPIENTS] ?? ''))

async function save(): Promise<void> {
  saved.value = false
  await run(async () => {
    const owner: Record<string, string> = mustConfirm.value ? { password: password.value, code: code.value } : {}
    form.value = await saveSiteSettings(props.part, { ...values.value, ...owner, version: form.value.version })
    values.value = { ...form.value.values }
    password.value = code.value = ''
    markClean()
    saved.value = true
  })
}
</script>

<template>
  <form
    novalidate
    @submit.prevent="save"
  >
    <UiCard :title="title">
      <p class="part-text">
        {{ text }}
      </p>
      <fieldset
        v-for="section in sections"
        :key="section.title"
      >
        <legend>{{ section.title }}</legend>
        <template
          v-for="field in section.fields"
          :key="field.name"
        >
          <UiHelp
            v-if="field.type === 'check'"
            v-slot="{ describedBy }"
            :text="field.hint ?? ''"
          >
            <label class="part-check">
              <input
                type="checkbox"
                :checked="values[field.name] === '1'"
                :aria-describedby="describedBy"
                @change="values[field.name] = ($event.target as HTMLInputElement).checked ? '1' : ''"
              >
              {{ field.label }}
            </label>
          </UiHelp>
          <UiField
            v-else
            v-slot="{ id, describedBy, invalid }"
            :label="field.label"
            :hint="field.hint ?? undefined"
            :required="field.required"
            :error="fieldError(field.name)"
          >
            <LinksInput
              v-if="field.type === 'links'"
              :id="id"
              v-model="values[field.name]!"
              :label="field.label"
              :described-by="describedBy"
              :invalid="invalid"
            />
            <UiTextarea
              v-else-if="field.type === 'area'"
              :id="id"
              v-model="values[field.name]"
              :described-by="describedBy"
              :invalid="invalid"
              :rows="3"
              grow
            />
            <UiInput
              v-else
              :id="id"
              v-model="values[field.name]"
              :described-by="describedBy"
              :invalid="invalid"
            />
          </UiField>
        </template>
      </fieldset>
      <fieldset v-if="mustConfirm">
        <legend>Ter controle</legend>
        <p class="part-text">
          Je wijzigt wie de aanvragen krijgt. Wie ze nu krijgt, ontvangt daar een mail over.
        </p>
        <UiField
          v-slot="{ id, describedBy, invalid }"
          label="Je wachtwoord"
          :error="fieldError('password')"
        >
          <UiInput
            :id="id"
            v-model="password"
            type="password"
            autocomplete="current-password"
            :described-by="describedBy"
            :invalid="invalid"
          />
        </UiField>
        <UiField
          v-slot="{ id, describedBy, invalid }"
          label="Code van tweestapsverificatie"
          :error="fieldError('code')"
        >
          <UiInput
            :id="id"
            v-model="code"
            inputmode="numeric"
            autocomplete="one-time-code"
            :described-by="describedBy"
            :invalid="invalid"
          />
        </UiField>
      </fieldset>
      <UiAlert
        v-if="error"
        tone="error"
      >
        {{ error }}
      </UiAlert>
      <UiAlert
        v-else-if="saved"
        tone="success"
      >
        Opgeslagen.
      </UiAlert>
      <UiButton
        type="submit"
        variant="primary"
        :busy="busy"
        :aria-label="`Opslaan: ${title}`"
      >
        Opslaan
      </UiButton>
    </UiCard>
  </form>
</template>

<style scoped>
fieldset {
  display: grid;
  min-width: 0;
  max-width: 720px;
  margin: 0;
  padding: 0;
  border: 0;
  grid-template-columns: minmax(0, 1fr);
  gap: 12px;
}

legend {
  margin-bottom: 8px;
  padding: 0;
  font-weight: 600;
}

.part-text {
  max-width: 90ch;
  margin: 0;
  color: var(--color-text-muted);
}

.part-check {
  display: flex;
  min-height: 24px;
  align-items: center;
  gap: 8px;
}
</style>
