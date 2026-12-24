import { describe, expect, it } from 'vitest'

import { pageFields, pageForServer, pagePath } from '../content-model'

describe('page model', () => {
  it('treats a page from before the types as an information page in the Over ons column', () => {
    const fields = pageFields({ title: 'Verzenden', footer: true })
    expect(fields.type).toBe('informatie')
    expect(fields.column).toBe('over-ons')
    expect(pageFields({ title: 'x', footer: false }).column).toBe('niet')
  })

  it('reads and writes the article fields', () => {
    const fields = pageFields({ title: 'Gids', type: 'artikel', rubriek: 'blog', codes: ['A1', 'B2'], categories: ['slangen'], column: 'kennisbank', publishedOn: '2026-12-14' })
    expect(fields).toMatchObject({ type: 'artikel', rubriek: 'blog', codes: 'A1, B2', categories: 'slangen', column: 'kennisbank' })
    expect(pageForServer(fields)).toMatchObject({ type: 'artikel', footer: true, column: 'kennisbank', publishedOn: '2026-12-14', codes: ['A1', 'B2'], categories: ['slangen'] })
  })

  it('builds the shop address per type', () => {
    expect(pagePath('gids', 'artikel', 'tips')).toBe('kennisbank/tips/gids/')
    expect(pagePath('hoveniers', 'landing')).toBe('advies/hoveniers/')
    expect(pagePath('verzenden')).toBe('pagina/verzenden/')
  })
})
