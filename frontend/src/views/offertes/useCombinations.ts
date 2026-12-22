import { computed, ref, watch, type ComputedRef } from 'vue'

import { fetchChoiceOptions, type Choice, type ChoiceOption } from '@/api/quote-installation'
import { numberToInput } from '@/utils/money'

import { blankPart, inputToNumber, newKey, type PartForm, type PostForm, type RowForm } from './installation-form'

interface Host {
  customerId: () => string | null
  locked: ComputedRef<boolean>
  articleFields: (option: ChoiceOption) => Partial<PartForm>
}

/**
 * The combinations of a post from a template with choice fields (Melding: TAK-0367): one row per combination with a number
 * of units and an article per field. The articles are ordinary parts of the post; hours and amounts come from the server.
 */
export function useCombinations(post: () => PostForm, host: Host) {
  const options = ref(new Map<string, ChoiceOption[]>())
  const failed = ref(false)
  let request = 0

  watch([() => JSON.stringify([post().choices, post().time_choice]), host.customerId, host.locked], () => {
    if (host.locked.value) return
    const mine = ++request
    fetchChoiceOptions(post().choices, post().time_choice, host.customerId())
      .then((found) => {
        if (mine !== request) return
        options.value = found
        failed.value = false
      })
      .catch(() => { if (mine === request) failed.value = true })
  }, { immediate: true })

  /** The field the time depends on comes first: the other fields follow it. */
  const fields = computed(() => [...post().choices].sort((a, b) => Number(b.key === post().time_choice) - Number(a.key === post().time_choice)))

  function partOf(row: RowForm, choice: string | null): PartForm | undefined {
    return choice === null ? undefined : post().parts.find((part) => part.row === row.key && part.choice === choice)
  }

  function fitting(choice: Choice, mainId: string | null | undefined): ChoiceOption[] {
    return mainId ? (options.value.get(choice.key) ?? []).filter((option) => option.fits.includes(mainId)) : []
  }

  /** The articles for one dropdown: only what goes with the chosen sprinkler, or everything when nothing is linked to it. */
  function optionsFor(row: RowForm, choice: Choice): { list: { value: string; label: string }[]; unlinked: boolean } {
    const all = options.value.get(choice.key) ?? []
    const isMain = choice.key === post().time_choice
    const main = partOf(row, post().time_choice)?.article_id
    const fits = isMain ? [] : fitting(choice, main)
    const list = (fits.length > 0 ? fits : all).map((option) => ({ value: option.id, label: `${option.code} ${option.name}` }))
    const current = partOf(row, choice.key)
    if (current?.article_id && !list.some((option) => option.value === current.article_id)) list.unshift({ value: current.article_id, label: `${current.code} ${current.description}`.trim() })
    return { list: [{ value: '', label: 'Kies…' }, ...list], unlinked: !isMain && Boolean(main) && all.length > 0 && fits.length === 0 }
  }

  function put(row: RowForm, choice: Choice, option: ChoiceOption | undefined): void {
    const current = partOf(row, choice.key)
    if (option === undefined) {
      post().parts = post().parts.filter((part) => part !== current)
      return
    }
    if (current !== undefined) {
      Object.assign(current, host.articleFields(option))
      return
    }
    post().parts.push({
      ...blankPart('artikel'), ...host.articleFields(option), row: row.key, choice: choice.key, per_unit_hundredths: choice.quantity_hundredths,
      quantity: quantityFor(row, choice.quantity_hundredths),
    })
  }

  function choose(row: RowForm, choice: Choice, articleId: string): void {
    const option = (options.value.get(choice.key) ?? []).find((candidate) => candidate.id === articleId)
    if (articleId !== '' && option === undefined) return
    put(row, choice, option)
    if (choice.key !== post().time_choice || option === undefined) return
    // Another sprinkler: what does not go with it changes to the default, to the only one that fits, or is chosen again.
    for (const other of post().choices) {
      const fits = other.key === choice.key ? [] : fitting(other, option.id)
      if (fits.length === 0 || fits.some((candidate) => candidate.id === partOf(row, other.key)?.article_id)) continue
      put(row, other, fits.find((candidate) => candidate.id === other.default_article_id) ?? (fits.length === 1 ? fits[0] : undefined))
    }
  }

  function quantityFor(row: RowForm, perUnit: number): string {
    return numberToInput(Math.round(((inputToNumber(row.quantity) ?? 0) * perUnit) / 100))
  }

  function setQuantity(row: RowForm, quantity: string): void {
    row.quantity = quantity
    for (const part of post().parts) if (part.row === row.key && part.per_unit_hundredths !== null) part.quantity = quantityFor(row, part.per_unit_hundredths)
  }

  /** "+ Andere combinatie": one more row in the same post, starting as a copy of the last one. */
  function addRow(): void {
    const last = post().rows[post().rows.length - 1]
    const row = { key: newKey(), quantity: '1' }
    const parts = last === undefined ? [] : post().parts.filter((part) => part.row === last.key)
    post().rows.push(row)
    post().parts.push(...parts.map((part) => ({ ...part, key: newKey(), row: row.key, plan_key: null })))
    setQuantity(row, row.quantity)
  }

  function removeRow(row: RowForm): void {
    const current = post()
    current.rows = current.rows.filter((other) => other.key !== row.key)
    current.parts = current.parts.filter((part) => part.row !== row.key)
  }

  return { failed, fields, partOf, optionsFor, choose, setQuantity, addRow, removeRow }
}
