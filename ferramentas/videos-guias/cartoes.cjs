const {chromium}=require('playwright');const fs=require('fs');const G=process.argv[2];
const N=JSON.parse(fs.readFileSync(G+'/narracao.json','utf8'));const CAP=JSON.parse(fs.readFileSync((process.env.VG_RAIZ||'.')+'/guias-capitulos.json','utf8'));
let window_i=0;(async()=>{const b=await chromium.launch();const p=await b.newPage({viewport:{width:1280,height:720}});
for(const slug of Object.keys(N)){fs.mkdirSync(`${G}/cart/${slug}`,{recursive:true});const caps=CAP[slug].capitulos;const tot=caps.length;
  for(const s of N[slug].segs){let q;const tela=n=>{const f=`${G}/telas/${slug}-${n}.png`;return 'file://'+(fs.existsSync(f)?f:`${G}/telas/${slug}-0.png`)};
    if(s.k==='abre')q={tipo:'abre',titulo:N[slug].titulo,total:tot,img:tela(0)};
    else if(s.k==='fecha')q={tipo:'fecha',titulo:N[slug].titulo,total:tot,n:tot,img:tela(0)};
    else{const n=+s.k.slice(1);const c=caps[n-1];q={tipo:'p',titulo:N[slug].titulo,n,total:tot,st:c.titulo,tx:c.texto,img:tela(n)}}
    await p.goto('file://'+G+'/cart/guia.html?i='+(++window_i)+'#'+encodeURIComponent(JSON.stringify(q)));await p.evaluate(()=>document.fonts.ready);
    await p.waitForFunction(()=>[...document.images].every(i=>i.complete));
    const alto=await p.evaluate(()=>document.querySelector('.col').getBoundingClientRect().bottom);if(alto>690)console.log('  texto longo',slug,s.k,Math.round(alto));
    await p.screenshot({path:`${G}/cart/${slug}/${s.k}.png`});}
  process.stdout.write('.');}
await b.close();console.log('ok');})();
