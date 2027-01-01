<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'

import { ApiError } from '@/api/errors'
import { fetchPhotos, putOriginalBack, type PhotoPlace, type SitePhoto } from '@/api/website-photos'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiInput from '@/components/ui/UiInput.vue'
import UiSelect from '@/components/ui/UiSelect.vue'
import UnsavedChangesDialog from '@/components/ui/UnsavedChangesDialog.vue'
import { choiceField, textField, useListAddress } from '@/composables/useListAddress'
import { provideUnsavedGuard } from '@/composables/useUnsavedChanges'
import { can } from '@/session'

import PhotoAlt from './PhotoAlt.vue'
import { canBeLighter, findPhotos, lighten, PHOTO_FILTERS, sizeOf } from './photos'
import { imageUrl, nameOf } from './site-images'

/** All photos of the website with the pages that show them, also those inside a text. */
const photos = ref<SitePhoto[] | null>(null)
const ai = ref(false)
const error = ref<string | null>(null)
const search = ref('')
const filter = ref('alles')
useListAddress({ zoek: { ...textField(search), local: true }, toon: { ...choiceField(filter, PHOTO_FILTERS), local: true } })
const guard = provideUnsavedGuard()

const count = (name: string): number => findPhotos(photos.value ?? [], name, '').length
const options = computed(() => PHOTO_FILTERS.map(({ value, label }) => ({ value, label: `${label} (${String(count(value))})` })))
const found = computed(() => findPhotos(photos.value ?? [], filter.value, search.value))
const heavy = computed(() => findPhotos(photos.value ?? [], 'zwaar', '').filter(canBeLighter))

/** What it is doing now. */
const busy = ref<{ path: string, at: number, of: number } | null>(null)
const result = ref<{ tone: 'success' | 'warning', text: string } | null>(null)

const reason = (problem: unknown): string => (problem instanceof ApiError ? problem.userMessage : 'Onbekende fout')

async function load(): Promise<void> {
  error.value = null
  try {
    ({ photos: photos.value, ai: ai.value } = await fetchPhotos())
  } catch (problem) {
    error.value = reason(problem)
  }
}

