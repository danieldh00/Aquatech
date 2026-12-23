<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'

import { ApiError } from '@/api/errors'
import { createNews, deleteNews, fetchNews, markNewsSeen, newsPreload, updateNews, type Audience, type NewsItem, type Release } from '@/api/news'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiDialog from '@/components/ui/UiDialog.vue'
import UiEmpty from '@/components/ui/UiEmpty.vue'
import UiField from '@/components/ui/UiField.vue'
import UiFormGrid from '@/components/ui/UiFormGrid.vue'
import UiInput from '@/components/ui/UiInput.vue'
import UiPageHeader from '@/components/ui/UiPageHeader.vue'
import UiPill from '@/components/ui/UiPill.vue'
import UiSelect from '@/components/ui/UiSelect.vue'
import UiTextarea from '@/components/ui/UiTextarea.vue'
import { useSubmit } from '@/composables/useSubmit'
import { can, clearNewsUnread } from '@/session'
import { boldParts, isNewRelease } from '@/utils/release-log'

/**
 * Nieuws: messages of the organisation, pinned first. What came after the previous visit is marked "Nieuw"; opening the
 * page marks everything as seen. With the right `nieuws` a user places, changes and removes messages.
 */

const TITLE_MAX = 120
const BODY_MAX = 4000

const items = ref<NewsItem[]>([])
const releases = ref<Release[]>([])
const seenRelease = ref<string | null>(null)
const seenAt = ref('')
const canPost = ref(false)
const loading = ref(true)
const loadError = ref<string | null>(null)
const notice = ref<string | null>(null)

const audienceOptions = [
  { value: 'medewerkers', label: 'Alleen medewerkers' },
  { value: 'iedereen', label: 'Iedereen, ook klanten' },
]

const dateFormat = new Intl.DateTimeFormat('nl-NL', { timeZone: 'Europe/Amsterdam', day: 'numeric', month: 'long', year: 'numeric', hour: '2-digit', minute: '2-digit' })

const dayFormat = new Intl.DateTimeFormat('nl-NL', { timeZone: 'Europe/Amsterdam', day: 'numeric', month: 'long', year: 'numeric' })

function formatDate(iso: string, withTime = true): string {
  const date = new Date(iso)
  if (Number.isNaN(date.getTime())) return iso
  return (withTime ? dateFormat : dayFormat).format(date)
}

function errorText(error: unknown): string {
  return error instanceof ApiError ? error.userMessage : 'Onbekende fout'
}

onMounted(async () => {
  try {
    const page = await newsPreload.take()
    items.value = page.data
    releases.value = page.releases
    seenRelease.value = page.seen_release
    seenAt.value = page.seen_at
    canPost.value = page.can_post
    // The "Nieuw" labels stay for this visit; the next visit starts from now.
    if (page.unread > 0) void markNewsSeen().then(clearNewsUnread).catch(() => undefined)
    else clearNewsUnread()
  } catch (error) {
    loadError.value = errorText(error)
  } finally {
    loading.value = false
  }
})

async function reload(): Promise<void> {
  try {
    const page = await fetchNews()
    // Keep the "Nieuw" marks of this visit: the server now counts them as seen.
    const isNew = new Set(items.value.filter((item) => item.is_new).map((item) => item.id))
    items.value = page.data.map((item) => ({ ...item, is_new: item.is_new || isNew.has(item.id) }))
    releases.value = page.releases
    canPost.value = page.can_post
  } catch (error) {
    loadError.value = errorText(error)
  }
}

// The message dialog, for a new and an existing message.
const editing = ref<NewsItem | null>(null)
const dialogOpen = ref(false)
const form = ref<{ title: string; body: string; audience: Audience; pinned: boolean; mail: boolean }>({
  title: '', body: '', audience: 'medewerkers', pinned: false, mail: false,
})
const saving = useSubmit()
const confirmDelete = ref(false)
const isNew = computed(() => editing.value === null)

const generalError = computed(() => {
  const shownAtField = ['title', 'body', 'audience'].some((name) => saving.fieldError(name) !== undefined)
  return shownAtField ? null : saving.error.value
})

function setAudience(value: string): void {
  if (value === 'medewerkers' || value === 'iedereen') form.value.audience = value
}

function openDialog(item: NewsItem | null): void {
  editing.value = item
  form.value = item === null
    ? { title: '', body: '', audience: 'medewerkers', pinned: false, mail: false }
    : { title: item.title, body: item.body, audience: item.audience, pinned: item.pinned, mail: false }
  saving.error.value = null
  saving.fieldErrors.value = {}
  confirmDelete.value = false
  dialogOpen.value = true
}

function mailedText(count: number | null): string {
  if (count === null) return ''
  if (count === 0) return ' Er waren geen collega\'s om te mailen.'
  return count === 1 ? ' Het is naar 1 collega gemaild.' : ` Het is naar ${String(count)} collega's gemaild.`
}

