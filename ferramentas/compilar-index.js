const fs = require('fs');
const Babel = require('@babel/standalone');
const entrada = process.argv[2], saida = process.argv[3];
const html = fs.readFileSync(entrada, 'utf8');
const re = /<script type="text\/babel"([^>]*)>([\s\S]*?)<\/script>/;
const m = html.match(re);
const out = Babel.transform(m[2], { presets: [['react', { runtime: 'classic' }]], filename: 'app.jsx' });
// tira o Babel do navegador: sem text/babel e sem o <script> do babel standalone
let novo = html.replace(re, '<script>\n' + out.code + '\n</script>');
novo = novo.replace(/<script[^>]*babel[^>]*\.js"[^>]*><\/script>\s*/gi, '');
fs.writeFileSync(saida, novo);
console.log('compilado:', novo.length, 'bytes');
console.log('React.createElement:', (novo.match(/React\.createElement/g) || []).length);
console.log('babel restante:', (novo.match(/text\/babel|babel\.min\.js/g) || []).length);
