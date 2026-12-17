const http=require('http');
http.createServer((req,res)=>{const toNew=new RegExp(process.env.NEW_PATTERN || '^/test/(groep|categorie|zoeken)/').test(req.url);const port=toNew?8000:3300;
const p=http.request({host:'127.0.0.1',port,path:req.url,method:req.method,headers:{...req.headers,host:'localhost:8080'}},r=>{res.writeHead(r.statusCode,r.headers);r.pipe(res)});p.on('error',e=>{res.statusCode=502;res.end(String(e))});req.pipe(p)}).listen(Number(process.env.PROXY_PORT || 8080), '127.0.0.1');
