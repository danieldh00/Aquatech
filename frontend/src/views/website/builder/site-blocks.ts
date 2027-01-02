import type { BlockField, BlockSet } from '@/page-builder/blocks'

/**
 * The blocks a page of the website can have (ADR 0196): per kind its name, its place in the list, the fields of the settings panel and
 * what a new one starts with. The server cleans every block again with the same limits (backend/app/Domains/Website/Builder/Blocks.php);
 * WebsiteBuilderTest checks that both know the same blocks.
 */

const text = (key: string, label: string, max = 200, hint?: string): BlockField => ({
  kind: 'text',
  key,
  label,
  max,
  hint,
})
const hint = (label: string): BlockField => ({ kind: 'hint', key: '', label })
const image = (label = 'Afbeelding', note?: string): BlockField => ({
  kind: 'image',
  key: 'image',
  label,
  hint: note,
})
const TITLE = text('title', 'Kop')
const ALT = text('alt', 'Beschrijving (voor slechtzienden en zoekmachines)')
const BUTTON: BlockField[] = [
  text('button', 'Tekst op de knop', 60),
  {
    kind: 'link',
    key: 'link',
    label: 'Knop gaat naar',
    hint: 'Zonder tekst of zonder adres is er geen knop.',
  },
]
const ON_PAGE = hint(
  'Klik in de tekst op de pagina en typ. De knoppen voor koppen, lijsten en links verschijnen dan boven de pagina.',
)
const P = '<p>Typ hier je tekst.</p>'
const PHOTO = 'images/1699613971_banner.jpg'

