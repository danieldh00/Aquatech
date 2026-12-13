import { describe, expect, it } from 'vitest'

import { recentPlanOf } from '../recent-plan'

const storage = (value: unknown) => ({ getItem: () => (value === null ? null : JSON.stringify(value)) })
const draft = (extra: object) => ({ owner: 'u1@', meta: { name: 'Tuin Jansen', customer: 'Jansen', address: 'Hoofdstraat 1' }, areas: [{}], sprinklers: [{}, {}], ...extra })

describe('recentPlanOf', () => {
  it('describes the own draft with singular and plural counts', () => {
    expect(recentPlanOf(storage(draft({})), 'u1@')).toEqual({ name: 'Tuin Jansen', description: 'Jansen · Hoofdstraat 1 · 1 vlak, 2 sproeiers' })
  })
  it('ignores a draft of someone else, an empty draft and broken storage', () => {
    expect(recentPlanOf(storage(draft({})), 'u2@')).toBeNull()
    expect(recentPlanOf(storage(draft({ areas: [], sprinklers: [] })), 'u1@')).toBeNull()
    expect(recentPlanOf({ getItem: () => '{kapot' }, 'u1@')).toBeNull()
    expect(recentPlanOf(storage(null), 'u1@')).toBeNull()
  })
})
