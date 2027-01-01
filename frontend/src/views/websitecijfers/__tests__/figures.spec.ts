import { describe, expect, it } from 'vitest'

import { chances, cookieShares, minutes, position } from '../figures'

describe('figures of the website', () => {
  it('has more answers than notices when an answer came a day later', () => {
    expect(cookieShares({ shown: 1, agreed: 1, refused: 1 })).toEqual({ agreed: '50,0%', refused: '50,0%', ignored: '0,0%' })
    expect(cookieShares({ shown: 0, agreed: 0, refused: 0 }).agreed).toBe('–')
  })

  it('names as chances only what is seen often and stands just too low', () => {
    const row = (name: string, impressions: number, place: number) => ({ name, clicks: 0, impressions, position: place, page: null })
    expect(chances([row('hoog', 50, 2), row('weinig', 9, 8), row('kans', 10, 4), row('beste', 80, 20), row('diep', 90, 21)]).map(({ name }) => name)).toEqual(['beste', 'kans'])
  })

  it('writes an unknown time and place as a dash', () => {
    expect([minutes(65), minutes(null), position(0), position(7.25)]).toEqual(['1:05', '–', '–', '7,3'])
  })
})
