"""Local snapshot and portal builder; Python standard library only."""
import argparse, csv, hashlib, html, json, os, re, shlex, subprocess, tempfile
from pathlib import Path
from collections import defaultdict
from datetime import datetime, timezone
import hmac
ROOT=Path(__file__).resolve().parents[1]
PRIVATE=ROOT/'.private'
DIST=ROOT/'dist'
def read(p): return json.loads(p.read_text(encoding='utf-8'))
def write(p,x):
    p.parent.mkdir(parents=True,exist_ok=True)
    tmp=p.with_suffix(p.suffix+'.tmp')
    tmp.write_text(json.dumps(x,ensure_ascii=False,indent=2),encoding='utf-8')
    os.replace(tmp,p)
def digest(x): return hashlib.sha256(json.dumps(x,sort_keys=True,ensure_ascii=False).encode()).hexdigest()
def config(): return read(ROOT/'config.local.json')
def extract():
    import base64
    c=config()
    if not(c['release_verified'] and c['bootstrap_readonly_verified'] and c.get('query_plan_verified') and c.get('timezone_verified') and c['account_id']>0 and c['first_stage_by_campaign']): raise ValueError('Validate release, bootstrap, account and stages first')
    host=c['ssh_host']
    if not re.fullmatch(r'[a-zA-Z0-9_.@-]+',host) or host.startswith('-'): raise ValueError('Invalid SSH alias')
    if not c['crm_path'].startswith('/'): raise ValueError('Absolute CRM path required')
    arg=base64.b64encode(json.dumps(c).encode()).decode()
    cmd='cd '+shlex.quote(c['crm_path'])+' && '+shlex.quote(c['php'])+' -- '+shlex.quote(arg)
    PRIVATE.mkdir(exist_ok=True)
    with tempfile.NamedTemporaryFile(dir=PRIVATE,delete=False) as f:
        name=f.name
        try:
            subprocess.run(['ssh','-o','StrictHostKeyChecking=yes','-o','BatchMode=yes',host,cmd],input=(ROOT/'scripts/extract.php').read_bytes(),stdout=f,check=True,timeout=int(c.get('ssh_timeout_seconds',1800)))
            f.close()
            load(Path(name))
            os.replace(name,PRIVATE/'snapshot.jsonl')
        finally:
            if os.path.exists(name): os.unlink(name)
def load(path):
    rows=[json.loads(l) for l in path.read_text(encoding='utf-8').splitlines() if l.strip()]
    if len(rows)<2 or rows[0]['kind']!='meta' or rows[-1]['kind']!='end': raise ValueError('Incomplete snapshot')
    end=rows[-1]
    if end['emitted']+end.get('supplemental',0)!=sum(r['kind']=='message' for r in rows) or end['contacts']!=sum(r['kind']=='facts' for r in rows) or rows[0]['events']!=end['emitted']+end['excluded']+end['unreadable']: raise ValueError('Snapshot count mismatch')
    return rows
def minimize(text):
    text=re.sub(r'[\w.+-]+@[\w.-]+\.[a-zA-Z]{2,}','[email]',text)
    return re.sub(r'(?<!\d)(?:\+?55[ -]?)?\(?\d{2}\)?[ -]?\d{4,5}[- ]?\d{4}(?!\d)','[telefone]',text)
def event_key(x):
    raw=str(x['id']); return (datetime.fromisoformat(x['at']), 1 if raw.startswith('delivery:') else 0, int(raw.split(':')[-1]))
def grouped(rows):
    msgs=defaultdict(list);facts={}
    for r in rows[1:-1]:
        if r['kind']=='message': msgs[r['phone']].append(r)
        elif r['kind']=='facts': facts[r['phone']]=r
    if set(msgs)!=set(facts): raise ValueError('Missing fact rows')
    for phone,m in msgs.items():
        seen=set();out=[]
        for x in sorted(m,key=lambda x:(x.get('source')=='campaign_delivery',event_key(x))):
            key=(x['direction'],x['provider_id'] or x['id'])
            if key not in seen:out.append(x);seen.add(key)
        out.sort(key=event_key)
        if not any(x['direction']=='in' for x in out):continue
        yield phone,out,facts[phone]
