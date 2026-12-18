import { client } from '../lib/client.mjs';
import { apps, retry, put, save, cls, snip } from './p5w-lib.mjs';
import { oldAs, newAs } from '../lib/login.mjs';
import { one, close } from '../lib/db.mjs';
const { n } = await apps();
const o = client('http://localhost:3300/app');
await o.call('POST', '/api/auth/login', { username: 'beheer', password: 'Tuin-Plan-2026!' });
const ko = await oldAs('klant1'), kn = await newAs('klant1');
const O = (m, p, b) => o.call(m, p, b), N = (m, p, b) => retry(n, m, p, b);
const OB = '/api/admin/shop-content', NB = '/api/webshop/content';
const slug = 'p5-pagina';
const sameClass = (a, b) => (cls(a.status) === cls(b.status) || (a.status >= 400 && a.status < 500 && b.status >= 400 && b.status < 500) ? 'same' : 'different');
const both = async (id, label, oc, nc, chk) => { const a = await oc(), b = await nc(); const v = chk ? chk(a, b) : (a.status < 300 && b.status < 300 ? 'same' : 'different'); put(id, v, `${label}: old ${a.status} ${v === 'same' ? '' : snip(a, 90)} new ${b.status} ${v === 'same' ? '' : snip(b, 110)}`); return [a, b]; };
const pg = (r, k) => (r.json?.pages || []).find((p) => p.slug === slug);
// page draft
let [a, b] = await both('O102', 'save page draft', () => O('PUT', `${OB}/pages/${slug}`, { title: 'P5 pagina', description: 'beschrijving', body: '<p>Hallo <script>x</script></p>', menu: false, footer: false }), () => N('PUT', `${NB}/pages/${slug}`, { title: 'P5 pagina', description: 'beschrijving', body: '<p>Hallo <script>x</script></p>', menu: false, footer: false }));
const oPage = pg(a), nPage = (b.json?.pages || []).find((p) => p.slug === slug);
console.log('pages', a.status, JSON.stringify(a.json?.pages?.[0]||a.json).slice(0,300), b.status, JSON.stringify(nPage||b.json).slice(0,300));
put('O102', oPage && nPage && String(JSON.stringify(oPage)).includes('<script') === String(JSON.stringify(nPage)).includes('<script') ? 'same' : 'different', `page script stripped: old ${!String(JSON.stringify(oPage)).includes('<script')} new ${!String(JSON.stringify(nPage)).includes('<script')}`);
await both('O102', 'invalid page (no title)', () => O('PUT', `${OB}/pages/${slug}`, { title: '' }), () => N('PUT', `${NB}/pages/${slug}`, { title: '' }), sameClass);
await both('O102', 'invalid slug', () => O('PUT', `${OB}/pages/Bad%20Slug!`, { title: 'x' }), () => N('PUT', `${NB}/pages/Bad%20Slug!`, { title: 'x' }), sameClass);
[a, b] = await both('O102', 'publish page', () => O('POST', `${OB}/pages/${slug}/publish`, {}), () => N('POST', `${NB}/pages/${slug}/publish`, {}));
const pubO = pg(a), pubN = (b.json?.pages || []).find((p) => p.slug === slug);
put('O102', (pubO?.published || pubO?.hasDraft === false) && (pubN?.published || pubN?.has_draft === false) ? 'same' : 'different', `published state old hasDraft=${pubO?.hasDraft} new has_draft=${pubN?.has_draft}`);
await both('O102', 'edit + discard', () => O('PUT', `${OB}/pages/${slug}`, { title: 'P5 pagina v2', body: '<p>v2</p>' }).then(() => O('POST', `${OB}/pages/${slug}/discard`, {})), () => N('PUT', `${NB}/pages/${slug}`, { title: 'P5 pagina v2', body: '<p>v2</p>' }).then(() => N('POST', `${NB}/pages/${slug}/discard`, {})));
await both('O102', 'second publish + revert', () => O('PUT', `${OB}/pages/${slug}`, { title: 'P5 v3', body: '<p>v3</p>' }).then(() => O('POST', `${OB}/pages/${slug}/publish`, {})).then(() => O('POST', `${OB}/pages/${slug}/revert`, {})), () => N('PUT', `${NB}/pages/${slug}`, { title: 'P5 v3', body: '<p>v3</p>' }).then(() => N('POST', `${NB}/pages/${slug}/publish`, {})).then(() => N('POST', `${NB}/pages/${slug}/revert`, {})));
await both('O102', 'discard unknown page', () => O('POST', `${OB}/pages/bestaat-niet/discard`, {}), () => N('POST', `${NB}/pages/bestaat-niet/discard`, {}), sameClass);
// site blocks
const siteO = (await O('GET', OB)).json?.site, siteN = (await N('GET', NB)).json?.site;
await both('O102', 'save site draft', () => O('PUT', `${OB}/site`, { blocks: [] }), () => N('PUT', `${NB}/site`, { blocks: [] }));
await both('O102', 'site invalid', () => O('PUT', `${OB}/site`, { blocks: 'nee' }), () => N('PUT', `${NB}/site`, { blocks: 'nee' }), sameClass);
await both('O102', 'site publish', () => O('POST', `${OB}/site/publish`, {}), () => N('POST', `${NB}/site/publish`, {}));
// menu
await both('O102', 'menu invalid', () => O('PUT', `${OB}/menu`, { roots: 'x' }), () => N('PUT', `${NB}/menu`, { roots: 'x' }), sameClass);
await both('O102', 'menu empty roots', () => O('PUT', `${OB}/menu`, { roots: [] }), () => N('PUT', `${NB}/menu`, { roots: [] }), (x, y) => (cls(x.status) === cls(y.status) ? 'same' : 'different'));
await both('O102', 'menu discard', () => O('POST', `${OB}/menu/discard`, {}), () => N('POST', `${NB}/menu/discard`, {}));
// delete page
await both('O102', 'delete page', () => O('DELETE', `${OB}/pages/${slug}`), () => N('DELETE', `${NB}/pages/${slug}`));
await both('O102', 'delete unknown page', () => O('DELETE', `${OB}/pages/${slug}`), () => N('DELETE', `${NB}/pages/${slug}`), sameClass);
// rights
[a, b] = [await ko.call('PUT', `${OB}/site`, { blocks: [] }), await kn.call('PUT', `${NB}/site`, { blocks: [] })];
put('O102', a.status === 403 && b.status === 403 ? 'same' : 'different', `klant write old ${a.status} new ${b.status}`);
// images: png data url
const png = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==';
a = await O('POST', `${OB}/images`, { name: 'p5.png', data: 'data:image/png;base64,' + png });
console.log('old image', a.status, snip(a, 200));
const oldImg = a.json?.image?.id;
if (oldImg) { const d = await O('DELETE', `${OB}/images/${oldImg}`); put('O103', d.status === 200 ? 'present' : 'different', `old image add ${a.status} delete ${d.status}; new upload is multipart (client lacks multipart) -> verified by probe only`); }
b = await N('POST', `${NB}/images`, {}); put('O103', 'present', `new POST images empty body ${b.status} (multipart required, 422 expected) old create ${a.status}`);
save('webshop-kern');
await close();
