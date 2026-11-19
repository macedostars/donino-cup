# Vídeo de um guia: cartão de cada passo + urso que fala com a narração. Uso: render.py <slug> <saida.mp4>
import json,sys,wave,subprocess,numpy as np,os
from PIL import Image
G=os.environ.get('VG_TRABALHO','/tmp/videos-guias');AQUI=os.path.dirname(os.path.abspath(__file__));K=G+'/ursos'
slug,OUT=sys.argv[1],sys.argv[2];FPS=25;W,H=1280,720
N=json.load(open(G+'/narracao.json'))[slug];ROST=json.load(open(AQUI+'/rostos.json'))['rostos_em_imagem_3x_recortada']
URSO={'primesystem':['app-biometria','app-seguranca','app-polaris-shield','paleta-1-gelo-polar','eco-monitoramento','eco-bling-erp','eco-woocommerce','eco-producao','eco-central-master','eco-whatsapp','eco-live-location','app-custo'],
      'pedraria':['app-recompensas','app-meu-plano','app-meu-desempenho'],
      'brilhante':['app-falar-com-admin','app-suporte','app-guia-completo','app-guias-passo-a-passo','app-sugerir-livro'],
      'croche':['app-meu-perfil','app-sobre-mim','app-meus-arquivos','app-minha-tarefa','app-meus-contatos','app-notificacoes','app-versiculo-do-dia','app-conectores-pessoais','app-aparencia','app-alternador-dia-noite']}
urso=next((u for u,l in URSO.items() if slug in l),'sublimacao')
# ---- sprites: 8 aberturas de boca x 3 estados de olho
img=np.array(Image.open(f'{K}/u-{urso}.png').convert('RGBA')).astype(np.float32)/255.;img[...,:3]*=img[...,3:4]
h,w=img.shape[:2];YY,XX=np.mgrid[0:h,0:w].astype(np.float32)
ss=lambda a,b,x:(lambda u:u*u*(3-2*u))(np.clip((x-a)/(b-a),0,1))
def amostra(a,X,Y):
    X=np.clip(X,0,w-1.001);Y=np.clip(Y,0,h-1.001);x0=X.astype(int);y0=Y.astype(int);fx=(X-x0)[...,None];fy=(Y-y0)[...,None]
    return a[y0,x0]*(1-fx)*(1-fy)+a[y0,x0+1]*fx*(1-fy)+a[y0+1,x0]*(1-fx)*fy+a[y0+1,x0+1]*fx*fy
bx0,by0,bx1,by1=ROST[urso]['boca'];mh=by1-by0
wx=ss(bx0-6,bx0+16,XX)*(1-ss(bx1-16,bx1+6,XX))
sy=np.where(YY<by0+2,0,np.where(YY<by1,(YY-by0-2)/(by1-by0-2),np.where(YY<by1+18,1,1-ss(by1+18,by1+60,YY))))
boca=(wx*sy).astype(np.float32)
HS=600;sc=HS/h;SW=int(w*sc)
def olhos(a,b):
    if b<=0:return a
    out=a.copy()
    for (x0,y0,x1,y1) in ROST[urso]['olhos']:
        cx,cy,rx,ry=(x0+x1)/2,(y0+y1)/2,(x1-x0)/2*1.35+4,(y1-y0)/2*1.3+4
        sl=(slice(max(0,int(cy-ry*1.6)),int(cy+ry*1.6)),slice(max(0,int(cx-rx*1.3)),int(cx+rx*1.3)))
        X=XX[sl];Y=YY[sl];r=np.sqrt(((X-cx)/rx)**2+((Y-cy)/ry)**2)
        m=(1-ss(0.75,1.0,r))[...,None]
        k=max(1-b,0.06);Ys=cy+(Y-cy)/k            # a pálpebra fecha: o olho encolhe até virar linha e o pelo de cima e de baixo cobre
        Ys=np.where(np.abs(Y-cy)<ry*k, cy+np.sign(Y-cy)*ry*1.05+(Y-cy)*0.0, Ys) if b>0.92 else Ys
        src=amostra(a,X,np.clip(Ys,cy-ry*1.5,cy+ry*1.5))
        out[sl]=a[sl]*(1-m)+src*m
        if b>0.6:
            lash=(np.abs(Y-cy)<1.6+1.2*b)&(r<0.85);out[sl][lash,:3]=out[sl][lash,:3]*0.55
    return out
sprites={}
for L in range(8):
    d=-0.12*mh+0.5*mh*L/7
    a=amostra(img,XX,YY-d*boca)
    for bi,b in enumerate([0]):
        s=Image.fromarray((np.clip(olhos(a,b),0,1)*255).astype(np.uint8),'RGBA').resize((SW,HS),Image.LANCZOS)
        sprites[(L,bi)]=np.array(s).astype(np.uint16)
