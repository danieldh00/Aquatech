/** Countries a supplier can be in, Dutch names (the value is stored as this text). Common sourcing countries first. */
export const SUPPLIER_COUNTRIES: readonly string[] = [
  'Nederland', 'België', 'Duitsland', 'Frankrijk', 'Italië', 'Spanje', 'Portugal', 'Verenigd Koninkrijk', 'Ierland', 'Luxemburg',
  'Oostenrijk', 'Zwitserland', 'Denemarken', 'Zweden', 'Noorwegen', 'Finland', 'Polen', 'Tsjechië', 'Slowakije', 'Hongarije',
  'Roemenië', 'Bulgarije', 'Griekenland', 'Turkije', 'Israël', 'China', 'Taiwan', 'India', 'Verenigde Staten', 'Canada',
]

/** The dropdown choices; a saved country that is not in the list stays selectable so editing never loses it. */
export function countryOptions(current: string): { value: string; label: string }[] {
  const names = current !== '' && !SUPPLIER_COUNTRIES.includes(current) ? [current, ...SUPPLIER_COUNTRIES] : [...SUPPLIER_COUNTRIES]
  const options = names.map((name) => ({ value: name, label: name }))

  return current === '' ? [{ value: '', label: 'Kies een land' }, ...options] : options
}