def make_batch(phone,m,f,meta):
    PRIVATE.mkdir(exist_ok=True)
    key=PRIVATE/'pseudonym.key'
    if not key.exists():
        with key.open('xb') as fh: fh.write(os.urandom(32))
    ident=hmac.new(key.read_bytes(),phone.encode(),hashlib.sha256).hexdigest()[:24]
    # Commercial evidence stays in local snapshot, not in the semantic prompt.
    # Semantic cache depends on text, source, rubric and coverage, not changing job IDs.
    names=sorted({x.get('name','').strip() for x in m if x.get('direction')=='in' and x.get('name','').strip()},key=len,reverse=True)
    messages=[]
    for x in m:
        y={k:v for k,v in x.items() if k in ('id','at','direction','text','button','type','intent','source','receipt','ad_hints','ad_confirmed','status_reply') and v not in (None,'',[],False)}
        y['id']=x['id']; y['at']=x['at']; y['direction']=x['direction']
        if 'text' in y:
            t=minimize(y['text'])
            for n in names:
                if len(n)>=4:t=re.sub(re.escape(n),'[nome]',t,flags=re.IGNORECASE)
            y['text']=t
        messages.append(y)
    rubric=ROOT/'.agents/skills/classificar-conversas/references/rubrica.md'
    batch={'id':ident,'version':3,'rubric_hash':hashlib.sha256(rubric.read_bytes()).hexdigest(),'messages':messages,'outbound_complete':meta['outbound_complete'],'ad_phrases':meta.get('ad_phrases',[])}
    batch['fingerprint']=digest(batch)
    return batch
def validate(b,a):
    if a.get('id')!=b['id'] or a.get('fingerprint')!=b['fingerprint']: raise ValueError('Stale classification')
    if a.get('natal_interest') not in ('yes','no','uncertain') or a.get('origin') not in ('confirmed','probable','unknown') or a.get('confidence') not in ('high','medium','low') or type(a.get('limbo')) is not bool or not isinstance(a.get('summary'),str):raise ValueError('Invalid classification')
    if a['origin']=='confirmed' and not any(x.get('ad_confirmed') is True for x in b['messages']):raise ValueError('Unverified advertising attribution')
    if len(a['summary'])>500:raise ValueError('Summary too long')
    m={x['id']:x for x in b['messages']}
    for i in a['intent_ids']:
        if i not in m or m[i]['direction']!='in':raise ValueError('Invalid intent ID')
    for q in a['questions']:
        i=q['question_id']
        if i not in m or m[i]['direction']!='in' or q['state'] not in ('answered','partial','wrong','no_visible_reply','uncertain'):raise ValueError('Invalid question')
        if q['state'] in ('answered','partial','wrong') and not q['answer_ids']:raise ValueError('Missing response evidence')
        for j in q['answer_ids']:
            if j not in m or m[j]['direction']!='out' or datetime.fromisoformat(m[j]['at'])<datetime.fromisoformat(m[i]['at']) or (datetime.fromisoformat(m[j]['at'])==datetime.fromisoformat(m[i]['at']) and (m[j].get('source')!=m[i].get('source') or event_key(m[j])<=event_key(m[i]))):raise ValueError('Invalid answer evidence')
    return a
