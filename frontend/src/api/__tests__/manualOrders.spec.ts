import { describe, expect, it } from 'vitest'

import { ENTRY_SOURCE_LABELS, ENTRY_SOURCES, parseEntryForm } from '../manualOrders'

describe('manualOrders', () => {
  it('has a Dutch label for every source', () => {
    for (const source of ENTRY_SOURCES) expect(ENTRY_SOURCE_LABELS[source]).not.toBe('')
  })

  it('starts empty when a concept is not a form of this version', () => {
    expect(parseEntryForm({})).toBeNull()
    expect(parseEntryForm('x')).toBeNull()
  })

  it('reads a saved form back', () => {
    const form = {
      customer: null, source: 'telefoon', customer_reference: '', contact_person: '', source_message: '', internal_note: '',
      desired_on: '', shipping_method: 'dpd', shipping_cost: '0', vat_shift: false, send_confirmation: true,
      street: '', house_number: '', postcode: '', city: '', country: 'NL', lines: [],
    }
    expect(parseEntryForm(form)?.source).toBe('telefoon')
  })
})
