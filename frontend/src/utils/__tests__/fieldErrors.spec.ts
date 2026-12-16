import { describe, expect, it } from 'vitest'

import { fieldErrorText } from '../fieldErrors'

describe('fieldErrorText', () => {
  it('names every refused field with its reason', () => {
    expect(fieldErrorText({ 'values.Maat': ['vul een waarde in.'], code: ['De code X is al in gebruik.'] }, { code: 'Code' })).toBe(
      'Maat: vul een waarde in. Code: De code X is al in gebruik.',
    )
  })

  it('does not repeat a label the message already starts with', () => {
    expect(fieldErrorText({ 'values.Maat': ['Maat: vul een waarde in.'] })).toBe('Maat: vul een waarde in.')
  })

  it('returns null without errors', () => {
    expect(fieldErrorText({})).toBeNull()
  })
})
