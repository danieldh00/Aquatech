import type { QuoteSettings } from '@/api/quotes'
import { can } from '@/session'
import { centsToInput, inputToCents, numberToInput } from '@/utils/money'

import { helperForm, helpersToSend, type HelperForm } from './installation-form'

/** The quote settings as the text in the fields, and back. */

export interface QuoteTexts { title: string; intro: string; terms: string; mail_subject: string; mail_text: string; terms_line: string }

export interface QuoteSettingsForm {
  number_prefix: string
  valid_days: string
  hourly_rate: string
  hourly_cost: string
  min_margin: string
  markup: string
  vat_rate: string
  call_out: string
  deposit_invoice: boolean
  installation: QuoteTexts
  trade: QuoteTexts
  departure_address: string
  km_rate: string
  travel_rate: string
  day_hours: string
  installers_per_van: string
  default_installers: string
  travel_in_day: boolean
  helpers: HelperForm[]
}

export function settingsForm(source: QuoteSettings): QuoteSettingsForm {
  return {
    number_prefix: source.number_prefix,
    valid_days: String(source.valid_days),
    hourly_rate: centsToInput(source.hourly_rate_cents),
    hourly_cost: centsToInput(source.hourly_cost_cents),
    min_margin: centsToInput(source.min_margin_bp),
    markup: centsToInput(source.markup_bp),
    vat_rate: String(source.vat_rate),
    call_out: centsToInput(source.call_out_cents),
    deposit_invoice: source.deposit_invoice,
    installation: { title: source.title, intro: source.intro ?? '', terms: source.terms ?? '', mail_subject: source.mail_subject ?? '', mail_text: source.mail_text ?? '', terms_line: source.terms_line ?? '' },
    trade: {
      title: source.trade_title, intro: source.trade_intro ?? '', terms: source.trade_terms ?? '',
      mail_subject: source.trade_mail_subject ?? '', mail_text: source.trade_mail_text ?? '', terms_line: source.trade_terms_line ?? '',
    },
    departure_address: source.departure_address,
    km_rate: centsToInput(source.km_rate_cents),
    travel_rate: centsToInput(source.travel_rate_cents),
    day_hours: numberToInput(source.day_hours_hundredths),
    installers_per_van: String(source.installers_per_van),
    default_installers: String(source.default_installers),
    travel_in_day: source.travel_in_day,
    helpers: (source.helpers ?? []).map(helperForm),
  }
}

/** A typed amount or percentage as whole cents or basis points; an unreadable value becomes 0. */
function amount(text: string): number {
  return inputToCents(text) ?? 0
}

/** A typed whole number; an unreadable value goes along as -1, so the server answers with its own message. */
function whole(text: string): number {
  return /^\d{1,4}$/.test(text.trim()) ? Number(text.trim()) : -1
}

/** The helpers only for whoever sees what they cost: the server keeps the stored list otherwise. */
export function settingsToSend(form: QuoteSettingsForm): QuoteSettings {
  const { installation, trade } = form
  return {
    number_prefix: form.number_prefix,
    valid_days: whole(form.valid_days),
    hourly_rate_cents: amount(form.hourly_rate),
    hourly_cost_cents: amount(form.hourly_cost),
    min_margin_bp: amount(form.min_margin),
    markup_bp: amount(form.markup),
    vat_rate: Number(form.vat_rate),
    call_out_cents: amount(form.call_out),
    deposit_invoice: form.deposit_invoice,
    title: installation.title,
    intro: installation.intro || null,
    terms: installation.terms || null,
    mail_subject: installation.mail_subject || null,
    mail_text: installation.mail_text || null,
    trade_title: trade.title,
    trade_intro: trade.intro || null,
    trade_terms: trade.terms || null,
    trade_mail_subject: trade.mail_subject || null,
    trade_mail_text: trade.mail_text || null,
    terms_line: installation.terms_line,
    trade_terms_line: trade.terms_line,
    departure_address: form.departure_address,
    km_rate_cents: inputToCents(form.km_rate) ?? null,
    travel_rate_cents: inputToCents(form.travel_rate) ?? null,
    day_hours_hundredths: amount(form.day_hours),
    installers_per_van: whole(form.installers_per_van),
    default_installers: whole(form.default_installers),
    travel_in_day: form.travel_in_day,
    ...(can('gegevens.nacalculatie') ? { helpers: helpersToSend(form.helpers) } : {}),
  }
}
