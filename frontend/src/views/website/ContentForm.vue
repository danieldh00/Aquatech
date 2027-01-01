<script setup lang="ts">
import { computed, nextTick, onMounted, provide, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'

import { ApiError } from '@/api/errors'
import { deleteContent, fetchContentForm, fetchContentList, saveContent, type ContentForm, type Part } from '@/api/website'
import { askConfirm } from '@/components/ui/ask-confirm'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiEditArea from '@/components/ui/UiEditArea.vue'
import UiField from '@/components/ui/UiField.vue'
import UiInput from '@/components/ui/UiInput.vue'
import UiPageHeader from '@/components/ui/UiPageHeader.vue'
import UiTextarea from '@/components/ui/UiTextarea.vue'
import UnsavedChangesDialog from '@/components/ui/UnsavedChangesDialog.vue'
import { useRecordLabel, useSubmit } from '@/composables/useSubmit'
import { provideUnsavedGuard, useDirtyBlock } from '@/composables/useUnsavedChanges'
import { BUILDER_KEY, type LinkChoice } from '@/page-builder/builder-key'
import { can } from '@/session'

import '@/page-builder/editor.css'
import '@/views/webshop/inhoud/content.css'
import { bodyOf, sectionsOf, slugFrom, startOf } from './content-form'
import ImageChoice from './ImageChoice.vue'
import PhotoList from './PhotoList.vue'
import RichField from './RichField.vue'
import SearchesCard from './SearchesCard.vue'
import SeoCard from './SeoCard.vue'
import { siteText } from './site-text'

/** One page, service, project, step or review of the website; the server says which fields it has. `id` null = a new one. */
const props = defineProps<{ part: Part, id: string | null, label: string }>()

const router = useRouter()
const route = useRoute()
const form = ref<ContentForm | null>(null)
const loadError = ref<string | null>(null)
const values = ref<Record<string, string>>({})
const photos = ref<ReturnType<typeof startOf>['photos']>([])
const saved = ref(false)
const { busy, error, fieldErrors, fieldError, run } = useSubmit()

const guard = provideUnsavedGuard()
const title = computed(() => form.value?.name ?? (props.id === null && form.value ? `${form.value.singular} toevoegen` : props.label))
useRecordLabel(() => title.value)
const state = () => ({ values: values.value, photos: photos.value })
const { dirty, markClean } = useDirtyBlock(props.label, state)

const sections = computed(() => sectionsOf(form.value?.fields ?? []))
const builder = computed(() => (form.value?.builder && props.id !== null ? `/website/paginas/${props.id}/bouwer` : null))

/** The search of Google that somebody wants to improve this page for (Websitecijfers > Google). */
const search = computed(() => (typeof route.query.zoekopdracht === 'string' ? route.query.zoekopdracht : ''))

/* ---------- links in a text ---------- */

const linkChoices = ref<LinkChoice[]>([])
const fail = (message: string): void => { error.value = message }
provide(BUILDER_KEY, { set: { kinds: {}, groups: [], backgrounds: [] }, linkChoices, own: {}, text: siteText(linkChoices), fail })

/** The pages to link to; without them an address can still be pasted. */
async function loadLinks(): Promise<void> {
  try {
    const lists = await Promise.all((['paginas', 'diensten', 'projecten'] as const).map((part) => fetchContentList(part)))
    linkChoices.value = lists.flatMap((list) => list.rows.flatMap((row) => (row.address === null ? [] : [{ path: encodeURI(row.address), label: row.name }])))
  } catch { /* the field for the address still works */ }
}

/* ---------- loading and saving ---------- */

function take(next: ContentForm): void {
  const start = startOf(next)
  form.value = next
  values.value = start.values
  photos.value = start.photos
  markClean()
}

async function load(): Promise<void> {
  loadError.value = null
  try {
    take(await fetchContentForm(props.part, props.id))
    if (form.value?.fields.some((field) => field.type === 'html')) void loadLinks()
  } catch (problem) {
    loadError.value = problem instanceof ApiError ? problem.userMessage : 'Onbekende fout'
  }
}

// A new one gets its address from the title, until someone types one.
let madeSlug = ''
watch(() => values.value.title, (text) => {
  if (props.id !== null || text === undefined || values.value.slug !== madeSlug) return
  madeSlug = slugFrom(text)
  values.value.slug = madeSlug
})
watch(state, () => { if (dirty.value) saved.value = false }, { deep: true })

async function save(): Promise<void> {
  const current = form.value
  if (current === null) return
  saved.value = false
  const done = await run(async () => { take(await saveContent(props.part, props.id, bodyOf(current, state()))) })
  if (!done) {
    await nextTick()
    document.querySelector('.site-form [role="alert"]')?.scrollIntoView({ block: 'center' })
  } else if (props.id === null && form.value?.id) {
    await router.replace({ path: `/website/${props.part}/${form.value.id}`, state: { saved: true } })
  } else {
    saved.value = true
  }
}

async function remove(): Promise<void> {
  const { id } = props
  if (id === null || !await askConfirm({ title: 'Verwijderen', text: `"${title.value}" verdwijnt meteen van de website en gaat naar het archief.`, confirm: 'Verwijderen', danger: true })) return
  if (await run(() => deleteContent(props.part, id))) {
    markClean()
    await router.push(`/website/${props.part}`)
  }
}

/** The message at a photo has the number of the photo in its name. */
const photoError = computed(() => Object.entries(fieldErrors.value).find(([name]) => name.startsWith('photos'))?.[1][0])

onMounted(async () => {
  await load()
  // The form of a new one goes on as the form of what was just made.
  saved.value = props.id !== null && history.state?.saved === true
})
</script>

<template>
  <UiPageHeader :title="title">
    <template #actions>
      <RouterLink :to="`/website/${part}`">
        ‹ {{ label }}
      </RouterLink>
      <a
        v-if="form?.site && form.address"
        :href="form.site + form.address"
        target="_blank"
        rel="noopener"
      >Bekijken op de website</a>
      <UiButton
        v-if="builder && can('website.bewerken')"
        @click="router.push(builder)"
      >
        Bewerken in paginabouwer
      </UiButton>
      <UiButton
        v-if="form?.can_delete && can('website.volledig')"
        variant="danger"
        @click="remove"
      >
        Verwijderen
      </UiButton>
      <UiButton
        v-if="form && can('website.bewerken')"
        variant="primary"
        :busy="busy"
        @click="save"
      >
        Opslaan
      </UiButton>
    </template>
  </UiPageHeader>
  <UiAlert
    v-if="loadError"
    tone="error"
  >
    {{ loadError }}
    <UiButton @click="load">
      Opnieuw proberen
    </UiButton>
  </UiAlert>
  <p
    v-else-if="form === null"
    aria-busy="true"
  >
    Laden…
  </p>
  <UiEditArea
    v-else
    right="website.bewerken"
    note
  >
    <form
      class="site-form"
      novalidate
      @submit.prevent="save"
    >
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
        Opgeslagen. Bezoekers zien het meteen.
      </UiAlert>
      <UiAlert
        v-if="form.builder?.live"
        tone="warning"
      >
        Bezoekers zien deze pagina uit de paginabouwer. Van dit formulier tellen alleen nog Titel (in de voet en op de sitemap) en Zoekmachines.
      </UiAlert>
      <UiCard
        v-for="section in sections"
        :key="section.title"
        :title="section.title"
      >
        <div class="site-fields">
          <UiField
            v-for="field in section.fields"
            :key="field.name"
            v-slot="{ id: fieldId, describedBy, invalid }"
            :label="field.label"
            :hint="field.hint ?? undefined"
            :required="field.required"
            :error="fieldError(field.name)"
          >
            <RichField
              v-if="field.type === 'html'"
              :id="fieldId"
              v-model="values[field.name]!"
              :label="field.label"
              :described-by="describedBy"
              @fail="fail"
            />
            <UiTextarea
              v-else-if="field.type === 'area'"
              :id="fieldId"
              v-model="values[field.name]"
              :described-by="describedBy"
              :invalid="invalid"
              :rows="3"
              grow
            />
            <ImageChoice
              v-else-if="field.type === 'image'"
              v-model="values[field.name]!"
              :label="field.label"
            />
            <UiInput
              v-else
              :id="fieldId"
              v-model="values[field.name]"
              :inputmode="field.type === 'number' ? 'numeric' : undefined"
              :described-by="describedBy"
              :invalid="invalid"
              :disabled="field.locked"
            />
          </UiField>
        </div>
      </UiCard>
      <p
        v-if="photoError"
        class="site-error"
        role="alert"
      >
        {{ photoError }}
      </p>
      <PhotoList
        v-if="form.photo_texts !== null"
        v-model="photos"
        :texts="form.photo_texts"
        @fail="fail"
      />
      <SeoCard
        v-if="form.seo && form.id"
        :id="form.id"
        :key="form.version ?? ''"
        :kind="part"
        :seo="form.seo"
        @fill="(field, text) => { values[field] = text }"
      />
      <SearchesCard
        v-if="form.seo && form.id"
        :id="form.id"
        :kind="part"
        :search="search"
        @fill="(field, text) => { values[field] = text }"
        @add="(field, html) => { values[field] = (values[field] ?? '') + html }"
      />
      <div>
        <UiButton
          type="submit"
          variant="primary"
          :busy="busy"
        >
          Opslaan
        </UiButton>
      </div>
    </form>
  </UiEditArea>
  <UnsavedChangesDialog
    :labels="guard.asking.value"
    @stay="guard.stay"
    @leave="guard.leave"
  />
</template>

<style scoped>
.site-form,
.site-fields {
  display: grid;
  min-width: 0;
  grid-template-columns: minmax(0, 1fr);
  gap: 16px;
}

.site-error {
  margin: 0;
  color: var(--color-danger);
}
</style>
