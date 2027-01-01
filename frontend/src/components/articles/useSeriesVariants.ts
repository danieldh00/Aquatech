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

/** A part that the PDF does not tell, such as "[230V of 400V?]"; the server refuses it too. */
export const hasMark = (text: string): boolean => /\[[^[\]]*\?\]/.test(text)

/** Whether this name holds the whole type, however it is spaced: "DAB S4 4/15" holds "4/15", "DAB S4 14/15" does not. */
function isNamed(name: string, type: string): boolean {
  const characters = Array.from(nameKey(type))
  return characters.length > 0 && new RegExp(`(?<!\\d)${characters.join('[^a-z0-9/]*')}(?!\\d)`).test(name.toLowerCase())
}

/**
 * What the PDFs of a main product say about its variants, for the Subartikelen list: the variants that are missing (Melding:
 * TAK-0639) and the manufacturer numbers (Melding: TAK-0643). "Toevoegen" makes
 * the variant at once when its name and option value are certain and otherwise asks for them first, "Niet voeren" keeps it from being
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
  const error = computed(() => acting.fieldError('name') ?? acting.fieldError('title') ?? acting.fieldError('value') ?? acting.error.value)
  /** The missing variant that is being added: its name and option value, to check before it is saved. */
  const draft = ref<{ name: string; title: string; value: string; doubt: string } | null>(null)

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

  const numberOf = (found: SeriesVariants, name: string) => found.numbers.find((item) => item.article === null && nameKey(item.name) === nameKey(name))

  /** Nothing to ask: the proposal is complete and the variant does not look like one that is there. */
  const isCertain = ({ title, value, doubt }: MissingVariant): boolean => title !== '' && value !== '' && doubt === '' && !hasMark(title) && !hasMark(value)

  /** "Toevoegen". */
  async function start(variant: MissingVariant): Promise<void> {
    const proposal = { name: variant.name, title: variant.title, value: variant.value, doubt: variant.doubt }
    draft.value = null
    await act(variant.name, async (found) => {
      const own = numberOf(found, variant.name)
      if (own !== undefined && await hooks.exists(variant.name, own.number)) {
        notice.value = `Het nummer van ${variant.name} bestaat al. Er is geen nieuw artikel gemaakt; kijk bij de melding in de lijst.`
        return found
      }
      if (isCertain(variant)) return save(found, proposal)
      draft.value = proposal
      return found
    })
    // The server refused the name or the value, for example one that is there already: the user changes it.
    if (acting.fieldError('title') !== undefined || acting.fieldError('value') !== undefined) draft.value = proposal
  }

  function clearError(): void {
    acting.error.value = null
    acting.fieldErrors.value = {}
  }

  function cancel(): void {
    draft.value = null
    clearError()
  }

  async function save(found: SeriesVariants, variant: { name: string; title: string; value: string }): Promise<SeriesVariants> {
    const own = numberOf(found, variant.name)
    const row = await addSeriesVariant(groupId(), { name: variant.name, title: variant.title, value: variant.value })
    draft.value = null
    notice.value = `${variant.name} is toegevoegd als "${variant.title}". De kenmerken uit de PDF komen bij "Specificaties"; controleer ze daar en klik op "Opslaan".`
    hooks.added(row, own?.number ?? '')
    return { ...found, missing: without(found.missing, variant.name), numbers: found.numbers.map((item) => (item === own ? { ...item, article: row.id } : item)) }
  }

  async function add(): Promise<void> {
    if (draft.value === null) return
    const variant = draft.value
    await act(variant.name, (found) => save(found, variant))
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
      // Marked in an earlier visit: the last reading still has its source and its proposed name.
      const known = reported.get(variant.id) ?? (await last(groupId()))?.missing.find(({ name }) => name === variant.name)
      return {
        ...found,
        missing: [...found.missing, known ?? { name: variant.name, source: '', doubt: '', title: '', value: '' }],
        unstocked: found.unstocked.filter(({ id }) => id !== variant.id),
      }
    })
  }

  /** What the last reading says now. An error is no reason to stop: then it is as if nothing was read yet. */
  async function last(group: string): Promise<SeriesVariants | null> {
    try {
      return await fetchLastVariants(group)
    } catch (caught) {
      if (caught instanceof ApiError) return null
      throw caught
    }
  }

  let running: Promise<void> | null = null

  /** Makes sure that pasted numbers are compared with every PDF. A reading is an AI request, so only when the last one missed a PDF or there was none. */
  function compare(): Promise<void> {
    if (running !== null) return running
    if (compareError.value !== null) return Promise.resolve()
    const mine = read().finally(() => {
      if (running === mine) running = null
    })
    running = mine
    return mine
  }

  async function read(): Promise<void> {
    const group = groupId()
    // Asked again: a PDF may have been added or removed since the article was opened.
    let found = await last(group)
    if (group !== groupId()) return
    if (found?.all_read !== true) {
      comparing.value = true
      try {
        found = await readMissingVariants(group)
      } catch (caught) {
        if (group === groupId()) compareError.value = caught instanceof ApiError ? caught.userMessage : 'Onbekende fout'
        return
      } finally {
        comparing.value = false
      }
    }
    // Another main product may be on the screen by now.
    if (group === groupId()) variants.value = found
  }

  /** Waits for a comparison that is going on. */
  const compared = (): Promise<void> => running ?? Promise.resolve()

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

  // What was wrong with the text no longer holds once it is changed.
  watch(() => [draft.value?.title, draft.value?.value], (_, [before]) => {
    if (before !== undefined) clearError()
  })

  watch(groupId, () => {
    notice.value = ''
    draft.value = null
    compareError.value = null
    running = null
    reported.clear()
    const group = groupId()
    void last(group).then((found) => {
      if (group === groupId()) variants.value ??= found
    })
  }, { immediate: true })

  return { missing, unstocked, error, busy: acting.busy, busyWith, notice, comparing, compareError, fieldError: acting.fieldError, draft, start, cancel, add, skip, restore, compare, compared, remark }
}
