import { computed, onBeforeUnmount, ref, watch, type ComputedRef, type Ref } from 'vue'

import { checkSubItemRows, saveSubItemRows, type Article, type SubItemRowCheck, type SubItemRowInput } from '@/api/articles'
import { ApiError, ApiValidationError } from '@/api/errors'
import { useDirtyBlock } from '@/composables/useUnsavedChanges'

/** Same limit as the server (SubItemRowsRequest). */
const MAX_ROWS = 200
const TOO_MANY = `Plak hoogstens ${String(MAX_ROWS)} nummers tegelijk. Er is niets ingevuld.`
const CHECK_DELAY_MS = 400

type SubRow = Article['sub_items'][number]

/** A number as the server compares it: without spaces, capitals and leading zeros. */
export const numberKey = (text: string): string => text.replace(/\s/g, '').toUpperCase().replace(/^0+/, '')

/** A new row at the bottom of the list; nothing exists on the server yet. */
export interface AddedRow {
  key: string
  number: string
  code: string
  name: string
  value: string
  diameter: string
  thread: string
  linkId: string | null
  confirmed: boolean
  /** From the empty field below the list and not changed since: it leaves again when its article is in the list already. */
  loose: boolean
}

/** The parts of a text that tell one type from another: "4/9" as a whole, and every number. */
const typeParts = (text: string): string[] => [...text.match(/\d+(?:\s*\/\s*\d+)+/g) ?? [], ...text.match(/\d+/g) ?? []].map((part) => part.replace(/\s/g, ''))

/** Whether the type name of the PDF can be this sub-article: "S4 4/9" can be "Bronpomp 4/9 M", not "Bronpomp S4 1/9 M". */
function fits(name: string, row: SubRow): boolean {
  const ours = typeParts([row.code, row.name, ...Object.values(row.sub_values)].join(' '))
  return typeParts(name).every((part) => ours.includes(part))
}

/** The first column of a pasted block; an empty cell stays in, because the numbers keep their place in the list. */
export function pastedColumn(text: string): string[] {
  return text.replace(/\r\n?/g, '\n').replace(/\n+$/, '').split('\n').map((line) => (line.split('\t')[0] ?? '').trim())
}

/**
 * The manufacturer numbers of the Subartikelen list (Melding: TAK-0643): typed or pasted numbers and new rows stay a draft
 * until Opslaan. While typing the server says per row what saving would do; `emitSaved` gets the saved main product.
 */