def prepare():
    if not config()['model_processing_authorized']:raise ValueError('Model processing authorization not verified')
    if (PRIVATE/'packet.answers.json').exists():raise ValueError('Run accept before preparing a new snapshot')
    rows=load(PRIVATE/'snapshot.jsonl');p=PRIVATE/'pending';p.mkdir(parents=True,exist_ok=True)
    queue=[]
    for old in p.glob('*.json'):old.unlink()
    for phone,m,f in grouped(rows):
        b=make_batch(phone,m,f,rows[0]);ap=PRIVATE/'answers'/(b['id']+'.json')
        try:validate(b,read(ap));continue
        except (OSError,ValueError,KeyError,TypeError):pass
        write(p/(b['id']+'.json'),b)
        queue.append((any(x.get('button')=='btnNatal' and x['direction']=='in' for x in m),max(x['at'] for x in m if x['direction']=='in'),b['id']))
    queue.sort(reverse=True)
    write(PRIVATE/'queue.json',[x[2] for x in queue])
    print('Pending:',len(list(p.glob('*.json'))))
    status()
def pending_files():
    folder=PRIVATE/'pending'; files={p.stem:p for p in folder.glob('*.json')}
    try: order=read(PRIVATE/'queue.json')
    except OSError: order=[]
    result=[files.pop(i) for i in order if i in files]
    return result+sorted(files.values())
def status():
    p=pending_files()
    print(json.dumps({'pending':len(p),'pending_bytes':sum(x.stat().st_size for x in p),'answers':len(list((PRIVATE/'answers').glob('*.json')))},ensure_ascii=False))
def next_packet():
    """Prepare only the next bounded packet; no customer content printed to terminal."""
    c=config()
    if not c['model_processing_authorized']:raise ValueError('Model processing authorization not verified')
    if (PRIVATE/'packet.answers.json').exists():raise ValueError('Run accept before next_packet')
    cap=min(38000,max(1000,int(c.get('packet_max_bytes',20000))))
    count=max(1,min(25,int(c.get('packet_max_contacts',8))))
    chosen=[];total=0;shared=None
    for p in pending_files():
        b=read(p);a=PRIVATE/'answers'/p.name
        try:validate(b,read(a));continue
        except (OSError,ValueError,KeyError,TypeError):pass
        # Byte ceiling respects the Antigravity per-read file limit; not a token count.
        common={k:b[k] for k in ('rubric_hash','ad_phrases','outbound_complete')}
        if shared is None:
            shared=common;total=len(json.dumps(shared,ensure_ascii=False).encode('utf-8'))+512
        elif common!=shared:raise ValueError('Mixed snapshot; run prepare')
        compact={k:v for k,v in b.items() if k not in common}
        chars=len(json.dumps(compact,ensure_ascii=False,separators=(',',':')).encode('utf-8'))+2
        if not chosen and total+chars>cap:
            print(json.dumps({'oversize':p.name,'chars':chars,'instruction':'Read this one conversation in chronological chunks; retain all question IDs. Save individual answer then run accept.'}))
            return
        if chosen and (total+chars>cap or len(chosen)>=count):break
        chosen.append(compact);total+=chars
    if not chosen:print('No pending classifications');return
    packet={'version':3,'shared':shared,'contacts':chosen}
    packet['packet_id']=digest([b['fingerprint'] for b in chosen])
    path=PRIVATE/'packet.json'
    encoded=json.dumps(packet,ensure_ascii=False,separators=(',',':')).encode('utf-8')
    if len(encoded)>cap:raise ValueError('Packet exceeds byte budget')
    path.write_bytes(encoded)
    print(json.dumps({'path':str(path.relative_to(ROOT)),'packet_id':packet['packet_id'],'contacts':len(chosen),'approx_bytes':total}))
def accept():
    """Validate packet before checkpointing; accept oversize individual answers too."""
    response=PRIVATE/'packet.answers.json'
    if response.exists():
        pack=read(PRIVATE/'packet.json');r=read(response)
        if r.get('packet_id')!=pack['packet_id']:raise ValueError('Packet mismatch')
        arr=r['answers'];byid={a['id']:a for a in arr};expected={b['id']:b for b in pack['contacts']}
        if len(arr)!=len(byid) or set(byid)!=set(expected):raise ValueError('Incomplete or duplicate packet answers')
        for i,b in expected.items():
            live=read(PRIVATE/'pending'/(i+'.json'))
            validate(live,byid[i])
        for i,a in byid.items():write(PRIVATE/'answers'/(i+'.json'),a)
        response.unlink()
    for p in pending_files():
        try:validate(read(p),read(PRIVATE/'answers'/p.name))
        except (OSError,ValueError,KeyError,TypeError):continue
        p.unlink()
    status()