async function submit(): Promise<void> {
  const item = editing.value
  const input = { title: form.value.title, body: form.value.body, audience: form.value.audience, pinned: form.value.pinned }
  let message = ''
  const ok = await saving.run(async () => {
    if (item === null) {
      const created = await createNews({ ...input, mail: form.value.mail })
      message = `Het bericht is geplaatst.${mailedText(created.mailed)}`
    } else {
      await updateNews(item.id, input)
      message = 'Het bericht is opgeslagen.'
    }
  })
  if (!ok) return
  dialogOpen.value = false
  notice.value = message
  await reload()
}

async function remove(): Promise<void> {
  const item = editing.value
  if (item === null) return
  if (!confirmDelete.value) {
    confirmDelete.value = true
    return
  }
  const ok = await saving.run(() => deleteNews(item.id))
  confirmDelete.value = false
  if (!ok) return
  dialogOpen.value = false
  notice.value = 'Het bericht is verwijderd.'
  await reload()
}
</script>

<template>
  <UiPageHeader
    title="Nieuws"
    subtitle="Berichten van je organisatie en wat er nieuw is in de app. Wat na je vorige bezoek is gekomen, staat gemarkeerd als nieuw."
  >
    <template
      v-if="canPost"
      #actions
    >
      <UiButton
        variant="primary"
        @click="openDialog(null)"
      >
        Nieuw bericht
      </UiButton>
    </template>
  </UiPageHeader>

  <div class="stack">
    <UiAlert
      v-if="notice"
      tone="success"
    >
      {{ notice }}
    </UiAlert>
    <UiAlert
      v-if="loadError"
      tone="error"
    >
      Het nieuws kon niet worden geladen: {{ loadError }}
    </UiAlert>

    <div class="news-grid">
      <section
        class="news-col"
        aria-label="Berichten"
      >
        <div class="stack">
        <UiCard v-if="loading">
          <UiEmpty>Nieuws laden…</UiEmpty>
        </UiCard>
        <UiCard v-else-if="items.length === 0 && loadError === null">
          <UiEmpty>Er zijn nog geen berichten.</UiEmpty>
        </UiCard>

        <UiCard
          v-for="item in items"
          :key="item.id"
          :title="item.title"
        >
          <template
            v-if="canPost"
            #actions
          >
            <UiButton
              variant="ghost"
              :aria-label="`Bericht ${item.title} bewerken`"
              @click="openDialog(item)"
            >
              Bewerken
            </UiButton>
          </template>
          <p class="meta">
            <span>{{ item.author_name }} · {{ formatDate(item.published_at) }}</span>
            <UiPill
              v-if="item.is_new"
              tone="success"
            >
              Nieuw
            </UiPill>
            <UiPill
              v-if="item.pinned"
              tone="info"
            >
              Vastgezet
            </UiPill>
            <UiPill v-if="item.audience === 'iedereen' && canPost">
              Ook voor klanten
            </UiPill>
          </p>
          <p
            class="body"
            v-text="item.body"
          />
        </UiCard>
  
        </div>
      </section>
      <section
        class="news-col"
        aria-labelledby="releases-title"
      >
        <h2
          id="releases-title"
          class="releases-title"
        >
          Wat is nieuw in de app
        </h2>
        <p
          v-if="!loading && releases.length === 0"
          class="releases-empty"
        >
          Nog niets te melden.
        </p>
        <ol
          v-else
          class="releases"
        >
          <li
            v-for="(release, index) in releases"
            :key="release.version"
            class="release"
            :class="{ 'release--new': isNewRelease(release, index, seenRelease, seenAt) }"
          >
            <h3 class="release__title">
              {{ release.title }}
              <UiPill
                v-if="isNewRelease(release, index, seenRelease, seenAt)"
                tone="success"
              >
                Nieuw
              </UiPill>
            </h3>
            <p class="meta">
              {{ formatDate(release.date, false) }} · versie {{ release.version }}
            </p>
            <ul>
              <li
                v-for="(item, itemIndex) in release.items"
                :key="itemIndex"
              >
                <template
                  v-for="(part, partIndex) in boldParts(item.text)"
                  :key="partIndex"
                >
                  <strong v-if="part.bold">{{ part.text }}</strong>
                  <template v-else>{{ part.text }}</template>
                </template>
              </li>
            </ul>
          </li>
        </ol>
      </section>
    </div>
  </div>

  <UiDialog
    v-if="canPost"
    v-model:open="dialogOpen"
    :title="isNew ? 'Nieuw bericht' : 'Bericht bewerken'"
  >
    <form
      id="news-form"
      novalidate
      @submit.prevent="submit"
    >
      <UiFormGrid>
        <UiField
          v-slot="{ id, describedBy, invalid }"
          class="full"
          label="Titel"
          required
          :error="saving.fieldError('title')"
        >
          <UiInput
            :id="id"
            v-model="form.title"
            :described-by="describedBy"
            :invalid="invalid"
            autocomplete="off"
          />
        </UiField>
        <UiField
          v-slot="{ id, describedBy, invalid }"
          class="full"
          label="Bericht"
          required
          :hint="`Witregels blijven staan. Hoogstens ${BODY_MAX} tekens.`"
          :error="saving.fieldError('body')"
        >
          <UiTextarea
            :id="id"
            v-model="form.body"
            :described-by="describedBy"
            :invalid="invalid"
            :maxlength="BODY_MAX"
            :rows="8"
          />
        </UiField>
        <UiField
          v-slot="{ id, describedBy, invalid }"
          label="Voor wie"
          :error="saving.fieldError('audience')"
        >
          <UiSelect
            :id="id"
            :model-value="form.audience"
            :described-by="describedBy"
            :invalid="invalid"
            :options="audienceOptions"
            @update:model-value="setAudience"
          />
        </UiField>
        <div class="choices">
          <label class="choice">
            <input
              v-model="form.pinned"
              type="checkbox"
            >
            <span>Bovenaan vastzetten</span>
          </label>
          <label
            v-if="isNew"
            class="choice"
          >
            <input
              v-model="form.mail"
              type="checkbox"
            >
            <span>Ook mailen naar de collega's</span>
          </label>
        </div>
        <UiAlert
          v-if="confirmDelete"
          class="full"
          tone="warning"
        >
          Het bericht wordt verwijderd. Klik nogmaals om te bevestigen.
        </UiAlert>
        <UiAlert
          v-if="generalError"
          class="full"
          tone="error"
        >
          {{ generalError }}
        </UiAlert>
      </UiFormGrid>
      <p class="hint">
        Klanten krijgen nooit een e-mail; zij zien berichten voor iedereen alleen in de app. De titel mag {{ TITLE_MAX }} tekens hebben.
      </p>
    </form>
    <template #actions>
      <UiButton
        v-if="editing && can('nieuws.volledig')"
        :variant="confirmDelete ? 'danger' : 'secondary'"
        :busy="saving.busy.value"
        @click="remove"
      >
        {{ confirmDelete ? 'Ja, verwijderen' : 'Bericht verwijderen' }}
      </UiButton>
      <UiButton @click="dialogOpen = false">
        Annuleren
      </UiButton>
      <UiButton
        variant="primary"
        type="submit"
        form="news-form"
        :busy="saving.busy.value"
      >
        {{ isNew ? 'Plaatsen' : 'Opslaan' }}
      </UiButton>
    </template>
  </UiDialog>
