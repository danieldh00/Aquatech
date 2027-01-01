import { vi } from 'vitest'

export const ids = {
  article: '0193a1c2-7d4e-7f00-8a00-0000000000a1',
  group: '0193a1c2-7d4e-7f00-8a00-0000000000a2',
  category: '0193a1c2-7d4e-7f00-8a00-0000000000c1',
  supplierA: '0193a1c2-7d4e-7f00-8a00-0000000000d1',
  supplierB: '0193a1c2-7d4e-7f00-8a00-0000000000d2',
  supplierC: '0193a1c2-7d4e-7f00-8a00-0000000000d3',
  packaging: '0193a1c2-7d4e-7f00-8a00-0000000000f1',
  packagingTwo: '0193a1c2-7d4e-7f00-8a00-0000000000f2',
}

/** A full article answer as the API sends it, with optional overrides. */
export function article(overrides: Record<string, unknown> = {}) {
  return {
    id: ids.article,
    code: 'UD.KBI.20.12',
    name: 'Koppeling 20 mm',
    unit: 'stuk',
    ean: null,
    category_id: ids.category,
    sub_group_id: null,
    is_group: false,
    group_id: null,
    sub_items_count: 0,
    cost_price_cents: 100,
    sale_price_cents: 250,
    price_mode: 'vast',
    archived: false,
    description: null,
    notes: null,
    main_group_id: null,
    options: null,
    sub_values: {},
    vat_rate: 21,
    revenue_group: null,
    business_price_cents: null,
    price_factor: null,
    weight_grams: null,
    unit_content: null,
    stock_managed: true, stock_display: 'auto', stock_display_days: null,
    specifications: null,
    price: { factor: '1.8000', source: 'standaard', factor_price_cents: 180, margin_pct: 60 },
    group: null,
    aliases: [],
    suppliers: [],
    packagings: [],
    stock_split: [],
    stock_loose: null,
    sub_items: [],
    ...overrides,
  }
}

/** Replaces fetch: answers `status`/`body` for every request and records method, path and parsed JSON body. */
export function recordFetch(status: number, body: unknown) {
  const requests: { method: string; path: string; body: unknown }[] = []
  document.cookie = 'XSRF-TOKEN=test'
  vi.stubGlobal('fetch', (input: RequestInfo | URL, init?: RequestInit) => {
    const path = typeof input === 'string' ? input : input instanceof URL ? input.pathname : input.url
    // The Subartikelen list asks this as it opens (TAK-0639); these tests are about the other requests.
    if (init?.method !== 'POST' && path.endsWith('/documents/variants')) return Promise.resolve(Response.json({ variants: null }))
    const raw = init?.body
    requests.push({ method: init?.method ?? 'GET', path, body: typeof raw === 'string' ? JSON.parse(raw) : undefined })
    return Promise.resolve(new Response(JSON.stringify(body), { status }))
  })
  return requests
}
