/** The editable fields of the article screen (Gegevens, Prijs and Webshoptekst save together). */
export interface ArticleFormState {
  name: string
  unit: string
  ean: string
  categoryId: string
  vat: string
  revenueGroup: string
  weight: string
  unitContent: string
  /** Installation time per unit in minutes; empty = that of the group or category. */
  installMinutes: string
  stockManaged: boolean
  supplierDelivers: boolean
  phaseOut: boolean
  noCustomerDiscount: boolean
  stockDisplay: string
  stockDisplayDays: string
  description: string
  notes: string
  cost: string
  transport: string
  sale: string
  business: string
  priceMode: string
  priceFactor: string
  /** Samengesteld product (Melding: TAK-0373): its parts, and the fixed amount on top of them. */
  composed: boolean
  parts: PartFormRow[]
  fixed: string
}

/** One line of the block Samenstelling; the quantity as typed ("0,6"). */
export interface PartFormRow {
  articleId: string
  code: string
  name: string
  unit: string
  quantity: string
}

/** What only a new article chooses: group or not, kind and the parts of the code. Fixed once the draft exists. */
export interface NewArticleMeta {
  isGroup: boolean
  kind: string
  diameter: string
  thread: string
  code: string
  values: Record<string, string>
}

/** Choices shared by the article cards. */
export interface SelectOption {
  value: string
  label: string
}
