/** A number field as the API wants it: empty is "no order given". */
export function toSort(text: string): number | null {
  const value = Number(text.trim())
  return text.trim() === '' || !Number.isFinite(value) ? null : Math.trunc(value)
}