async function makeLighter(chosen: SitePhoto[]): Promise<void> {
  result.value = null
  const failed: string[] = []
  for (const [index, photo] of chosen.entries()) {
    busy.value = { path: photo.path, at: index + 1, of: chosen.length }
    const problem = await lighten(photo.path).catch(reason)
    if (problem !== null) failed.push(`${nameOf(photo.path)}: ${problem}`)
  }
  const done = chosen.length - failed.length
  await load()
  busy.value = null
  result.value = {
    tone: failed.length === 0 ? 'success' : 'warning',
    text: [...(done > 0 ? [`${done === 1 ? '1 foto is' : `${String(done)} foto's zijn`} lichter gemaakt.`] : []), ...failed].join(' '),
  }
}

async function putBack(photo: SitePhoto): Promise<void> {
  result.value = null
  busy.value = { path: photo.path, at: 1, of: 1 }
  try {
    await putOriginalBack(photo.path)
    await load()
    result.value = { tone: 'success', text: 'De originele foto staat er weer.' }
  } catch (problem) {
    error.value = reason(problem)
  } finally {
    busy.value = null
  }
}

/** Keeps the list as the server would give it, without moving the photo away while somebody works on it. */
function saved(page: PhotoPlace, alt: string): void {
  page.alt = alt
}

onMounted(load)
</script>

<template>
  <UiAlert
    v-if="error"
    tone="error"
  >
    {{ error }}
    <UiButton @click="load">
      Opnieuw proberen
    </UiButton>
  </UiAlert>
  <p
    v-if="photos === null && error === null"
    aria-busy="true"
  >
    Laden…
  </p>
  <template v-else-if="photos">
    <div
      class="site-filters"
      role="search"
    >
      <UiInput
        v-model="search"
        type="search"
        placeholder="Zoek op naam of pagina"
        aria-label="Zoek op naam of pagina"
      />
      <UiSelect
        v-model="filter"
        :options="options"
        aria-label="Welke foto's"
      />
    </div>
    <p
      v-if="filter === 'ongebruikt'"
      class="site-hint"
    >
      Bezoekers zien deze foto's nergens. Een concept kan ze wel gebruiken; dat telt hier niet mee.
    </p>
    <p
      v-if="filter === 'zonder-alt'"
      class="site-hint"
    >
      Beschrijf wat er op de foto staat. Google en schermlezers gebruiken die tekst. Een foto die alleen versiering is, mag zonder.
    </p>
    <div
      v-if="filter === 'zwaar'"
      class="site-lighter"
    >
      <p class="site-hint">
        Deze foto's maken een pagina traag. Lichter maken geeft een kleinere WebP, op alle plekken tegelijk. Het origineel blijft bewaard en kun je terugzetten.
      </p>
      <UiButton
        v-if="heavy.length > 1 && can('website.bewerken')"
        variant="primary"
        :busy="busy !== null"
        @click="makeLighter(heavy)"
      >
        Alle {{ heavy.length }} lichter maken
      </UiButton>
      <span
        v-if="busy"
        role="status"
      >Foto {{ busy.at }} van {{ busy.of }}…</span>
    </div>
    <UiAlert
      v-if="result"
      :tone="result.tone"
    >
      {{ result.text }}
    </UiAlert>
    <p
      v-if="found.length === 0"
      role="status"
    >
      Geen foto's gevonden.
    </p>
    <ul class="site-photos">
      <li
        v-for="photo in found"
        :key="photo.path"
        class="site-photo"
      >
        <a
          :href="imageUrl(photo.path)"
          target="_blank"
          rel="noopener"
        ><img
          :src="imageUrl(photo.path)"
          :alt="nameOf(photo.path)"
          loading="lazy"
        ></a>
        <p class="site-name">
          <strong>{{ nameOf(photo.path) }}</strong>
          <span class="site-hint">{{ sizeOf(photo) }}</span>
        </p>
        <template v-if="can('website.bewerken')">
          <UiButton
            v-if="canBeLighter(photo)"
            :busy="busy?.path === photo.path"
            :disabled="busy !== null"
            :aria-label="`Lichter maken: ${nameOf(photo.path)}`"
            @click="makeLighter([photo])"
          >
            Lichter maken
          </UiButton>
          <UiButton
            v-if="photo.original_size !== null && photo.pages.length > 0"
            :disabled="busy !== null"
            :aria-label="`Origineel terugzetten: ${nameOf(photo.path)}`"
            @click="putBack(photo)"
          >
            Origineel terugzetten
          </UiButton>
        </template>
        <p
          v-if="photo.pages.length === 0"
          class="site-hint"
        >
          Op geen pagina te zien
        </p>
        <div
          v-for="page in photo.pages"
          :key="`${page.kind} ${page.id}`"
          class="site-place"
        >
          <RouterLink :to="`/website/${page.kind}/${page.id}`">
            {{ page.label }}
          </RouterLink>
          <span class="site-hint">{{ page.places.join(', ') }}</span>
          <PhotoAlt
            v-if="page.alt !== null && can('website.bewerken')"
            :path="photo.path"
            :page="page"
            :ai="ai"
            @saved="saved(page, $event)"
          />
          <span v-else-if="page.alt">Alt-tekst: {{ page.alt }}</span>
        </div>
      </li>
    </ul>
  </template>
  <UnsavedChangesDialog
    :labels="guard.asking.value"
    @stay="guard.stay"
    @leave="guard.leave"
  />
</template>

<style scoped>
.site-filters {
  display: flex;
  max-width: 640px;
  flex-wrap: wrap;
  gap: 8px;
  margin: 16px 0;
}

.site-filters > * {
  flex: 1 1 240px;
}

.site-hint {
  margin: 0;
  color: var(--color-text-muted);
}

.site-lighter {
  display: grid;
  gap: 8px;
  justify-items: start;
}

.site-photos {
  display: grid;
  margin: 16px 0 0;
  padding: 0;
  grid-template-columns: repeat(auto-fill, minmax(260px, 1fr));
  gap: 16px;
  align-items: start;
  list-style: none;
}

.site-photo {
  display: grid;
  min-width: 0;
  padding: 12px;
  border: 1px solid var(--color-border);
  border-radius: 8px;
  gap: 8px;
  background: var(--color-surface);
  overflow-wrap: anywhere;
}

.site-photo img {
  display: block;
  width: 100%;
  height: 168px;
  object-fit: contain;
}

.site-name {
  display: grid;
  margin: 0;
  gap: 4px;
}

.site-place {
  display: grid;
  padding-top: 8px;
  border-top: 1px solid var(--color-border);
  gap: 4px;
  justify-items: start;
}

.site-place a {
  display: inline-block;
  min-height: 24px;
}
</style>