export function useSubItemSheet(group: () => Article, rows: Ref<SubRow[]>, emitSaved: (article: Article) => void) {
  /** Typed numbers by sub-article. */
  const drafts = ref<Record<string, string>>({})
  const added = ref<AddedRow[]>([])
  /** The numbers that came from a PDF, by sub-article. */
  const proposed = ref<Record<string, string>>({})
  const checks = ref<Record<string, SubItemRowCheck>>({})
  const error = ref<string | null>(null)
  /** What the empty field below the list did not add, because it is in the list already. */
  const skipped = ref<string[]>([])
  const saving = ref(false)
  let sequence = 0
  let asked = 0
  let timer: ReturnType<typeof setTimeout> | undefined

  const numberOf = (row: SubRow): string => drafts.value[row.id] ?? row.manufacturer_code

  /** What goes to the server: only changed and new rows, in list order. `key` finds the row of an answer. */
  const pending: ComputedRef<{ key: string; input: SubItemRowInput }[]> = computed(() => [
    ...rows.value.filter((row) => numberOf(row).trim() !== row.manufacturer_code).map((row) => ({ key: row.id, input: { id: row.id, number: numberOf(row) } })),
    ...added.value.map(({ key, number, code, name, value, diameter, thread, linkId, confirmed }) => ({ key, input: { id: null, number, code, name, value, diameter, thread, link_id: linkId, confirmed } })),
  ])
  const block = useDirtyBlock('Subartikelen', () => pending.value.map((row) => row.input))
  block.markClean()

  function cancel(): void {
    drafts.value = {}
    added.value = []
    proposed.value = {}
    checks.value = {}
    error.value = null
    skipped.value = []
  }

  function messageOf(caught: unknown): string {
    if (caught instanceof ApiValidationError) return caught.fieldErrors.rows?.join(' ') ?? 'Er is niets opgeslagen. Los eerst de meldingen in de lijst op.'
    return caught instanceof ApiError ? caught.userMessage : 'Onbekende fout'
  }

  /** A number of a supplier can belong to a sub-article of this list too; only the server knows. */
  function dropListed(): void {
    const listed = new Map(rows.value.map((row) => [row.id, row.code]))
    for (const row of added.value.filter((item) => item.loose)) {
      const code = listed.get(checks.value[row.key]?.article?.id ?? '')
      if (code === undefined || checks.value[row.key]?.action !== 'refuse') continue
      remove(row)
      skipped.value = [...skipped.value, `${row.number} (${code})`]
    }
  }

  /** Only the answer to the last question counts: an older one may come in later. */
  async function check(): Promise<void> {
    const question = ++asked
    const list = pending.value
    if (list.length === 0) {
      checks.value = {}
      return
    }
    try {
      const answers = await checkSubItemRows(group().id, list.map((row) => row.input))
      if (question !== asked) return
      checks.value = Object.fromEntries(list.flatMap((row, index) => (answers[index] === undefined ? [] : [[row.key, answers[index]]])))
      dropListed()
    } catch (caught) {
      if (question === asked) error.value = messageOf(caught)
    }
  }

  watch(pending, (next, previous) => {
    if (JSON.stringify(next) === JSON.stringify(previous)) return
    clearTimeout(timer)
    asked++
    error.value = null
    timer = setTimeout(() => void check(), CHECK_DELAY_MS)
  })
  watch(() => group().id, cancel)
  onBeforeUnmount(() => {
    clearTimeout(timer)
  })

  function setNumber(id: string, number: string): void {
    drafts.value = { ...drafts.value, [id]: number }
  }

  /** Puts a number from the PDF in the field; it waits for Opslaan like a typed one. */
  function propose(id: string, number: string): void {
    setNumber(id, number)
    proposed.value = { ...proposed.value, [id]: number }
  }

  /** Only empty fields, and only a number that is the one number of its sub-article, with a name that fits, and is not in the list yet. */
  function proposeAll(numbers: readonly { number: string; name: string; article: string | null }[]): void {
    if (saving.value) return
    for (const row of rows.value) {
      // The rest comes with a next reading, after these are saved.
      if (pending.value.length >= MAX_ROWS) return
      const own = numbers.filter((item) => item.article === row.id)
      const inList = [...rows.value.map(numberOf), ...added.value.map((item) => item.number)].map(numberKey)
      if (own[0] !== undefined && own.length === 1 && fits(own[0].name, row) && numberOf(row).trim() === '' && !inList.includes(numberKey(own[0].number))) propose(row.id, own[0].number)
    }
  }

  /** Whether this number is still the one from the PDF and is not saved yet. */
  const isProposed = (row: SubRow): boolean => numberOf(row) !== row.manufacturer_code && proposed.value[row.id] === numberOf(row)

  /** Changes a new row; an earlier choice for it no longer holds. Not while saving, because that empties the draft. */
  function change(row: AddedRow, fields: Partial<AddedRow>): void {
    if (saving.value) return
    Object.assign(row, { confirmed: false, loose: false, ...(fields.number === undefined ? {} : { linkId: null }), ...fields })
  }

  function remove(row: AddedRow): void {
    added.value = added.value.filter((item) => item.key !== row.key)
  }

  function newRow(number: string, value = '', loose = false): AddedRow {
    return { key: `nieuw-${String(++sequence)}`, number, code: '', name: '', value, diameter: '', thread: '', linkId: null, confirmed: false, loose }
  }

  function addRow(number: string, value: string): void {
    added.value = [...added.value, newRow(number, value)]
  }

  /** The empty field below the list: one new row per number that is not in the list yet; the rows that are there stay as they are. */
  function addNumbers(numbers: readonly string[]): void {
    if (saving.value) return
    const listed = new Map([...added.value.map((row) => [numberKey(row.number), 'nieuwe rij'] as const), ...rows.value.map((row) => [numberKey(numberOf(row)), row.code] as const)])
    const fresh: AddedRow[] = []
    const known: string[] = []
    for (const number of numbers) {
      const key = numberKey(number)
      if (number.trim() === '') continue
      const place = key === '' ? undefined : listed.get(key)
      if (place !== undefined) {
        known.push(`${number} (${place})`)
        continue
      }
      listed.set(key, 'nieuwe rij')
      fresh.push(newRow(number, '', true))
    }
    if (pending.value.length + fresh.length > MAX_ROWS) {
      error.value = TOO_MANY
      return
    }
    skipped.value = known
    if (fresh.length > 0) added.value = [...added.value, ...fresh]
  }

  /** Everything that is pasted in the empty field counts, one number too. */
  function pasteNew(event: ClipboardEvent): void {
    event.preventDefault()
    addNumbers(pastedColumn(event.clipboardData?.getData('text/plain') ?? ''))
  }

  /** Fills the numbers from this place in the list down; what is left over becomes new rows. */
  function fill(from: number, numbers: readonly string[]): void {
    const nextDrafts = { ...drafts.value }
    const nextAdded = added.value.map((row) => ({ ...row }))
    numbers.forEach((number, offset) => {
      if (number === '') return
      const index = from + offset
      const row = rows.value[index]
      const extra = nextAdded[index - rows.value.length]
      if (row !== undefined) nextDrafts[row.id] = number
      else if (extra !== undefined) change(extra, { number })
      else nextAdded.push(newRow(number))
    })
    const changed = rows.value.filter((row) => (nextDrafts[row.id] ?? row.manufacturer_code) !== row.manufacturer_code).length
    if (changed + nextAdded.length > MAX_ROWS) {
      error.value = TOO_MANY
      return
    }
    drafts.value = nextDrafts
    added.value = nextAdded
  }

  /** A pasted column fills the list from this row down; one plain number just goes into the field. Returns whether it was a column. */
  function paste(from: number, event: ClipboardEvent): boolean {
    const text = event.clipboardData?.getData('text/plain') ?? ''
    if (!/[\n\r\t]/.test(text)) return false
    event.preventDefault()
    fill(from, pastedColumn(text))
    return true
  }

  async function save(): Promise<void> {
    if (saving.value || pending.value.length === 0) return
    saving.value = true
    error.value = null
    try {
      const saved = await saveSubItemRows(group().id, pending.value.map((row) => row.input))
      cancel()
      emitSaved(saved)
    } catch (caught) {
      // The check tells per row what is wrong, with the choices that belong to it.
      if (caught instanceof ApiValidationError) await check()
      error.value = messageOf(caught)
    } finally {
      saving.value = false
    }
  }

  return { added, checks, error, saving, dirty: block.dirty, numberOf, setNumber, propose, proposeAll, isProposed, addRow, addNumbers, pasteNew, skipped, change, remove, paste, save, cancel }
}
