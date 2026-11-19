import json,re,subprocess,html,os,sys
G=sys.argv[1];CAP=json.load(open(os.environ.get('VG_RAIZ','.')+'/guias-capitulos.json'))
def titulo(slug):
    s=open(os.environ.get('VG_RAIZ','.')+f'/guias/{slug}.html',encoding='utf-8').read()
    return html.unescape(re.search(r'<title>(.*?)</title>',s).group(1)).split(' — ')[0].strip()
def limpa(t):
    t=t.replace('→',', ').replace('"','').replace('“','').replace('”','').replace('—',', ').replace('·',', ')
    t=re.sub(r'\s*,\s*,',',',t);return re.sub(r'\s+',' ',t).strip()
def tts(txt,out):
    subprocess.run(['RHVoice-test','-p','Leticia-F123','-o',out+'.raw.wav'],input=txt.encode(),check=True)
    subprocess.run(['ffmpeg','-nostdin','-loglevel','error','-y','-i',out+'.raw.wav','-af','highpass=f=70,loudnorm=I=-16:TP=-1.5','-ar','48000','-ac','1',out],check=True);os.remove(out+'.raw.wav')
    return float(subprocess.check_output(['ffprobe','-v','error','-show_entries','format=duration','-of','csv=p=0',out]))
meta={}
for slug,g in CAP.items():
    t=titulo(slug);segs=[('abre',f'Oi! Neste guia: {t}.')]
    for c in g['capitulos']:segs.append((f"p{c['n']}",f"Passo {c['n']}: {c['titulo']}. {c['texto']}"))
    segs.append(('fecha','Pronto! Se ficar alguma dúvida, é só me chamar no Polaris.'))
    os.makedirs(f'{G}/vo/{slug}',exist_ok=True);m=[]
    for k,txt in segs:
        f=f'{G}/vo/{slug}/{k}.wav'
        d=tts(limpa(txt),f) if not os.path.exists(f) else float(subprocess.check_output(['ffprobe','-v','error','-show_entries','format=duration','-of','csv=p=0',f]))
        m.append({'k':k,'texto':txt,'dur':round(d,3)})
    meta[slug]={'titulo':t,'segs':m};print(slug,t,round(sum(x['dur'] for x in m),1),flush=True)
json.dump(meta,open(G+'/narracao.json','w'),ensure_ascii=False,indent=1)
print('total min',round(sum(x['dur'] for v in meta.values() for x in v['segs'])/60,1))
