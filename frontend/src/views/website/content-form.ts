import type { ContentField, ContentForm } from '@/api/website'

/** The last part of an address made from a title, by the rule of the old website. */
export function slugFrom(title: string): string {
  return title.trim().toLowerCase().replace(/[,*/?#%\\]/g, '').replace(/\s+/g, '-')
}

/** The fields below each other, per heading and in their own order; those without a heading come first. */
export function sectionsOf<Field extends Pick<ContentField, 'section'>>(fields: readonly Field[]): { title: string, fields: Field[] }[] {
  const sections: { title: string, fields: Field[] }[] = []
  for (const field of fields) {
    const title = field.section || 'Algemeen'
    const known = sections.find((section) => section.title === title)
    if (known) known.fields.push(field)
    else sections.push({ title, fields: [field] })
  }
  return sections
}

/** What the screen edits: every field as text, and the photos with a key that stays the same. */
export function startOf(form: ContentForm) {
  return {
    values: Object.fromEntries(form.fields.map((field) => [field.name, form.values[field.name] ?? ''])),
    photos: form.photos.map((photo) => ({ ...photo, key: photo.id ?? photo.image })),
  }
}

/** What the server gets: a field that is fixed stays out. */
export function bodyOf(form: ContentForm, { values, photos }: ReturnType<typeof startOf>): Record<string, unknown> {
  return {
    version: form.version,
    ...Object.fromEntries(form.fields.filter((field) => !field.locked).map((field) => [field.name, values[field.name] === '' ? null : values[field.name]])),
    ...(form.photo_texts === null ? {} : { photos: photos.map(({ id, image, text }) => ({ id, image, text })) }),
  }
}

/** A text of an old site can be long; a list shows the start. */
export function shortText(value: string | number | null | undefined): string {
  const text = value === null || value === undefined ? '' : String(value)
  return text.length > 45 ? `${text.slice(0, 45)}…` : text
}
