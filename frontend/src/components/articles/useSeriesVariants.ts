import { computed, ref, watch, type Ref } from 'vue'

import type { Article } from '@/api/articles'
import { ApiError } from '@/api/errors'
import { addSeriesVariant, fetchLastVariants, readMissingVariants, stockVariant, unstockVariant, type MissingVariant, type SeriesVariants, type SpecGridRow, type UnstockedVariant } from '@/api/specifications'
import { useSubmit } from '@/composables/useSubmit'

type SubRow = Article['sub_items'][number]

/** A number as the server compares it: without spaces, capitals and leading zeros. */
const numberKey = (text: string): string => text.replace(/\s/g, '').toUpperCase().replace(/^0+/, '')
/** A type name without spaces and punctuation, except the slash that is part of it. */
const nameKey = (text: string): string => text.toLowerCase().replace(/[^a-z0-9/]/g, '')

/** Whether this name holds the whole type, however it is spaced: "DAB S4 4/15" holds "4/15", "DAB S4 14/15" does not. */
function isNamed(name: string, type: string): boolean {
  const characters = Array.from(nameKey(type))
  return characters.length > 0 && new RegExp(`(?<!\\d)${characters.join('[^a-z0-9/]*')}(?!\\d)`).test(name.toLowerCase())
}

/**
 * What the PDFs of a main product say about its variants, for the Subartikelen list: the variants that are missing (Melding:
 * TAK-0639) and the manufacturer numbers (Melding: TAK-0643). "Toevoegen" makes the variant, "Niet voeren" keeps it from being
 * reported again and "Toch voeren" takes that back. What was found last is kept by the server; `variants` is null until something read the PDFs.
 */
export function useSeriesVariants(groupId: () => string, variants: Ref<SeriesVariants | null>, hooks: {
  /** Whether an article with this number is there already and now waits in the list to be linked, so none has to be made. */
  exists: (name: string, number: string) => Promise<boolean>
  added: (row: SpecGridRow, number: string) => void
}) {
  const acting = useSubmit()
  /** The name whose button is busy. */
  const busyWith = ref('')
  const notice = ref('')
  const comparing = ref(false)
  const compareError = ref<string | null>(null)
  const missing = computed(() => variants.value?.missing ?? [])
  const unstocked = computed(() => variants.value?.unstocked ?? [])
  const error = computed(() => acting.fieldError('name') ?? acting.error.value)

  const without = (list: MissingVariant[], name: string): MissingVariant[] => list.filter((variant) => variant.name !== name)

  /** Runs one action on the list that is there now. */
  async function act(name: string, action: (found: SeriesVariants) => Promise<SeriesVariants>): Promise<void> {
    if (!variants.value) return
    const found = variants.value
    busyWith.value = name
    notice.value = ''
    await acting.run(async () => {
      variants.value = await action(found)
    })
  }

  async function add(variant: MissingVariant): Promise<void> {
    await act(variant.name, async (found) => {
      const own = found.numbers.find((item) => item.article === null && nameKey(item.name) === nameKey(variant.name))
      if (own !== undefined && await hooks.exists(variant.name, own.number)) {
        notice.value = `Het nummer van ${variant.name} bestaat al. Er is geen nieuw artikel gemaakt; kijk bij de melding in de lijst.`
        return found
      }
      const row = await addSeriesVariant(groupId(), variant.name)
      notice.value = `${variant.name} is toegevoegd. De kenmerken uit de PDF komen bij "Specificaties"; controleer ze daar en klik op "Opslaan".`
      hooks.added(row, own?.number ?? '')
      return { ...found, missing: without(found.missing, variant.name), numbers: found.numbers.map((item) => (item === own ? { ...item, article: row.id } : item)) }
    })
  }

  /** What was reported is kept here, so "Toch voeren" puts it back with its source. */
  const reported = new Map<string, MissingVariant>()

  async function skip(variant: MissingVariant): Promise<void> {
    await act(variant.name, async (found) => {
      const stored = await unstockVariant(groupId(), variant.name)
      reported.set(stored.id, variant)
      return { ...found, missing: without(found.missing, variant.name), unstocked: [...found.unstocked, stored] }
    })
  }

  async function restore(variant: UnstockedVariant): Promise<void> {
    await act(variant.name, async (found) => {
      await stockVariant(groupId(), variant.id)
      return {
        ...found,
        missing: [...found.missing, reported.get(variant.id) ?? { name: variant.name, source: '', doubt: '' }],
        unstocked: found.unstocked.filter(({ id }) => id !== variant.id),
      }
    })
  }

  let loading: Promise<void> = Promise.resolve()

  /** What was found before is there at once. When that fails the list stays away, as before a reading. */
  async function loadLast(): Promise<void> {
    const group = groupId()
    try {
      const last = await fetchLastVariants(group)
      if (group === groupId()) variants.value ??= last
    } catch (caught) {
      if (!(caught instanceof ApiError)) throw caught
    }
  }

  let running: Promise<void> | null = null

  /** Reads the PDFs once, to compare pasted numbers with them; every reading is an AI request, so not when the last one still counts. */
  function compare(): Promise<void> {
    if (variants.value?.all_read === true || compareError.value !== null) return running ?? Promise.resolve()
    running ??= loading.then(() => (variants.value?.all_read === true ? undefined : read()))
    return running
  }

  async function read(): Promise<void> {
    const group = groupId()
    comparing.value = true
    try {
      const found = await readMissingVariants(group)
      // Another main product is on the screen by now, or "Specificaties" read the files meanwhile.
      if (group === groupId() && variants.value?.all_read !== true) variants.value = found
    } catch (caught) {
      if (group === groupId()) compareError.value = caught instanceof ApiError ? caught.userMessage : 'Onbekende fout'
    } finally {
      comparing.value = false
      running = null
    }
  }

  /** What the PDFs say against this number at this row; empty when they agree or say nothing. */
  function remark(number: string, row: SubRow | null, name: string): string {
    const numbers = variants.value?.numbers ?? []
    const key = numberKey(number)
    if (key === '') return ''
    const named = numbers.find((item) => numberKey(item.number) === key)
    if (named !== undefined) {
      // The name only decides when the PDF number or the row has no article.
      if (row !== null && named.article !== null ? named.article === row.id : isNamed(name, named.name)) return ''
      return row === null && name === '' ? `Volgens PDF is dit ${named.name}.` : `Volgens PDF hoort dit bij ${named.name}.`
    }
    const own = row === null ? undefined : numbers.find((item) => item.article === row.id)
    return own === undefined ? '' : `Volgens PDF heeft ${own.name} nummer ${own.number}.`
  }

  watch(groupId, () => {
    notice.value = ''
    compareError.value = null
    running = null
    reported.clear()
    loading = loadLast()
  }, { immediate: true })

  return { missing, unstocked, error, busy: acting.busy, busyWith, notice, comparing, compareError, add, skip, restore, compare, remark }
}