# ---- áudio: segmentos com respiro, envelope por quadro
GAP=0.45;t=0.6;ordem=[];pcm=[]
SR=48000
for s in N['segs']:
    wf=wave.open(f"{G}/vo/{slug}/{s['k']}.wav");au=np.frombuffer(wf.readframes(wf.getnframes()),np.int16)
    ordem.append((s['k'],t,t+len(au)/SR));pcm.append((t,au));t+=len(au)/SR+GAP
TOT=t+0.8;NF=int(TOT*FPS);faixa=np.zeros(int(TOT*SR)+SR,np.int16)
for (st,au) in pcm:i=int(st*SR);faixa[i:i+len(au)]=au
wav=fG+'/tmp_{slug}.wav'
wo=wave.open(wav,'wb');wo.setnchannels(1);wo.setsampwidth(2);wo.setframerate(SR);wo.writeframes(faixa[:int(TOT*SR)].tobytes());wo.close()
f=faixa.astype(np.float32)/32768;rms=np.array([np.sqrt(np.mean(f[int(i*SR/FPS):int((i+1)*SR/FPS)]**2)+1e-9) for i in range(NF)])
ref=np.percentile(rms[rms>0.01],90) if (rms>0.01).any() else 0.1
env=np.clip((rms-0.008)/(ref-0.008),0,1);e=np.zeros(NF)
for i in range(1,NF):p=e[i-1];e[i]=p+(env[i]-p)*(0.7 if env[i]>p else 0.4)
# ---- fundos
bgs={k:np.array(Image.open(f'{G}/cart/{slug}/{k}.png').convert('RGB')).astype(np.uint16) for k,_,_ in ordem}
def seg_em(tt):
    k=ordem[0][0]
    for (kk,st,en) in ordem:
        if tt>=st-0.25:k=kk
    return k
pisca=[]   # sem piscar: com as imagens atuais o olho fechado sai deformado
ff=subprocess.Popen(['ffmpeg','-nostdin','-loglevel','error','-y','-f','rawvideo','-pix_fmt','rgb24','-s',f'{W}x{H}','-r',str(FPS),'-i','-','-i',wav,
   '-stream_loop','-1','-i',AQUI+'/trilha.mp3','-filter_complex',
   f'[2:a]volume=0.10,atrim=0:{TOT},afade=t=in:d=1,afade=t=out:st={TOT-2}:d=2,aresample=48000,aformat=channel_layouts=mono[m];[1:a][m]amix=inputs=2:normalize=0,loudnorm=I=-16:TP=-1.5[a]',
   '-map','0:v','-map','[a]','-c:v','libx264','-crf','27','-preset','medium','-tune','animation','-pix_fmt','yuv420p','-c:a','aac','-b:a','96k','-ac','1','-movflags','+faststart',OUT],stdin=subprocess.PIPE)
prev=None;troca=-9
for i in range(NF):
    tt=i/FPS;k=seg_em(tt)
    if k!=prev:troca=tt;antigo=bgs[prev] if prev else bgs[k];prev=k
    al=min(1,(tt-troca)/0.3);fr=(bgs[k]*al+antigo*(1-al)).astype(np.uint16) if al<1 else bgs[k].copy()
    L=int(round(min(e[i],1)*7));b=max([max(0,1-abs(tt-p)/0.09) for p in pisca if abs(tt-p)<0.2]+[0]);bi=0 if b<0.25 else (1 if b<0.8 else 2)
    sp=sprites[(L,bi)];dy=int(round(3*np.sin(tt*2.0)-4*min(e[i],1)*abs(np.sin(tt*5.3))));x0=200-SW//2;y0=H-HS+28+dy
    ys0,ys1=max(0,y0),min(H,y0+HS);xs0=max(0,x0);reg=fr[ys0:ys1,xs0:x0+SW];spr=sp[ys0-y0:ys1-y0,xs0-x0:]
    a=spr[...,3:4];reg[...]=(spr[...,:3]*255+reg*(255-a))//255 if False else spr[...,:3]+(reg*(255-a))//255
    ff.stdin.write(fr.astype(np.uint8).tobytes())
ff.stdin.close();ff.wait();os.remove(wav)
caps=[];cap_n=0
for (kk,st,en) in ordem:
    if kk.startswith('p'):cap_n+=1
caps=[{'k':kk,'inicio':round(st-0.3,1)} for (kk,st,en) in ordem]
json.dump({'urso':urso,'total':round(TOT,1),'segs':caps},open(f'{G}/tempos/{slug}.json','w'))
print(slug,urso,round(TOT,1),'s')
