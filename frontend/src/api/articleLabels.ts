import * as z from 'zod/mini'

import { api, type ApiClient } from './http'

/**
 * Client for the article labels (domain Articles, ADR 0111): the label templates (reading needs `voorraad`, saving
 * needs `beheer`) and the label PDF for chosen articles. The PDF has one label per page on the size of the label.
 */

export const labelTemplateSchema = z.object({
  key: z.string(),
  name: z.string(),
  width_mm: z.number(),
  height_mm: z.number(),
  barcode: z.enum(['auto', 'ean', 'code128']),
  show_name: z.boolean(),
  show_code: z.boolean(),
  show_price: z.boolean(),
  price: z.enum(['incl', 'excl']),
})
export type LabelTemplate = z.infer<typeof labelTemplateSchema>

export const labelConfigSchema = z.object({
  templates: z.array(labelTemplateSchema),
  default_key: z.string(),
})
export type LabelConfig = z.infer<typeof labelConfigSchema>

/** What Beheer sends: the key of a new template is made by the server, `default_key` may be empty, a size is as typed. */
export interface LabelConfigInput {
  templates: (Omit<LabelTemplate, 'key' | 'width_mm' | 'height_mm'> & { key: string | null; width_mm: number | string; height_mm: number | string })[]
  default_key: string | null
  /** Position of the default in `templates`; wins over `default_key` (a new template has no key yet). */
  default_index: number
}

export const BARCODE_CHOICES = [
  { value: 'auto', label: 'QR-code (EAN, anders artikelcode)' },
  { value: 'ean', label: 'Streepjescode, alleen EAN' },
  { value: 'code128', label: 'Streepjescode, artikelcode (Code 128)' },
]

export const PRICE_CHOICES = [
  { value: 'incl', label: 'Incl. btw' },
  { value: 'excl', label: 'Excl. btw' },
]

export function fetchLabelTemplates(client: ApiClient = api): Promise<LabelConfig> {
  return client.request('/api/articles/label-templates', { schema: labelConfigSchema })
}

/** Replaces the templates; the answer is what the server stored (keys and default included). */
export function saveLabelTemplates(input: LabelConfigInput, client: ApiClient = api): Promise<LabelConfig> {
  return client.request('/api/articles/label-templates', { method: 'PUT', body: input, schema: labelConfigSchema })
}

/** The label PDF for these articles (a number of labels per article) on the chosen template. */
export function downloadLabels(items: { id: string; qty: number }[], template: string, client: ApiClient = api): Promise<{ blob: Blob; filename: string }> {
  return client.download('/api/articles/labels', undefined, 'POST', undefined, { template, items })
}