def request_relation(b,a,f):
    ids=set(a['intent_ids'])
    requests=[x for x in b['messages'] if x['direction']=='in' and (x['id'] in ids or x.get('button')=='btnNatal' or x.get('intent')=='btnNatal')]
    if not requests:return 'not_observed'
    last=max(datetime.fromisoformat(x['at']) for x in requests)
    before=after=unknown=False
    for i in f['items']:
        positive=bool(i.get('delivered_at') or i.get('read_at') or (i.get('provider_message_id') and (i.get('accepted_at') or i.get('sent_at')) and not i.get('failed_at')))
        if not positive:continue
        if not i.get('submitted_at'):unknown=True;continue
        t=datetime.fromisoformat(i['submitted_at'])
        if t>last:after=True
        elif t<last:before=True
        else:unknown=True
    if after:return 'after'
    if unknown:return 'uncertain'
    return 'before' if before else 'not_observed'
def technical(b):
    f=b['facts'];items=f['items']
    if any(x.get('read_at') or x.get('delivered_at') for x in items):return 'Entrega comprovada'
    if any(x.get('accepted_at') and x.get('provider_message_id') for x in items):return 'Aceite do provedor'
    if any(x.get('status')=='unknown' or x.get('outbox_status')=='submitting' or x.get('failure_category')=='provider_outcome_unknown' for x in items):return 'Envio inconclusivo'
    if any(x.get('sent_at') and x.get('provider_message_id') and not x.get('failed_at') for x in items):return 'Envio registrado'
    if any(x.get('state') in ('failed','expired') for x in f.get('intents',[])) or any(x.get('status') in ('failed','expired') for x in f['dispatches']) or any(x.get('status')=='review' for x in f['clicks']):return 'Falha / revisão'
    if any(x.get('state') in ('accepted','pending','processing') for x in f.get('intents',[])) or any(x.get('status') in ('pending','processing') for x in f['clicks']):return 'Processamento pendente'
    if any(x.get('status')=='scheduled' for x in f['dispatches']) or f.get('legacy'):return 'Agendada sem envio comprovado'
    if any(x.get('button')=='btnNatal' or x.get('intent')=='btnNatal' for x in b['messages']):return 'Clique sem envio localizado'
    return 'Sem proposta localizada'
