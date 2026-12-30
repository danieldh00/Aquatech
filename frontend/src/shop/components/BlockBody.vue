<script setup lang="ts">
// The content of one block of a page (ADR 0177): the blocks of the CMS pages and the sections of the start page, each drawn
// as the old storefront drew it. In the page card (`card`) or on the full width of the page. Paths in the model are
// below the shop root; the relative root is added here. The html of a text block is sanitized when it is saved in Beheer
// (BlockSanitizer), so v-html is safe here: it is the html the old page printed. In the page editor empty texts are drawn too, to type in.
import { computed } from 'vue'

import CaptchaFields from './CaptchaFields.vue'
import HomeImage from './HomeImage.vue'
import HomeRow from './HomeRow.vue'
import PlannerPromo from './PlannerPromo.vue'
import ProductCard from './ProductCard.vue'
import type { CmsBlock } from '../model'
import { useShop } from '../context'
import { useEdit } from '../edit-context'
import { productImageSrc } from '../format'

const props = defineProps<{ block: CmsBlock; position: number; card: boolean }>()
const { root } = useShop()
const edit = useEdit()

type Faq = Extract<CmsBlock, { type: 'faq' }>
type FaqItem = Faq['items'][number] & { row: number }

/** The questions of a faq block with their place in it. */
const questions = computed<FaqItem[]>(() => (props.block.type === 'faq' ? props.block.items.map((item, row) => ({ ...item, row })) : []))

/**
 * The questions grouped by topic, in the order the topics first appear; null when no question has a topic, so such a
 * block keeps its plain list. An empty topic = questions without one.
 */
const topics = computed<{ topic: string; items: FaqItem[] }[] | null>(() => {
  if (!questions.value.some((item) => item.topic)) return null
  const groups: { topic: string; items: FaqItem[] }[] = []
  for (const item of questions.value) {
    const topic = item.topic ?? ''
    const group = groups.find((candidate) => candidate.topic === topic)
    if (group) group.items.push(item)
    else groups.push({ topic, items: [item] })
  }
  return groups
})

/**
 * The address of a button or image link: a full address as it is, a path in the shop below the root.
 * @param link The link from Beheer (empty = none).
 * @returns The address, or empty text.
 */
function hrefOf(link: string): string {
  if (!link) return ''
  return /^https?:/i.test(link) ? link : `${root}${link}`
}

/**
 * The html of a text block with uploaded pictures (media:<id>) pointing at the shop's media address.
 * @param html The sanitized html of the block.
 * @returns The html with the picture addresses filled in.
 */
function textOf(html: string): string {
  return html.replace(/<img src="media:([0-9a-f-]{36})"/g, (_match, id: string) => `<img loading="lazy" src="${root}media/${id}"`)
}

/**
 * The marks to type an answer on the page: only for an answer of one line, so no line break is ever lost.
 * @param item The question.
 * @returns The attributes, empty in the shop.
 */
function answerMarks(item: FaqItem): Record<string, string> {
  return item.paragraphs.length === 1 && item.paragraphs[0]?.length === 1 ? edit.text(`items.${String(item.row)}.answer`, 'Antwoord') : {}
}
</script>

