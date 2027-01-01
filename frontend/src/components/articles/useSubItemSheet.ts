import { computed, onBeforeUnmount, ref, watch, type ComputedRef, type Ref } from 'vue'

import { checkSubItemRows, saveSubItemRows, type Article, type SubItemRowCheck, type SubItemRowInput } from '@/api/articles'
import { ApiError, ApiValidationError } from '@/api/errors'
import { useDirtyBlock } from '@/composables/useUnsavedChanges'

/** Same limit as the server (SubItemRowsRequest). */
const MAX_ROWS = 200
const CHECK_DELAY_MS = 400

type SubRow = Article['sub_items'][number]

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
  const checks = ref<Record<string, SubItemRowCheck>>({})
  const error = ref<string | null>(null)
  const saving = ref(false)
  let sequence = 0
  let asked = 0
  let timer: ReturnType<typeof setTimeout> | undefined

  const numberOf = (row: SubRow): string => drafts.value[row.id] ?? row.manufacturer_code

  /** What goes to the server: only changed and new rows, in list order. `key` finds the row of an answer. */
  const pending: ComputedRef<{ key: string; input: SubItemRowInput }[]> = computed(() => [
    ...rows.value.filter((row) => numberOf(row).trim() !== row.manufacturer_code).map((row) => ({ key: row.id, input: { id: row.id, number: numberOf(row) } })),
    ...added.value.map(({ key, linkId, ...row }) => ({ key, input: { id: null, ...row, link_id: linkId } })),
  ])
  const block = useDirtyBlock('Subartikelen', () => pending.value.map((row) => row.input))
  block.markClean()

  function cancel(): void {
    drafts.value = {}
    added.value = []
    checks.value = {}
    error.value = null
  }

  function messageOf(caught: unknown): string {
    if (caught instanceof ApiValidationError) return caught.fieldErrors.rows?.join(' ') ?? 'Er is niets opgeslagen. Los eerst de meldingen in de lijst op.'
    return caught instanceof ApiError ? caught.userMessage : 'Onbekende fout'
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

  /** Changes a new row; an earlier choice for it no longer holds. Not while saving, because that empties the draft. */
  function change(row: AddedRow, fields: Partial<AddedRow>): void {
    if (saving.value) return
    Object.assign(row, { confirmed: false, ...(fields.number === undefined ? {} : { linkId: null }), ...fields })
  }

  function remove(row: AddedRow): void {
    added.value = added.value.filter((item) => item.key !== row.key)
  }

  function newRow(number: string, value = ''): AddedRow {
    return { key: `nieuw-${String(++sequence)}`, number, code: '', name: '', value, diameter: '', thread: '', linkId: null, confirmed: false }
  }

  function addRow(number: string, value: string): void {
    added.value = [...added.value, newRow(number, value)]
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
      error.value = `Plak hoogstens ${String(MAX_ROWS)} nummers tegelijk. Er is niets ingevuld.`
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

  return { added, checks, error, saving, dirty: block.dirty, numberOf, setNumber, addRow, change, remove, paste, save, cancel }
}