def build():
    rows=load(PRIVATE/'snapshot.jsonl');contacts=[]
    for phone,m,f in grouped(rows):
        b=make_batch(phone,m,f,rows[0]);a=validate(b,read(PRIVATE/'answers'/(b['id']+'.json')))
        state=technical({**b,'facts':f})
        relation=request_relation(b,a,f)
        tags=[]
        if (a['natal_interest']=='yes' or any(x['direction']=='in' and (x.get('button')=='btnNatal' or x.get('intent')=='btnNatal') for x in b['messages'])) and state not in ('Entrega comprovada','Aceite do provedor','Envio registrado'):tags.append('Natal sem proposta comprovada')
        if relation=='before':tags.append('Nova solicitação após proposta')
        if relation=='uncertain':tags.append('Cronologia inconclusiva')
        if a['limbo']:tags.append('Limbo')
        if a['natal_interest']=='yes' and state in ('Entrega comprovada','Aceite do provedor','Envio registrado') and any(q['state']!='answered' for q in a['questions']):tags.append('Proposta anterior / dúvida pendente')
        if any(q['state'] in ('partial','wrong') for q in a['questions']):tags.append('Resposta inadequada')
        if any(x['direction']=='in' and (x.get('button')=='btnNatal' or x.get('intent')=='btnNatal') for x in b['messages']) and state=='Clique sem envio localizado':tags.append('Clique sem envio localizado')
        if any(q['state']!='answered' for q in a['questions']):tags.append('Perguntas pendentes')
        if a['origin'] in ('confirmed','probable'):tags.append('Tráfego pago '+('confirmado' if a['origin']=='confirmed' else 'provável'))
        if f['purchase']=='yes':tags.append('Comprador')
        if f['suppression']=='blocked':tags.append('Bloqueado')
        if not b['outbound_complete'] or not rows[0]['proposal_history_complete'] or not f.get('legacy_verified') or f['purchase']=='unknown' or f['suppression']=='unknown' or f['identity'] in ('unknown','ambiguous') or relation=='uncertain':tags.append('Revisão de cobertura')
        contacts.append({'id':b['id'],'phone':phone,'name':next((x['name'] for x in reversed(m) if x['direction']=='in' and x['name']),phone),'last':m[-1]['at'],'last_text':m[-1].get('text') or m[-1].get('button') or m[-1].get('type',''),'last_in':next(x['at'] for x in reversed(m) if x['direction']=='in'),'messages':[{k:v for k,v in x.items() if k not in ('phone','name')} for x in m],'facts':{k:v for k,v in f.items() if k not in ('phone','kind')},'proposal_relation':relation,'analysis':a,'state':state,'tags':tags})
    render(contacts,rows[0],rows[-1],'index.html')
def render(contacts,meta,end,name):
    contacts.sort(key=lambda x:(datetime.fromisoformat(x['last']),x['id']),reverse=True)
    payload=json.dumps({'contacts':contacts,'meta':meta,'coverage':end},ensure_ascii=False).replace('<','\\u003c').replace('>','\\u003e').replace('&','\\u0026')
    page=(ROOT/'portal/template.html').read_text(encoding='utf-8').replace('__DATA__',payload,1)
    DIST.mkdir(exist_ok=True);tmp=DIST/(name+'.tmp');tmp.write_text(page,encoding='utf-8');os.replace(tmp,DIST/name)
    if name=='index.html':
        with (DIST/'auditoria.csv').open('w',encoding='utf-8-sig',newline='') as f:
            w=csv.writer(f);w.writerow(['nome','telefone','ultima','situacao','tags'])
            for c in contacts:w.writerow([safe(c['name']),safe(c['phone']),c['last'],c['state'],', '.join(c['tags'])])
def safe(s):return "'"+s if s and s[0] in '=+-@\t\r\n' else s
def demo():
    m={'as_of':'2026-12-09T12:00:00Z','outbound_complete':False,'proposal_history_complete':False,'demo':True}
    render([{'id':'demo','name':'Cliente fictício','phone':'00000000000','last':'2026-12-09T11:00:00Z','last_in':'2026-12-09T11:00:00Z','state':'Clique sem envio localizado','tags':['Natal sem proposta comprovada','Limbo','Perguntas pendentes','Revisão de cobertura'],'messages':[{'id':'1','at':'2026-12-09T11:00:00Z','direction':'in','text':'Qual o valor do ensaio de Natal?','button':'btnNatal'}],'facts':{'purchase':'unknown','suppression':'unknown','identity':'unknown','clicks':[],'dispatches':[],'items':[]},'analysis':{'origin':'unknown','summary':'Exemplo fictício de orçamento pendente.','questions':[{'question_id':'1','text':'Qual o valor?','state':'no_visible_reply','answer_ids':[],'reason':'Nenhuma resposta capturada.'}],'confidence':'medium'}}],m,{},'demo.html')
if __name__=='__main__':
    p=argparse.ArgumentParser();p.add_argument('action',choices=['extract','prepare','status','next_packet','accept','build','demo']);globals()[p.parse_args().action]()
