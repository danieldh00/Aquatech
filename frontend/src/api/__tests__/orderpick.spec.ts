import { describe, expect, it } from 'vitest'

import { createApiClient } from '@/api/http'
import { pickOrder, scanMatches, shippingLabel } from '@/api/orderpick'

describe('scanMatches', () => {
  const line = { scan_codes: ['8712345678906', 'UD.KBI.20.12@DOOS'] }

  it('matches an EAN or code exactly, ignoring capitals and spaces', () => {
    expect(scanMatches(line, '8712345678906')).toBe(true)
    expect(scanMatches(line, ' ud.kbi.20.12@doos ')).toBe(true)
  })

  it('matches an EAN with or without leading zeros', () => {
    expect(scanMatches({ scan_codes: ['0012345678905'] }, '12345678905')).toBe(true)
    expect(scanMatches({ scan_codes: ['12345678905'] }, '012345678905')).toBe(true)
  })

  it('refuses an empty or unknown code', () => {
    expect(scanMatches(line, '  ')).toBe(false)
    expect(scanMatches(line, 'UD.KBI.20.12')).toBe(false)
    expect(scanMatches(line, '8712345678907')).toBe(false)
  })
})

describe('shippingLabel', () => {
  it('names known methods and passes unknown ones', () => {
    expect(shippingLabel('dpd')).toBe('DPD')
    expect(shippingLabel('ophalen')).toBe('Afhalen')
    expect(shippingLabel('koerier')).toBe('koerier')
  })
})

describe('pickOrder', () => {
  const shipment = { id: '0193a1c2-7d4e-7f00-8a00-0000000000a1', number: 1, shipped_at: null, shipped_by_name: 'Piet', carrier: 'dpd', tracking_code: null, has_label: false, lines: [] }
  const result = { shipment, complete: false, number: 'W-1' }

  it('sends the reason for a backorder only when there is one', async () => {
    const bodies: unknown[] = []
    const client = createApiClient({
      readCookies: () => 'XSRF-TOKEN=test',
      fetcher: (_input, init) => {
        bodies.push(JSON.parse(typeof init?.body === 'string' ? init.body : '{}'))
        return Promise.resolve(new Response(JSON.stringify(result), { status: 201 }))
      },
    })
    const lineId = '0193a1c2-7d4e-7f00-8a00-0000000000b1'

    await pickOrder('0193a1c2-7d4e-7f00-8a00-0000000000c1', [{ line_id: lineId, qty: 1 }], 0, [], undefined, client)
    await pickOrder('0193a1c2-7d4e-7f00-8a00-0000000000c1', [{ line_id: lineId, qty: 1 }], 0, [{ line_id: lineId, reason: 'voorraad_klopte_niet', actual_stock: 1 }], undefined, client)
    await pickOrder('0193a1c2-7d4e-7f00-8a00-0000000000c1', [{ line_id: lineId, qty: 1 }], 0, [], '0193a1c2-7d4e-7f00-8a00-0000000000d1', client)

    expect(bodies[0]).toEqual({ lines: [{ line_id: lineId, qty: 1 }], shipment_count: 0 })
    expect(bodies[1]).toMatchObject({ backorder: [{ line_id: lineId, reason: 'voorraad_klopte_niet', actual_stock: 1 }] })
    expect(bodies[2]).toMatchObject({ client_id: '0193a1c2-7d4e-7f00-8a00-0000000000d1' })
  })
})
