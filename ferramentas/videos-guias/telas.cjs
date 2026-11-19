// fotografa cada passo de cada guia, como aparece no celular
const {chromium}=require('playwright');const fs=require('fs');
const CAP=JSON.parse(fs.readFileSync((process.env.VG_RAIZ||'.')+'/guias-capitulos.json','utf8'));const OUT=process.argv[2];
(async()=>{const b=await chromium.launch();const ctx=await b.newContext({viewport:{width:390,height:844},deviceScaleFactor:2,locale:'pt-BR'});
await ctx.addInitScript(()=>{try{localStorage.setItem('polaris_access_token','tok-master')}catch(e){}});
await ctx.route('https://starspolaris.com/api/polaris.php',r=>r.fulfill({status:200,contentType:'application/json',body:'{"ok":true}'}));
const p=await ctx.newPage();
for(const slug of Object.keys(CAP)){
  await p.goto('http://127.0.0.1:8977/guias/'+slug+'.html');await p.waitForSelector('#guia-conteudo',{state:'visible',timeout:8000}).catch(()=>{});
  await p.evaluate(()=>document.fonts.ready);await p.waitForTimeout(300);
  await p.screenshot({path:`${OUT}/${slug}-0.png`});
  const n=await p.locator('.passo').count();
  for(let i=0;i<n;i++){await p.evaluate(i=>{document.querySelectorAll('.passo').forEach((e,k)=>{e.style.transition='none';e.style.outline=k===i?'3px solid #B8935A':'';e.style.outlineOffset='4px';e.style.opacity=k===i?'1':'.45'});
      const e=document.querySelectorAll('.passo')[i];window.scrollTo(0,e.getBoundingClientRect().top+scrollY-260)},i);
    await p.waitForTimeout(120);await p.screenshot({path:`${OUT}/${slug}-${i+1}.png`});}
  console.log(slug,n,CAP[slug].capitulos.length);}
await b.close();})();
