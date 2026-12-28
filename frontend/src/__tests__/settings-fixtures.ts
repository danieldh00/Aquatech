import type { DocumentLayout, ModulesOverview, SettingsMap, ThemeOverview } from '@/api/settings'

/** Answers of the four Beheer screens, as the API gives them. */

export const settingsMap: SettingsMap = {
  appPublicUrl: { type: 'url', value: 'https://hub.example.nl/app/', default: '', set: true, hint: null, min: null, max: null, options: [] },
  debugMode: { type: 'bool', value: false, default: false, set: false, hint: null, min: null, max: null, options: [] },
  auditRetentionDays: { type: 'int', value: 365, default: 365, set: false, hint: null, min: 30, max: 3650, options: [] },
  mollieApiKey: { type: 'secret', value: null, default: null, set: true, hint: '…wxyz', min: null, max: null, options: [] },
  shopPublicUrl: { type: 'url', value: '', default: '', set: false, hint: null, min: null, max: null, options: [] },
  mailSender: { type: 'text', value: 'info@voorbeeld.nl', default: '', set: true, hint: null, min: null, max: null, options: [] },
  anthropicApiKey: { type: 'secret', value: null, default: null, set: true, hint: '…abcd', min: null, max: null, options: [] },
  aiModel: {
    type: 'choice',
    value: 'claude-opus-5-6',
    default: 'claude-opus-5-6',
    set: false,
    hint: null,
    min: null,
    max: null,
    options: [
      { value: 'claude-opus-5-6', label: 'Opus' },
      { value: 'claude-sonnet-5-6', label: 'Sonnet' },
    ],
  },
}

export const modulesOverview: ModulesOverview = {
  data: [
    { key: 'facturen', label: 'Facturen', summary: 'Facturen en debiteuren.', category: 'verkoop', part_of: null, needs: null, default: true, enabled: true, on: true },
    { key: 'betalingsherinneringen', label: 'Betalingsherinneringen', summary: '', category: null, part_of: 'facturen', needs: null, default: false, enabled: false, on: false },
    { key: 'visma', label: 'Visma eAccounting', summary: 'Naar de boekhouding.', category: 'koppelingen', part_of: null, needs: 'facturen', default: true, enabled: true, on: true },
  ],
  categories: [
    { key: 'verkoop', label: 'Verkoop' },
    { key: 'koppelingen', label: 'Koppelingen' },
  ],
}

export const themeOverview: ThemeOverview = {
  data: { navy: '#172f5e', green: '#137a41', teal: '#2cb0c0' },
  defaults: { navy: '#172f5e', green: '#137a41', teal: '#2cb0c0' },
  minimum_contrast: { navy: 4.5, green: 4.5, teal: 0 },
}

export const documentLayout: DocumentLayout = {
  logoMode: 'default',
  logo: '',
  logoPosition: 'left',
  logoHeight: 40,
  headerStyle: 'band',
  headerColor: '',
  accentColor: '',
  font: 'sans',
  showCompanyInHeader: true,
  footerCompanyInfo: true,
  footerText: '',
  pageNumbers: true,
  companyName: 'Voorbeeld Handel',
  companyWebsite: '',
  companyEmail: '',
  companyPhone: '',
  companyAddress: '',
  companyIban: '',
}
