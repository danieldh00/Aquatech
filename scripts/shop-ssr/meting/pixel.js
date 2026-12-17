const {chromium}=require(process.env.PW);
const pages=[['cat-1','categorie/druppelslangen/'],['cat-2','categorie/druppelslangen/?pagina=2'],['cat-sort-filter','categorie/druppelslangen/?voorraad=1&sorteer=prijs-laag&min=20'],['cat-3','categorie/druppelslangen/?pagina=3'],['group','groep/beregening/'],['group-other','groep/pomp-techniek/'],['cat-empty-other','categorie/druppelslang-toebehoren/']];
(async()=>{const b=await chromium.launch();
for(const [w,h] of [[1440,900],[375,800]]){const ctx=await b.newContext({bypassCSP:true,reducedMotion:'reduce',viewport:{width:w,height:h},deviceScaleFactor:1});const pg=await ctx.newPage();
for(const [name,u] of pages){for(const [tag,prefix] of [['old',''],['new','test/']]){const r=await pg.goto('http://localhost:8080/'+prefix+u,{waitUntil:'networkidle'});await pg.screenshot({path:`/tmp/pix/${name}-${w}-${tag}.png`,fullPage:true});console.log(name,w,tag,r.status())}}
await ctx.close()}
await b.close()})();
