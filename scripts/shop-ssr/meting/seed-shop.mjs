const BASE='http://localhost:3300/app/api';let cookie='';
async function call(m,p,b){const r=await fetch(BASE+p,{method:m,headers:{'content-type':'application/json',cookie,'sec-fetch-site':'same-origin'},body:b?JSON.stringify(b):undefined});const sc=r.headers.getSetCookie?.()||[];if(sc.length)cookie=sc.map(c=>c.split(';')[0]).join('; ');const t=await r.text();return {status:r.status,body:t.slice(0,200),json:(()=>{try{return JSON.parse(t)}catch{return null}})()}}
console.log((await call('POST','/auth/login',{username:'beheer',password:process.env.SEED_PASSWORD})).status);
console.log((await call('PUT','/admin/settings',{storefront:true,shopClarity:{enabled:false}})).status);
const list=await call('GET','/stock');const items=list.json?.items||list.json||[];const catId='22222222-2222-4222-8222-222222222222';
const cats=['Druppelaars & toebehoren','Complete verdelers & kleppenputten','Beregeningscomputers & regensensors'];
let n=0;
for(let i=0;i<60;i++){const cat=cats[i%3];const r=await call('POST','/stock/items',{code:`PX-${i}`,name:`Testartikel ${i} voor ${cat.split(' ')[0]}`,onHand:i%7===0?0:20,salePrice:2.5+i*1.37,unit:'st',shopCategory:cat,categoryId:catId});if(r.status<300)n++;else if(i<3)console.log(r.status,r.body)}
console.log('items',n);
