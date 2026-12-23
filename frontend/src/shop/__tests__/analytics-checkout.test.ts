// The shipping method that is measured at the checkout (analytiek.js): the real browser script in jsdom, with consent.
import { readFileSync } from 'node:fs'
import { resolve } from 'node:path'
import { afterEach, describe, expect, it } from 'vitest'

const script = readFileSync(resolve(__dirname, '../../../shop-assets/analytiek.js'), 'utf8')

/** Submits a checkout with these shipping fields and returns the measured events with their parameters. */
function submitCheckout(shipping: string): Record<string, Record<string, unknown>> {
  localStorage.setItem('aquatech_shop_consent', JSON.stringify({ v: Number(/CONSENT_VERSION = (\d+)/.exec(script)?.[1]), analytics: true, at: new Date().toISOString() }))
  document.body.setAttribute('data-shop-analytics', 'G-TEST')
  document.body.setAttribute('data-shop-events', JSON.stringify([{ name: 'begin_checkout', params: { currency: 'EUR', value: 10, items: [] } }]))
  document.body.innerHTML = `<form data-shop-checkout>${shipping}<input type="radio" name="paymentMethod" value="online" checked></form>`
  window.eval(script)
  document.querySelector('form')?.dispatchEvent(new Event('submit', { bubbles: true }))
  const layer = (window as unknown as { dataLayer: ArrayLike<unknown>[] }).dataLayer
  return Object.fromEntries(layer.filter((entry) => entry[0] === 'event').map((entry) => [entry[1], entry[2]])) as Record<string, Record<string, unknown>>
}

describe('analytiek.js at the checkout', () => {
  afterEach(() => {
    delete (window as unknown as { dataLayer?: unknown }).dataLayer
    document.documentElement.innerHTML = '<head></head><body></body>'
    localStorage.clear()
  })

  it('measures the chosen shipping method, not the first one', () => {
    const events = submitCheckout('<input type="radio" name="shippingMethod" value="pakket"><input type="radio" name="shippingMethod" value="koerier" checked>')
    expect(events.add_shipping_info?.shipping_tier).toBe('koerier')
    expect(events.add_payment_info?.payment_type).toBe('online')
  })

  it('measures no shipping method when none is chosen', () => {
    expect(submitCheckout('<input type="radio" name="shippingMethod" value="pakket">').add_shipping_info).toBeUndefined()
  })
})
