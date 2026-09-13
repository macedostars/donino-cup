// Chamada longa no Modo Contínuo, ponta a ponta, num navegador real.
//
// Não roda no run_all.sh: precisa de Playwright + Chromium, que as suítes
// bash/php não têm. Fica aqui porque foi ele que achou o bug do start
// duplo silencioso — e porque "o contínuo tem bug" só vira achado quando
// alguém consegue reproduzir.
//
// Instala um SpeechRecognition e um speechSynthesis falsos ANTES do app
// carregar (o headless não tem nenhum dos dois) e controla exatamente
// quando cada frase fecha. O app, o React e o polaris.php são os reais.
//
// Uso:
//   1. sirva o app em 127.0.0.1:8992 (com React local — o proxy bloqueia CDN)
//   2. node ferramentas/chamada-longa-e2e.js
//
// O que ele mede:
//   - toda frase falada chega ao backend (nenhuma perdida, nenhuma dobrada)
//   - nenhum start() em sessão já ativa (era InvalidStateError em catch vazio)
//   - o contínuo se recupera de erro de rede E de sessão morta pelo navegador
//
const { chromium } = require('./node_modules/playwright');
(async () => {
  const b = await chromium.launch({ executablePath: '/opt/pw-browsers/chromium-1194/chrome-linux/chrome' });
  const ctx = await b.newContext({ viewport: { width: 390, height: 900 },
    extraHTTPHeaders: { 'X-Forwarded-Proto': 'https' }, permissions: ['microphone'] });
  await ctx.addInitScript(() => {
    window.__log = []; window.__starts = 0; window.__speaks = 0;
    class FakeRecognition {
      constructor() { this.continuous=false; this.interimResults=false; this.lang='pt-BR'; this._on=false; window.__reco=this; }
      start() {
        window.__starts++;
        if (this._on) { window.__log.push('ERRO_START_DUPLO'); const e=new Error('InvalidStateError'); e.name='InvalidStateError'; throw e; }
        this._on=true; window.__log.push('start');
      }
      stop(){ if(!this._on) { window.__log.push('stop_sem_sessao'); return; } this._on=false; window.__log.push('stop'); if(this.onend) this.onend(); }
      abort(){ this.stop(); }
    }
    window.webkitSpeechRecognition=FakeRecognition; window.SpeechRecognition=FakeRecognition;
    navigator.mediaDevices.getUserMedia = async () => ({ getTracks: () => [{stop(){}}] });
    // TTS que demora 900ms — como uma fala de verdade.
    let falando=false, pend=null;
    window.speechSynthesis = {
      get speaking(){ return falando; },
      cancel(){ falando=false; if(pend){clearTimeout(pend);pend=null;} },
      speak(u){ window.__speaks++; falando=true; pend=setTimeout(()=>{ falando=false; pend=null; if(u.onend)u.onend(); }, 900); },
      getVoices:()=>[], onvoiceschanged:null,
    };
    window.SpeechSynthesisUtterance=function(t){this.text=t;};
  });
  const p = await ctx.newPage();
  const enviadas=[];
  await p.route('**/api/polaris.php', async (route) => {
    const body = route.request().postDataJSON() || {};
    if (body.acao==='usuarios') return route.fulfill({status:200,contentType:'application/json',
      body: JSON.stringify({usuarios:[],admin:true,master:true,meu_nome:'Sérgio',plano:'admin'})});
    if (!body.acao || body.acao==='chat' || body.messages) {
      enviadas.push(body);
      await new Promise(r=>setTimeout(r,300));   // latência da IA
      return route.fulfill({status:200,contentType:'application/json',
        body: JSON.stringify({reply:'resposta '+enviadas.length, cost_today_usd:0.01})});
    }
    return route.fulfill({status:200,contentType:'application/json',body:'{"ok":true}'});
  });
  await p.goto('http://127.0.0.1:8992/index.html',{waitUntil:'networkidle'});
  await p.waitForTimeout(800);
  const c = await p.$('input[type="password"], input[type="text"]');
  await c.fill('TOKEN_MASTER'); await p.keyboard.press('Enter'); await p.waitForTimeout(2500);
  await p.evaluate(()=>{ const b=[...document.querySelectorAll('button')].find(x=>/Modo cont/i.test(x.textContent)); if(b)b.click(); });
  await p.waitForTimeout(1000);

  const falar = async (texto) => p.evaluate((t)=>{
    const r=window.__reco; if(!r||!r.onresult) return;
    r.onresult({ resultIndex:0, results: Object.assign([], {0: Object.assign([{transcript:t}],{isFinal:true}), length:1}) });
  }, texto);

  console.log('--- CENÁRIO 1: 8 frases com a IA respondendo e FALANDO (900ms) ---');
  for (let i=1;i<=8;i++){ await falar('polaris pergunta '+i); await p.waitForTimeout(1500); }
  await p.waitForTimeout(2000);
  let st = await p.evaluate(()=>({log:window.__log.slice(),starts:window.__starts,speaks:window.__speaks}));
  console.log('  enviadas:',enviadas.length,'| starts:',st.starts,'| falas:',st.speaks,
              '| start duplo:',st.log.filter(x=>x==='ERRO_START_DUPLO').length);

  console.log('--- CENÁRIO 2: erro transitório de rede no meio (onerror) ---');
  await p.evaluate(()=>{ const r=window.__reco; if(r&&r.onerror) r.onerror({error:'network'}); });
  await p.waitForTimeout(1500);
  await falar('polaris depois do erro');
  await p.waitForTimeout(1800);
  st = await p.evaluate(()=>({log:window.__log.slice(),starts:window.__starts}));
  console.log('  enviadas:',enviadas.length,'| starts:',st.starts,
              '| start duplo:',st.log.filter(x=>x==='ERRO_START_DUPLO').length);

  console.log('--- CENÁRIO 3: a sessão morre sozinha (onend do navegador) ---');
  await p.evaluate(()=>{ const r=window.__reco; r._on=false; if(r.onend) r.onend(); });
  await p.waitForTimeout(1500);
  await falar('polaris depois do onend');
  await p.waitForTimeout(1800);
  st = await p.evaluate(()=>({log:window.__log.slice(),starts:window.__starts}));
  console.log('  enviadas:',enviadas.length,'| starts:',st.starts,
              '| start duplo:',st.log.filter(x=>x==='ERRO_START_DUPLO').length);
  console.log('\n  LOG:', st.log.join(' > ').slice(0,300));
  console.log('\n  RESUMO: 10 frases faladas =>', enviadas.length, 'chegaram ao backend');
  await b.close();
})();