<template>
  <div v-if="block.type === 'text'" class="cms-text" v-bind="edit.rich('html')" v-html="textOf(block.html)"></div>
  <figure v-else-if="block.type === 'image'" class="cms-image"><a v-if="hrefOf(block.link)" :href="hrefOf(block.link)"><img loading="lazy" :src="block.src ? `${root}${block.src}` : ''" :alt="block.alt" v-bind="edit.picture('image')"></a><img v-else loading="lazy" :src="block.src ? `${root}${block.src}` : ''" :alt="block.alt" v-bind="edit.picture('image')"><figcaption v-if="block.caption || edit.on" v-bind="edit.text('caption', 'Bijschrift')">{{ block.caption }}</figcaption></figure>
  <section v-else-if="block.type === 'products'" :class="card ? 'cms-products' : 'wrap'"><h2 v-if="block.title || edit.on" :class="card ? undefined : 'centered'" v-bind="edit.text('title', 'Kop')">{{ block.title }}</h2><div class="product-grid"><ProductCard v-for="product in block.cards" :key="product.code" :product="product" /></div></section>
  <section v-else-if="block.type === 'faq'" class="cms-faq"><h2 v-if="block.title || edit.on" v-bind="edit.text('title', 'Kop')">{{ block.title }}</h2>
    <template v-if="topics">
      <nav class="faq-topics" aria-label="Onderwerpen"><a v-for="(group, groupRow) in topics" :key="group.topic" :href="`#faq-${position}-${groupRow}`">{{ group.topic || 'Overig' }}</a></nav>
      <div v-for="(group, groupRow) in topics" :id="`faq-${position}-${groupRow}`" :key="group.topic" class="faq-group"><h3>{{ group.topic || 'Overig' }}</h3><details v-for="item in group.items" :key="item.row"><summary v-bind="edit.text(`items.${item.row}.question`, 'Vraag')">{{ item.question }}</summary><p v-for="(lines, part) in item.paragraphs" :key="part" v-bind="answerMarks(item)"><template v-for="(line, lineRow) in lines" :key="lineRow"><br v-if="lineRow">{{ line }}</template></p></details></div>
    </template>
    <details v-for="item in (topics ? [] : questions)" :key="item.row"><summary v-bind="edit.text(`items.${item.row}.question`, 'Vraag')">{{ item.question }}</summary><p v-for="(lines, part) in item.paragraphs" :key="part" v-bind="answerMarks(item)"><template v-for="(line, row) in lines" :key="row"><br v-if="row">{{ line }}</template></p></details></section>
  <aside v-else-if="block.type === 'cta'" class="cms-cta"><h2 v-if="block.title || edit.on" v-bind="edit.text('title', 'Kop')">{{ block.title }}</h2><p v-if="block.text || edit.on" v-bind="edit.text('text', 'Tekst')">{{ block.text }}</p><a v-if="hrefOf(block.link) && block.button" class="button" :href="hrefOf(block.link)" v-bind="edit.text('button', 'Knop')">{{ block.button }}</a></aside>
  <section v-else-if="block.type === 'split'" :class="`cms-split foto-${block.side}${card ? '' : ' wrap'}`"><div class="cms-split-text"><h2 v-if="block.title || edit.on" v-bind="edit.text('title', 'Kop')">{{ block.title }}</h2><p v-if="block.text || edit.on" v-bind="edit.text('text', 'Tekst')">{{ block.text }}</p><a v-if="hrefOf(block.link) && block.button" class="button" :href="hrefOf(block.link)" v-bind="edit.text('button', 'Knop')">{{ block.button }}</a></div><HomeImage v-if="block.image" :image="block.image" lazy sizes="(max-width: 800px) 100vw, 50vw" v-bind="edit.picture('image')" /><span v-else-if="edit.on" class="edit-no-picture" v-bind="edit.picture('image')">Kies een afbeelding</span></section>
  <section v-else-if="block.type === 'columns'" :class="`cms-columns${card ? '' : ' wrap'}`"><div v-for="(item, index) in block.items" :key="index"><h3 v-if="item.title || edit.on" v-bind="edit.text(`items.${index}.title`, 'Kop')">{{ item.title }}</h3><p v-if="item.text || edit.on" v-bind="edit.text(`items.${index}.text`, 'Tekst')">{{ item.text }}</p></div></section>
  <div v-else-if="block.type === 'space'" :class="`cms-space size-${block.size}`" aria-hidden="true"></div>
  <section v-else-if="block.type === 'hero'" class="home-hero"><HomeImage v-if="block.image" :image="block.image" :width="block.defaultImage ? 1440 : undefined" :height="block.defaultImage ? 419 : undefined" :fetchpriority="block.defaultImage ? 'high' : undefined" v-bind="edit.picture('image')" /><div v-if="block.title || block.text || block.button || edit.on" class="home-hero-text"><component :is="block.main ? 'h1' : 'h2'" v-if="block.title || edit.on" v-bind="edit.text('title', 'Kop')">{{ block.title }}</component><p v-if="block.text || edit.on" v-bind="edit.text('text', 'Tekst')">{{ block.text }}</p><a v-if="block.button && hrefOf(block.href)" class="button" :href="hrefOf(block.href)" v-bind="edit.text('button', 'Knop')">{{ block.button }}</a></div></section>
  <section v-else-if="block.type === 'assortment'" class="assortment"><div class="wrap assortment-inner"><div v-if="block.title || block.text || edit.on" class="assortment-title"><h2 v-if="block.title || edit.on" v-bind="edit.text('title', 'Kop')">{{ block.title }}</h2><p v-if="block.text || edit.on" v-bind="edit.text('text', 'Tekst')">{{ block.text }}</p></div><div class="assortment-strip"><a v-for="tile in block.tiles" :key="tile.slug" class="assortment-tile" :href="`${root}groep/${tile.slug}/`"><span class="product-image"><img v-if="tile.image" :src="productImageSrc(root, tile.image, 'miniatuur')" alt="" width="480" height="480" loading="lazy"><span v-else class="no-image" aria-hidden="true"></span></span><span>{{ tile.name }}</span></a></div></div></section>
  <PlannerPromo v-else-if="block.type === 'planner'" />
  <section v-else-if="block.type === 'popular' && block.mode === 'tabs'" class="wrap home-tabs"><input id="tab-best" type="radio" name="home-tab" checked><input id="tab-popular" type="radio" name="home-tab"><div class="tab-labels"><label for="tab-best">Meest verkocht</label><label for="tab-popular">Populaire producten</label></div><div class="tab-panel panel-best"><div class="product-grid"><ProductCard v-for="product in block.best" :key="product.code" :product="product" /></div></div><div class="tab-panel panel-popular"><div class="product-grid"><ProductCard v-for="product in block.featured" :key="product.code" :product="product" /></div></div></section>
  <section v-else-if="block.type === 'popular'" class="wrap"><h2 class="centered">Populaire producten</h2><div class="product-grid"><ProductCard v-for="product in block.featured" :key="product.code" :product="product" /></div></section>
  <section v-else-if="block.type === 'banners'" class="home-banners"><component :is="item.href ? 'a' : 'div'" v-for="(item, index) in block.items" :key="index" class="home-banner" :href="item.href ? hrefOf(item.href) : undefined"><HomeImage v-if="item.image" :image="item.image" lazy sizes="(max-width: 800px) 100vw, 50vw" /><span class="home-banner-text" v-bind="edit.picture(`items.${index}.image`)"><strong v-if="item.title || edit.on" v-bind="edit.text(`items.${index}.title`, 'Kop')">{{ item.title }}</strong><span v-if="item.button || edit.on" class="button" v-bind="edit.text(`items.${index}.button`, 'Knop')">{{ item.button }}</span></span></component></section>
  <section v-else-if="block.type === 'product-columns'" class="wrap"><div class="group-columns"><div v-for="(column, index) in block.items" :key="index"><h2><a v-if="column.group" :href="`${root}groep/${column.group}/`" v-bind="edit.text(`items.${index}.title`, 'Kop')">{{ column.title }}</a><span v-else-if="edit.on" v-bind="edit.text(`items.${index}.title`, 'Kop')">{{ column.title }}</span><template v-else>{{ column.title }}</template></h2><template v-if="column.rows.length"><HomeRow v-for="row in column.rows" :key="row.code" :product="row" /></template><p v-else class="muted">Binnenkort meer producten.</p></div></div></section>
  <section v-else-if="block.type === 'benefits'" class="benefits"><div class="wrap benefits-inner"><div v-for="(item, index) in block.items" :key="index" class="benefit"><img v-if="item.image" :src="`${root}${item.image}`" alt="" width="50" height="50" loading="lazy" v-bind="edit.picture(`items.${index}.image`)"><div><strong v-bind="edit.text(`items.${index}.title`, 'Kop')">{{ item.title }}</strong><span v-bind="edit.text(`items.${index}.text`, 'Tekst')">{{ item.text }}</span></div></div></div></section>
  <section v-else-if="block.type === 'brands'" class="wrap"><h2 v-if="block.title || edit.on" class="centered" v-bind="edit.text('title', 'Kop')">{{ block.title }}</h2><div class="brands"><img v-for="(item, index) in block.items" :key="index" :src="`${root}${item.image}`" :alt="item.name" height="70" loading="lazy" v-bind="edit.picture(`items.${index}.image`)"></div></section>
  <section v-else-if="block.type === 'quote'" class="home-quote"><div class="home-quote-card"><h2 v-bind="edit.text('text', 'Citaat')">{{ block.head }}<template v-if="block.last">{{ ' ' }}<em>{{ block.last }}</em></template></h2><ul class="home-quote-points"><li><b>Topmerken</b><span>Alleen merken die hun waarde bewezen hebben.</span></li><li><b>Jaren bruikbaar</b><span>Producten die langer meegaan, dus minder vervangen.</span></li><li><b>Advies van de specialist</b><span>We helpen je kiezen wat bij je project past.</span></li></ul></div></section>
  <section v-else-if="block.type === 'business'" :class="`business${block.form ? ' with-form' : ''}`"><HomeImage v-if="block.image" :image="block.image" lazy /><div class="business-text" v-bind="edit.picture('image')"><h2 v-bind="edit.text('title', 'Kop')">{{ block.title }}</h2><p v-if="block.text || edit.on" v-bind="edit.text('text', 'Tekst')">{{ block.text }}</p><a v-if="block.button && !block.form" class="button" :href="hrefOf(block.href)" v-bind="edit.text('button', 'Knop')">{{ block.button }}</a></div>
    <template v-if="block.form"><div v-if="block.form.sent === 'ja'" id="zakelijk" class="business-form"><p class="business-sent">Bedankt voor je aanvraag. We nemen zo snel mogelijk contact met je op.</p></div>
    <form v-else id="zakelijk" class="business-form" method="post" :action="`${root}zakelijk-aanvraag/`">
<p v-if="block.form.sent === 'fout'" class="error" role="alert">Versturen is niet gelukt. Controleer je gegevens en probeer het opnieuw, of bel ons.</p>
<label>Bedrijfsnaam*<input name="company" required maxlength="120" autocomplete="organization"></label>
<label>E-mail*<input type="email" name="email" required maxlength="120" autocomplete="email"></label>
<label>Telefoonnummer*<input type="tel" name="phone" required maxlength="30" autocomplete="tel"></label>
<label>Bericht (optioneel)<textarea name="message" rows="4" maxlength="1000"></textarea></label>
<label class="trap" aria-hidden="true">Website<input name="website" tabindex="-1" autocomplete="off"></label>
<CaptchaFields action="business_request" />
<button class="button" type="submit">Verstuur</button>
</form></template></section>
  <div v-else class="edit-empty">{{ block.note || 'Dit blok is nog leeg. Vul het bij Instellingen.' }}</div>
</template>
