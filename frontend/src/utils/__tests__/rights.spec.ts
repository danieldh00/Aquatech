import { describe, expect, it } from 'vitest'

import { neededBy, rightsWithNeeds } from '../rights'

const catalogue = [
  { key: 'plannen', needs: [] },
  { key: 'plannen.alle', needs: ['plannen'] },
  { key: 'plannen.goedkeuren', needs: ['plannen.alle'] },
  { key: 'werkorders', needs: [] },
]

describe('rights', () => {
  it('adds the whole chain of needed rights, in catalogue order, and drops unknown keys', () => {
    expect(rightsWithNeeds(['plannen.goedkeuren', 'onbekend'], catalogue)).toEqual(['plannen', 'plannen.alle', 'plannen.goedkeuren'])
    expect(rightsWithNeeds(['werkorders', 'werkorders'], catalogue)).toEqual(['werkorders'])
    expect(rightsWithNeeds([], catalogue)).toEqual([])
  })

  it('names the checked rights that need a right, also through another right', () => {
    const checked = ['plannen', 'plannen.alle', 'plannen.goedkeuren', 'werkorders']
    expect(neededBy('plannen', checked, catalogue)).toEqual(['plannen.alle', 'plannen.goedkeuren'])
    expect(neededBy('werkorders', checked, catalogue)).toEqual([])
  })
})
