import * as z from 'zod/mini'

import { preloaded } from '@/preload'

import { api, type ApiClient } from './http'
import { orderSchema, type Order, type Parcel } from './purchasing'

/**
 * Track & trace of purchase orders for a customer order (Melding: TAK-0649): the parcels, the link of the supplier
 * (TAK-0650) and the key of 17TRACK. All for staff; the supplier uses `supplierTracking.ts`.
 */

/** The carriers by their key; the same list as `Carriers::ALL` in the backend (RuleConstantsTest guards it). */
export const CARRIERS: Record<string, string> = {
  'dhl': 'DHL',
  'dhl-express': 'DHL Express',
  'dhl-de': 'DHL Paket (Duitsland)',
  'dhl-nl': 'DHL Parcel (Nederland)',
  'dhl-es': 'DHL Parcel (Spanje)',
  'dpd': 'DPD',
  'dpd-de': 'DPD (Duitsland)',
  'dpd-nl': 'DPD (Nederland)',
  'dpd-be': 'DPD (België)',
  'brt': 'BRT (DPD Italië)',
  'gls': 'GLS',
  'gls-it': 'GLS (Italië)',
  'gls-de': 'GLS (Duitsland)',
  'gls-nl': 'GLS (Nederland)',
  'ups': 'UPS',
  'fedex': 'FedEx',
  'tnt': 'TNT',
  'postnl': 'PostNL',
  'poste': 'Poste Italiane',
  'sda': 'SDA (Italië)',
}

const STATUS_LABELS: Record<string, string> = {
  besteld: 'Nog niet verstuurd',
  aangemeld: 'Aangemeld bij de vervoerder',
  onderweg: 'Onderweg',
  bezorging: 'Wordt bezorgd',
  afhaalpunt: 'Ligt bij een afhaalpunt',
  bezorgd: 'Aangekomen op het afleveradres',
  probleem: 'Probleem bij de vervoerder',
}

const ERROR_TEXTS: Record<string, string> = {
  nummer: 'In de link staat geen volgnummer dat we herkennen. Vul het nummer in, of zet de status met de hand.',
  vervoerder: '17TRACK herkent de vervoerder niet. Kies de vervoerder, of zet de status met de hand.',
  geweigerd: '17TRACK kan dit nummer niet volgen. Controleer het nummer, of zet de status met de hand.',
  sleutel: '17TRACK weigert de sleutel. Kijk bij Beheer > Koppelingen > Track & trace.',
  limiet: 'Het tegoed van 17TRACK is op. Zet de status met de hand, of verhoog het tegoed.',
  storing: '17TRACK is niet bereikbaar. We proberen het elk uur opnieuw.',
}

/** What can be set by hand; empty follows the carrier. */
export const MANUAL_STATUSES = [
  { value: '', label: 'Volgt de vervoerder' },
  { value: 'besteld', label: 'Nog niet verstuurd' },
  { value: 'onderweg', label: 'Onderweg' },
  { value: 'bezorgd', label: 'Aangekomen' },
]

export function parcelStatus(parcel: Parcel): string {
  const status = parcel.manual_status ?? parcel.status
  if (status !== '') return STATUS_LABELS[status] ?? status
  return parcel.followed ? 'Nog geen nieuws van de vervoerder' : 'Wordt nog niet gevolgd'
}

/** What is wrong with a parcel, or '' when nothing is; who sets the status by hand knows already. */
export function parcelProblem(parcel: Parcel): string {
  return parcel.manual_status === null && parcel.error !== '' ? (ERROR_TEXTS[parcel.error] ?? 'Dit pakket kan niet automatisch worden gevolgd.') : ''
}

export interface ParcelInput {
  link: string
  number: string
  carrier: string
  status: string | null
  expected_on: string | null
}

const orderPath = (id: string): string => `/api/purchasing/orders/${encodeURIComponent(id)}`

/** Adds a parcel (`parcelId` null) or changes one; the answer is the whole order. */
export function saveParcel(orderId: string, parcelId: string | null, input: ParcelInput, client: ApiClient = api): Promise<Order> {
  const path = `${orderPath(orderId)}/parcels${parcelId === null ? '' : `/${encodeURIComponent(parcelId)}`}`
  return client.request(path, { method: parcelId === null ? 'POST' : 'PUT', body: input, schema: orderSchema })
}

export function removeParcel(orderId: string, parcelId: string, client: ApiClient = api): Promise<Order> {
  return client.request(`${orderPath(orderId)}/parcels/${encodeURIComponent(parcelId)}`, { method: 'DELETE', schema: orderSchema })
}

/** Makes a new link for the supplier; the one before stops working. */
export function renewSupplierLink(orderId: string, client: ApiClient = api): Promise<Order> {
  return client.request(`${orderPath(orderId)}/supplier-link`, { method: 'POST', schema: orderSchema })
}

export function withdrawSupplierLink(orderId: string, client: ApiClient = api): Promise<Order> {
  return client.request(`${orderPath(orderId)}/supplier-link`, { method: 'DELETE', schema: orderSchema })
}

const keySchema = z.object({ key_set: z.boolean() })

/** Whether a key of 17TRACK is stored; the key itself never comes back. */
export async function fetchTrackKey(client: ApiClient = api): Promise<boolean> {
  return (await client.request('/api/admin/seventeen-track', { schema: keySchema })).key_set
}

/** Stores the key; empty removes it. */
export async function saveTrackKey(key: string, client: ApiClient = api): Promise<boolean> {
  return (await client.request('/api/admin/seventeen-track', { method: 'PUT', body: { key }, schema: keySchema })).key_set
}

export function testTrackKey(client: ApiClient = api): Promise<{ total: number; left: number }> {
  return client.request('/api/admin/seventeen-track/test', { method: 'POST', schema: z.object({ total: z.int(), left: z.int() }) })
}

export const trackKeyPreload = preloaded(() => fetchTrackKey())
