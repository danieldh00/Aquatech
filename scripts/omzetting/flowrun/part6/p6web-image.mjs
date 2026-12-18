// Part 6 webshop: image upload. Shop content image (old JSON base64, new multipart) and article image (old JSON, new multipart),
// then the public shop serves them (shop media route). Bad file types refused.
import fs from 'fs';
import { oldMain, new8010, db, shopClient, OLD, NEWSHOP, NEWAPI } from './p6web-lib.mjs';
import { png } from './p6web-png.mjs';
const dbs = { old: await db('old'), new: await db('new') };
const old = await oldMain(); const n = await new8010();
const out = { old: {}, new: {} };
const image = png(64, 48);
const multipart = async (path, name, bytes, mime, filename) => {
  const form = new FormData(); form.append(name, new Blob([bytes], { type: mime }), filename);
  const jar = [...n.jar].map(([k, v]) => `${k}=${v}`).join('; ');
  const response = await fetch(NEWAPI + path, { method: 'POST', body: form, headers: { cookie: jar, origin: 'http://localhost:5173', referer: 'http://localhost:5173/', 'sec-fetch-site': 'same-origin', accept: 'application/json', 'x-xsrf-token': decodeURIComponent(n.jar.get('XSRF-TOKEN') || '') } });
  return { status: response.status, text: (await response.text()).slice(0, 300) };
};
// CMS image
let r = await old.call('POST', '/api/admin/shop-content/images', { name: 'p6web.png', data: image.toString('base64') });
out.old.cms = [r.status, r.status >= 300 ? r.buf.toString().slice(0, 200) : JSON.stringify(r.json.image).slice(0, 150)];
out.new.cms = await multipart('/api/webshop/content/images', 'image', image, 'image/png', 'p6web.png');
const bad = Buffer.from('not an image <script>alert(1)</script>');
r = await old.call('POST', '/api/admin/shop-content/images', { name: 'p6web.png', data: bad.toString('base64') }); out.old.cmsBad = [r.status, r.buf.toString().slice(0, 120)];
out.new.cmsBad = await multipart('/api/webshop/content/images', 'image', bad, 'image/png', 'p6web.png');
const svg = Buffer.from('<svg xmlns="http://www.w3.org/2000/svg"><script>1</script></svg>');
r = await old.call('POST', '/api/admin/shop-content/images', { name: 'x.svg', data: svg.toString('base64') }); out.old.cmsSvg = [r.status, r.buf.toString().slice(0, 100)];
out.new.cmsSvg = await multipart('/api/webshop/content/images', 'image', svg, 'image/svg+xml', 'x.svg');
// article image
const oid = await dbs.old.one("select id from aquatech.stock_items where code='CAB-7'"); const nid = await dbs.new.one("select id from hub.articles where code='CAB-7'");
r = await old.call('PUT', `/api/stock/items/${oid}/image`, { name: 'p6web.png', data: image.toString('base64') }); out.old.article = [r.status, r.buf.toString().slice(0, 150)];
out.new.article = await multipart(`/api/articles/${nid}/image`, 'image', image, 'image/png', 'p6web.png');
r = await old.call('PUT', `/api/stock/items/${oid}/image`, { name: 'p6web.png', data: bad.toString('base64') }); out.old.articleBad = [r.status, r.buf.toString().slice(0, 100)];
out.new.articleBad = await multipart(`/api/articles/${nid}/image`, 'image', bad, 'image/png', 'p6web.png');
// served by the shop
const s1 = shopClient(OLD), s2 = shopClient(NEWSHOP);
const oimg = await s1.raw(`/artikelfoto/${oid}/`, 'GET'); const nimg = await s2.raw(`/artikelfoto/${nid}/`, 'GET');
out.old.served = [oimg.status, oimg.headers.get('content-type'), oimg.buf.length, oimg.buf.subarray(1, 4).toString()];
out.new.served = [nimg.status, nimg.headers.get('content-type'), nimg.buf.length, nimg.buf.subarray(1, 4).toString()];
console.log(JSON.stringify(out, null, 1));
await dbs.old.close(); await dbs.new.close();
