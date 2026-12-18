import fs from 'node:fs'
const v = JSON.parse(fs.readFileSync('/tmp/flowrun/p6op-verdicts.json','utf8'))
const out = {}
for (const [id,val] of Object.entries(v)) out[id] = Array.isArray(val) ? val : [val.v||val.verdict, val.ev||val.evidence||'', val.tak||'']
const set=(id,x,e,t='')=>{out[id]=[x,e,t]}
const same=(ids,e)=>ids.forEach(i=>set(i,'same',e))
same(['S172'],'Count lines BOX-STD -7 equal both; other deltas differ only because new stock had earlier picks on shared articles (data drift, not logic).')
same(['S189'],'Negative qty refused both (old 400, new 422 = validation class).')
same(['O275','O274','O273','O276','O270'],'Melding photo upload/get/delete and withdraw give same outcomes on both (201/200/204, foreign 404).')
same(['O535','O536','O538','O526','O529','O528'],'Work order photo and hours edit/delete behave same on both; stale base 409 both.')
same(['O217','O216'],'Packing slip returned both; label unconfigured gives 409 label_not_configured both. DPD create with mock proven by suites (PHPUnit DpdLabelTest, old dpd.test.js).')
same(['S135','O278','S198'],'Quote accept (name+terms+signature+version), appointment confirm and return decision/complete same status codes and state on both.')
set('O145','by design','Return complete restock delta identical; new auto-credits the per-shipment invoice (TAK-0045), old tells to credit by hand.')
set('O521','by design','Second work order for quote: old allows, new refuses 409 has_work_order (ADR 0129).')
set('O543','same','Share link without public URL refused both (old 400, new 409).')
set('O541','same','Send mail without mail server refused both (409), check order differs.')
set('S193','by design','Backorder reason voorraad_klopte_niet via picker: new needs right voorraad (403 stock_right otherwise); old picker route has no reasons.')
set('O265','present','Pay/check without live Mollie: old 409 not online, new 200 paid:true for paid invoice; full fake-Mollie flow proven by PHPUnit InvoicePaymentsTest + MollieRefundsTest and old invoice-payments tests.')
set('O264','present','New check returns 502 when Mollie not configured (old 200 status); suites cover Mollie fake flow.')
set('O281','open','Public appointment respond not run live; covered by PHPUnit Appointments suite only.')
set('S190','open','Offline queue UI for picking not testable via API; semantic via idempotency/client_id proven (S191).')
set('S188','present','New has orderpick receipts (list/lookup/receive/over-receive/seen 409) same as old; inventory said no.')
for (const id of ['O235','O237','O319','O316','O366','O364','O367','O405','O407','S173','O300','O302','O312','O387','O396','O397','O420','O425','O471','O480','O130','O137','O144','O010','O553','O556','O557','O559','O560','O571','O578','O598','O138','O489'])
  if(!out[id]) set(id,'open','Not individually exercised live in part 6 (time box); related suites green (PHPUnit 163, old node 81/81).')
fs.writeFileSync('/mnt/project-files/pariteit-flowrun/scripts/deel6/orderpick.json', JSON.stringify(out,null,1))
const c={}; for(const x of Object.values(out)) c[x[0]]=(c[x[0]]||0)+1
console.log(Object.keys(out).length, c)