const KINDS: BlockSet['kinds'] = {
  text: {
    label: 'Tekst',
    group: 'Basis',
    icon: 'text',
    band: true,
    fields: [ON_PAGE],
    start: { html: `<h2>Nieuwe kop</h2>${P}` },
  },
  heading: {
    label: 'Kop',
    group: 'Basis',
    icon: 'list',
    band: true,
    fields: [ON_PAGE],
    start: { title: 'Nieuwe kop', html: '' },
  },
  image: {
    label: 'Afbeelding',
    group: 'Basis',
    icon: 'image',
    band: true,
    fields: [
      image(),
      ALT,
      text('caption', 'Bijschrift (onder de afbeelding)', 300),
      { kind: 'link', key: 'link', label: 'Afbeelding gaat naar' },
    ],
    start: { image: '', alt: '', caption: '', link: '' },
  },
  split: {
    label: 'Tekst naast foto',
    group: 'Basis',
    icon: 'split',
    band: true,
    fields: [
      TITLE,
      ON_PAGE,
      ...BUTTON,
      image(),
      ALT,
      {
        kind: 'choice',
        key: 'side',
        label: 'Foto staat',
        options: [
          ['links', 'Links'],
          ['rechts', 'Rechts'],
        ],
      },
    ],
    start: {
      title: 'Kop naast een foto',
      html: P,
      button: '',
      link: '',
      image: '',
      alt: '',
      side: 'rechts',
    },
  },
  columns: {
    label: 'Kolommen',
    group: 'Basis',
    icon: 'columns',
    band: true,
    fields: [
      {
        kind: 'items',
        key: 'items',
        label: 'Kolommen',
        one: 'Kolom',
        max: 4,
        fields: [TITLE, { kind: 'area', key: 'text', label: 'Tekst', max: 1000 }],
        start: { title: 'Nieuwe kolom', text: 'Korte tekst.' },
      },
    ],
    start: {
      items: [1, 2, 3].map((number) => ({
        title: `Kolom ${String(number)}`,
        text: 'Korte tekst.',
      })),
    },
  },
  gallery: {
    label: "Foto's",
    group: 'Basis',
    icon: 'banners',
    band: true,
    fields: [
      {
        kind: 'items',
        key: 'items',
        label: "Foto's",
        one: 'Foto',
        max: 40,
        fields: [image(), ALT],
        start: { image: '', alt: '' },
      },
    ],
    start: {
      items: [
        { image: '', alt: '' },
        { image: '', alt: '' },
        { image: '', alt: '' },
      ],
    },
  },
  faq: {
    label: 'Veelgestelde vragen',
    group: 'Basis',
    icon: 'faq',
    band: true,
    fields: [
      TITLE,
      {
        kind: 'items',
        key: 'items',
        label: 'Vragen',
        one: 'Vraag',
        max: 40,
        fields: [
          text('question', 'Vraag', 300),
          { kind: 'area', key: 'answer', label: 'Antwoord', max: 3000 },
        ],
        start: { question: 'Nieuwe vraag', answer: 'Typ hier het antwoord.' },
      },
    ],
    start: {
      title: 'Veelgestelde vragen',
      items: [{ question: 'Nieuwe vraag', answer: 'Typ hier het antwoord.' }],
    },
  },
  cta: {
    label: 'Balk met knop',
    group: 'Basis',
    icon: 'button',
    fields: [TITLE, { kind: 'area', key: 'text', label: 'Tekst', max: 600 }, ...BUTTON],
    start: {
      title: 'Hulp nodig bij je project?',
      text: 'We denken graag met je mee.',
      button: 'Contact opnemen',
      link: '/contact',
    },
  },
  space: {
    label: 'Witruimte',
    group: 'Basis',
    icon: 'space',
    fields: [
      {
        kind: 'choice',
        key: 'size',
        label: 'Hoogte',
        options: [
          ['klein', 'Klein'],
          ['normaal', 'Normaal'],
          ['ruim', 'Ruim'],
        ],
      },
    ],
    start: { size: 'normaal' },
  },
  hero: {
    label: 'Grote kop met foto',
    group: 'Kop van de pagina',
    icon: 'hero',
    fields: [
      TITLE,
      ON_PAGE,
      ...BUTTON,
      image('Foto achter de tekst'),
      {
        kind: 'items',
        key: 'items',
        label: "Wisselende foto's",
        one: 'Foto',
        max: 6,
        fields: [image()],
        start: { image: '' },
      },
      hint("De foto's rechts wisselen vanzelf op de site; hier zie je de eerste."),
    ],
    start: {
      title: 'Nieuwe kop',
      html: P,
      button: 'Contact opnemen',
      link: '/contact',
      image: PHOTO,
      items: [{ image: PHOTO }],
    },
  },
  banner: {
    label: 'Paginakop',
    group: 'Kop van de pagina',
    icon: 'page',
    fields: [TITLE, image('Foto achter de kop')],
    start: { title: 'Nieuwe kop', image: PHOTO },
  },
  intro: {
    label: 'Inleiding',
    group: 'Van de site',
    icon: 'layers',
    band: true,
    fields: [ON_PAGE, ...BUTTON, image('Afbeelding onder de tekst'), ALT],
    start: { title: 'Nieuwe kop', html: P, button: '', link: '', image: '', alt: '' },
  },
  'photo-text': {
    label: 'Foto met tekstvak',
    group: 'Van de site',
    icon: 'business',
    fields: [text('subtitle', 'Kleine kop'), TITLE, ON_PAGE, ...BUTTON, image(), ALT],
    start: {
      subtitle: 'Kleine kop',
      title: 'Nieuwe kop',
      html: P,
      button: '',
      link: '',
      image: PHOTO,
      alt: '',
    },
  },
  between: {
    label: 'Tekst op foto',
    group: 'Van de site',
    icon: 'quote',
    fields: [TITLE, ON_PAGE, ...BUTTON, image('Foto achter de tekst')],
    start: {
      title: 'Nieuwe kop',
      html: P,
      button: 'Meer informatie?',
      link: '/contact',
      image: PHOTO,
    },
  },
  'photo-blocks': {
    label: "Foto's met tekst",
    group: 'Van de site',
    icon: 'grid',
    fields: [
      {
        kind: 'items',
        key: 'items',
        label: 'Blokken',
        one: 'Blok',
        max: 24,
        fields: [image(), ALT, ON_PAGE],
        start: { image: PHOTO, alt: '', html: P },
      },
    ],
    start: { items: [1, 2, 3].map(() => ({ image: PHOTO, alt: '', html: P })) },
  },
  services: {
    label: 'Diensten',
    group: 'Van de site',
    icon: 'grid',
    once: true,
    fields: [hint('Alle diensten. Je past ze aan op het tabblad Diensten.')],
    start: {},
  },
  projects: {
    label: 'Projecten',
    group: 'Van de site',
    icon: 'grid',
    once: true,
    fields: [hint('Alle projecten. Je past ze aan op het tabblad Projecten.')],
    start: {},
  },
  'project-slider': {
    label: 'Projecten (wisselend)',
    group: 'Van de site',
    icon: 'banners',
    once: true,
    fields: [TITLE, hint('Op de site schuiven de projecten vanzelf door.')],
    start: { title: 'Bekijk onze projecten!' },
  },
  reviews: {
    label: 'Reviews',
    group: 'Van de site',
    icon: 'star',
    once: true,
    fields: [
      TITLE,
      hint('Op de site schuiven de reviews vanzelf door. Je past ze aan op het tabblad Reviews.'),
    ],
    start: { title: 'Tevreden klanten' },
  },
  usps: {
    label: 'Pluspunten',
    group: 'Van de site',
    icon: 'check',
    once: true,
    fields: [hint('De vaste balk met pluspunten.')],
    start: {},
  },
  steps: {
    label: 'Stappenplan',
    group: 'Van de site',
    icon: 'list',
    once: true,
    fields: [hint('De stappen. Je past ze aan op het tabblad Stappen.')],
    start: {},
  },
  locations: {
    label: 'Locaties',
    group: 'Van de site',
    icon: 'tag',
    once: true,
    fields: [hint("Links naar alle locatiepagina's.")],
    start: {},
  },
  'contact-form': {
    label: 'Contactformulier',
    group: 'Formulieren',
    icon: 'pencil',
    once: true,
    fields: [
      text('subtitle', 'Kleine kop', 60),
      TITLE,
      image('Foto naast het formulier', 'Leeg = de vaste foto.'),
    ],
    start: {
      subtitle: 'Contact',
      title: 'Laat je gegevens achter voor een vrijblijvend advies gesprek',
      image: '',
    },
  },
  contact: {
    label: 'Contactgegevens',
    group: 'Formulieren',
    icon: 'business',
    once: true,
    fields: [ON_PAGE, hint('Google leest de openingstijden uit dit blok.')],
    start: {
      title: 'Contact',
      html: P,
      address: P,
      contact: P,
      hours: P,
      formTitle: 'Vul het contactformulier in',
    },
  },
}


/** Two blocks with a contact form on one page would fill in each other's address. */
const FORMS = ['contact', 'contact-form']

export const SITE_BLOCKS: BlockSet = {
  kinds: KINDS,
  groups: ['Basis', 'Kop van de pagina', 'Van de site', 'Formulieren'],
  backgrounds: [['', 'Geen'], ['wit', 'Wit'], ['grijs', 'Grijs'], ['groen', 'Groen'], ['blauw', 'Blauw']],
  refusal: (type, used) => (FORMS.includes(type) && used.some((other) => FORMS.includes(other)) ? 'Er staat al een formulier op de pagina' : null),
}