</template>

<style scoped>
.stack {
  display: grid;
  gap: 16px;
}

.news-grid {
  display: grid;
  grid-template-columns: minmax(0, 3fr) minmax(0, 2fr);
  gap: 20px;
  align-items: start;
}

.news-col {
  min-width: 0;
}

@media (max-width: 800px) {
  .news-grid {
    grid-template-columns: 1fr;
  }
}

.releases-title {
  margin: 4px 0 12px;
  font-size: 1.125rem;
}

.releases-empty {
  margin: 0;
  padding: 16px 18px;
  border: 1px dashed var(--color-border);
  border-radius: var(--radius-md);
  color: var(--color-text-muted);
}

/* The version log as a timeline, like the old page. */
.releases {
  margin: 0 0 0 6px;
  padding: 0;
  list-style: none;
}

.release {
  position: relative;
  padding: 0 0 16px 22px;
  border-left: 2px solid var(--color-border);
}

.release:last-child {
  padding-bottom: 0;
}

.release::before {
  content: '';
  position: absolute;
  top: 4px;
  left: -7px;
  width: 12px;
  height: 12px;
  border: 2px solid var(--color-accent);
  border-radius: 50%;
  background: var(--color-surface);
}

.release--new::before {
  background: var(--color-accent);
}

.release__title {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
  align-items: center;
  margin: 0;
  font-size: 0.9375rem;
}

.release .meta {
  margin: 2px 0 6px;
}

.release ul {
  margin: 0;
  padding-left: 18px;
  font-size: 0.875rem;
}

.release li {
  margin: 0 0 4px;
}

.meta {
  display: flex;
  flex-wrap: wrap;
  gap: 6px 8px;
  align-items: center;
  margin: 0 0 8px;
  color: var(--color-text-muted);
  font-size: 0.875rem;
}

/* Lines and paragraphs from the text stay as written; no HTML is ever rendered. */
.body {
  margin: 0;
  white-space: pre-line;
  overflow-wrap: anywhere;
}

.choices {
  display: grid;
  gap: 4px;
  align-content: end;
}

.choice {
  display: flex;
  gap: 10px;
  align-items: center;
  min-height: var(--target-min);
  cursor: pointer;
}

/* 24px: minimum target size (WCAG 2.5.8), checked by the e2e layout test. */
.choice input {
  flex: none;
  width: 24px;
  height: 24px;
  margin: 0;
  accent-color: var(--color-accent);
}

.hint {
  margin: 12px 0 0;
  color: var(--color-text-muted);
  font-size: 0.8125rem;
}
</style>
