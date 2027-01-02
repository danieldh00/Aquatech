import { computed, inject, type ComputedRef, type InjectionKey } from 'vue'
import { usePage } from '@inertiajs/vue3'
import type { Company, Link, SharedProps } from './model'

export const MENU: Link[] = [
  { path: '/', label: 'Home' },
  { path: '/over-ons', label: 'Over ons' },
  { path: '/diensten', label: 'Diensten' },
  { path: '/projecten', label: 'Projecten' },
  { path: '/levering-producten', label: 'Levering producten' },
  { path: '/contact', label: 'Contact' },
  { path: '/offerte-aanvragen', label: 'Offerte aanvragen' },
]

/** The company for a page that is drawn outside the website: in the page builder of the Hub. */
export const COMPANY_KEY: InjectionKey<Company> = Symbol('company')

/** Phone, address, accounts and links of the footer, as filled in in the admin. */
export function useCompany(): ComputedRef<Company> {
  const given = inject(COMPANY_KEY, null)
  if (given !== null) return computed(() => given)
  const page = usePage<Pick<SharedProps, 'footer'>>()
  return computed(() => page.props.footer.company)
}
