import * as z from 'zod/mini'

import { api, type ApiClient } from '@/api/http'

/**
 * Own tasks and notes in the mobile app (Melding: TAK-0036): only the signed-in user sees them. A photo is shrunk by the
 * browser and sent with its thumbnail; the server keeps it encrypted.
 */
const noteSchema = z.object({
  id: z.guid(),
  kind: z.enum(['taak', 'notitie']),
  body: z.string(),
  due_on: z.nullable(z.string()),
  done_at: z.nullable(z.string()),
  has_photo: z.boolean(),
  created_at: z.nullable(z.string()),
})
export type Note = z.infer<typeof noteSchema>

const listSchema = z.object({ open: z.array(noteSchema), done: z.array(noteSchema) })
export type NoteList = z.infer<typeof listSchema>

export interface NoteInput {
  kind: Note['kind']
  body: string
  dueOn: string | null
  photo: { image: Blob; thumb: Blob } | null
}

export function fetchNotes(client: ApiClient = api): Promise<NoteList> {
  return client.request('/api/notes', { schema: listSchema })
}

/** Adds a task or note. With `idempotencyKey` a repeated tap never stores it twice. */
export function addNote(input: NoteInput, client: ApiClient = api, idempotencyKey?: string): Promise<Note> {
  const form = new FormData()
  form.append('kind', input.kind)
  form.append('body', input.body)
  if (input.dueOn !== null && input.dueOn !== '') form.append('due_on', input.dueOn)
  if (input.photo !== null) {
    form.append('photo', input.photo.image, 'foto.jpg')
    form.append('thumb', input.photo.thumb, 'mini.jpg')
  }
  const headers = idempotencyKey === undefined ? undefined : { 'Idempotency-Key': idempotencyKey }
  return client.request('/api/notes', { method: 'POST', body: form, schema: noteSchema, headers })
}

export function updateNote(id: string, changes: { body?: string; due_on?: string | null; done?: boolean }, client: ApiClient = api): Promise<Note> {
  return client.request(`/api/notes/${encodeURIComponent(id)}`, { method: 'PATCH', body: changes, schema: noteSchema })
}

export function deleteNote(id: string, client: ApiClient = api): Promise<void> {
  return client.request(`/api/notes/${encodeURIComponent(id)}`, { method: 'DELETE' })
}

/** Address of the photo (the session cookie goes along, so an <img> can show it). */
export function notePhotoUrl(id: string, thumb: boolean): string {
  return `/api/notes/${encodeURIComponent(id)}/photo${thumb ? '?thumb=1' : ''}`
}
