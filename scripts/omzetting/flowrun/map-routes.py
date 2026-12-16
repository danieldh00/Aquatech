import json,re
import os, sys
# Maps every inventory row to its old route (from hub/ source) and new route(s); writes map.json in $FLOWRUN_WORK.
d=json.load(open(sys.argv[1] if len(sys.argv)>1 else '/mnt/project-files/omzetting/functie-inventaris-oud-nieuw.json'))
H=os.path.abspath(os.path.join(os.path.dirname(__file__),'../../..'))+'/'
WORK=os.environ.get('FLOWRUN_WORK','/tmp/flowrun')
rx=re.compile(r"app\.(get|post|put|patch|delete|use)\(\s*['\"`]([^'\"`]+)['\"`]")
nrx=re.compile(r"\b(GET|POST|PUT|PATCH|DELETE)((?:\|(?:GET|POST|PUT|PATCH|DELETE))*)\s+(/[^\s,;()]+)")
out=[]
for r in d:
  old=None
  m=re.match(r"(hub/[^:\s]+):(\d+)",r['oud_bron'])
  if m:
    try:
      lines=open(H+m[1]).read().split('\n'); ln=int(m[2])
      for k in range(ln-1,min(ln+2,len(lines))):
        mm=rx.search(lines[k])
        if mm: old=(mm[1].upper(),mm[2]);break
    except Exception as e: pass
  if not old:
    mm=re.search(r"\b(GET|POST|PUT|PATCH|DELETE|USE)\s+(/[^\s,;()]+)",r['oud_bron']+' '+r['functie'])
    if mm: old=(mm[1],mm[2])
  new=[]
  for mm in nrx.finditer(r['nieuw_bron']):
    for meth in (mm[1]+mm[2]).split('|'): new.append((meth,mm[3]))
  r['old_route']=old; r['new_routes']=new
  out.append(r)
json.dump(out,open(os.path.join(WORK,'map.json'),'w'),ensure_ascii=False,indent=0)
api=[r for r in out if r['categorie']=='API route']
print('api',len(api),'old parsed',sum(1 for r in api if r['old_route']),'new parsed',sum(1 for r in api if r['new_routes']))
print('GET both',sum(1 for r in api if r['old_route'] and r['old_route'][0]=='GET' and any(n[0]=='GET' for n in r['new_routes'])))
import collections
print(collections.Counter(r['old_route'][0] for r in api if r['old_route']))
