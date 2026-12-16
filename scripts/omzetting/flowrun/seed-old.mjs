// Seed the old app: first admin, test environment under the main tenant, test data. Writes $FLOWRUN_WORK/seed.json.
import fs from 'fs';
import { OLD_BASE as B, WORK } from './lib/env.mjs';
import { one, close } from './lib/db.mjs';
let cookie='';
async function call(method,path,body){
  const r=await fetch(B+path,{method,headers:{'content-type':'application/json','sec-fetch-site':'same-origin',origin:new URL(B).origin,cookie},body:body?JSON.stringify(body):undefined,redirect:'manual'});
  const sc=r.headers.getSetCookie?.()||[]; for(const c of sc){const kv=c.split(';')[0]; const n=kv.split('=')[0]; cookie=cookie.split('; ').filter(x=>x&&!x.startsWith(n+'=')).concat(kv).join('; ');}
  const t=await r.text(); let j; try{j=JSON.parse(t)}catch{j=t.slice(0,200)}
  return {status:r.status,body:j};
}
console.log(await call('POST','/api/setup',{code:'setup123',username:'beheer',displayName:'Beheer',password:'Tuin-Plan-2026!'}));
console.log((await call('POST','/api/auth/login',{username:'beheer',password:'Tuin-Plan-2026!'})).status);
const t=await call('GET','/api/platform/tenants'); console.log(JSON.stringify(t.body).slice(0,400));
const main=(t.body.items||t.body)[0];
const env=await call('POST',`/api/platform/tenants/${main.id}/environments`,{name:'Pariteit',slug:'par'}); console.log(env.status, JSON.stringify(env.body).slice(0,300));
const envId=env.body.id||env.body.tenant?.id;
const seed=await call('POST',`/api/platform/tenants/${envId}/testdata`,{shareBase:B+'/'}); console.log(seed.status, JSON.stringify(seed.body).slice(0,3000));
fs.writeFileSync(`${WORK}/seed.json`,JSON.stringify({envId,main:main.id,slug:env.body.tenant?.slug,...seed.body},null,1));
// The takeover commands take the oldest live root tenant: make the seeded test environment that tenant.
await one("update aquatech.tenants set environment='live', parent_id=null, created_at='2000-01-01' where id=$1", [envId]);
await close();
