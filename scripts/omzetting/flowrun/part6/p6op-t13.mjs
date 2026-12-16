import { as, call } from './p6op-lib.mjs'
const k = await as('klant1')
const r = await call(k.n,'POST','/api/portal/requests',{kind:'storing',urgent:false,subject:'p6op schema probe',description:'probe',address:'',phone:'',email:'',preferred:'',installation_id:null})
const b=r.json
const need=['id','number','customer_id','customer_name','kind','kind_label','urgent','subject','status','status_label','work_order_id','created_at','updated_at','description','address','phone','email','preferred','installation_id','reply','handled_by_name','photos','open']
console.log(r.status, need.filter(x=>!(x in b)).map(x=>'MISSING '+x), need.filter(x=>x in b&&b[x]===null).map(x=>'NULL '+x), JSON.stringify(b).slice(0,500))
process.exit(0)
