import { describe, expect, it } from 'vitest'

import type { ContentForm } from '@/api/website'

import { bodyOf, sectionsOf, slugFrom, startOf } from '../content-form'
import { isLink } from '../site-text'

const field = (name: string, section = '', locked = false): ContentForm['fields'][number] => ({ name, label: name, type: 'text', section, hint: null, required: false, locked })
const form: ContentForm = {
  id: 'p1', name: 'Over ons', singular: 'Pagina', address: '/over-ons', site: null, can_delete: false, version: 'v1', builder: null,
  fields: [field('name', '', true), field('title'), field('text', 'Teksten'), field('title_2')],
  values: { name: 'about', title: 'Over ons', text: null, title_2: '' },
  photo_texts: true, seo: null,
  photos: [{ id: 'f1', image: 'images/a.jpg', text: '<p>Foto</p>' }],
}

describe('form of the website (TAK-0635)', () => {
  it('makes an address from a title by the rule of the old website', () => {
    expect(slugFrom('  Bron, pomp & 100% water/put?  ')).toBe('bron-pomp-&-100-waterput')
  })

  it('puts the fields below their heading, in their own order', () => {
    expect(sectionsOf(form.fields).map(({ title, fields }) => [title, fields.map(({ name }) => name)])).toEqual([['Algemeen', ['name', 'title', 'title_2']], ['Teksten', ['text']]])
  })

  it('sends back what it got, without the field that is fixed', () => {
    expect(bodyOf(form, startOf(form))).toEqual({ version: 'v1', title: 'Over ons', text: null, title_2: null, photos: [{ id: 'f1', image: 'images/a.jpg', text: '<p>Foto</p>' }] })
    expect(bodyOf({ ...form, photo_texts: null }, startOf(form))).not.toHaveProperty('photos')
  })

  it.each([['/over-ons', true], ['https://example.com', true], ['mailto:a@example.com', true], ['javascript:alert(1)', false], ['//example.com', false]])('link %s: %s', (link, allowed) => {
    expect(isLink(link)).toBe(allowed)
  })
})
