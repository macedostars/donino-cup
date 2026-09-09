// Relatório de cobertura — por AÇÃO de API, não por linha.
//
// POR QUE NÃO É COBERTURA DE LINHA
// Cobertura de linha em PHP exige Xdebug ou pcov. Dá pra ligar no CI, mas
// mediria a coisa errada aqui: as suítes deste projeto não chamam funções,
// elas sobem um servidor PHP real e mandam requisições. O que importa não é
// "quantas linhas rodaram" e sim "quais AÇÕES da API alguém já exercitou" —
// porque é ação sem teste que quebra em produção sem ninguém perceber.
//
// A conta é: toda ação que o polaris.php aceita, contra toda ação que
// aparece em algum tests/*.sh. A diferença é a lista de trabalho.
//
// Uso: node ferramentas/cobertura.js [--resumo-github]

const fs = require('fs');
const path = require('path');
const RAIZ = process.env.POLARIS_RAIZ ? path.resolve(process.env.POLARIS_RAIZ) : path.resolve(__dirname, '..');

// --- ações que a API aceita ---------------------------------------------
// Dois despachos convivem no arquivo: o do corpo da requisição e o do
// kill switch, que é lido antes de tudo. Ler os dois evita contar a
// cobertura contra um universo menor do que o real.
function acoesDeclaradas() {
  const achadas = new Set();
  for (const arq of ['polaris.php', 'conectores.php']) {
    const abs = path.join(RAIZ, arq);
    if (!fs.existsSync(abs)) continue;
    const txt = fs.readFileSync(abs, 'utf8');
    for (const re of [/\(\$body\['acao'\] \?\? ''\) === '([a-z_0-9]+)'/g,
                      /\$acaoSolicitada === '([a-z_0-9]+)'/g,
                      /\(\$corpo\['acao'\] \?\? ''\) === '([a-z_0-9]+)'/g]) {
      let m; while ((m = re.exec(txt)) !== null) achadas.add(m[1]);
    }
  }
  return achadas;
}

// --- ações que algum teste exercita -------------------------------------
function acoesExercitadas() {
  const dir = path.join(RAIZ, 'tests');
  const achadas = new Set();
  if (!fs.existsSync(dir)) return achadas;
  for (const f of fs.readdirSync(dir).filter((x) => x.endsWith('.sh'))) {
    const txt = fs.readFileSync(path.join(dir, f), 'utf8');
    const re = /"acao"\s*:\s*"([a-z_0-9]+)"/g;
    let m; while ((m = re.exec(txt)) !== null) achadas.add(m[1]);
  }
  return achadas;
}

// --- suítes e conferências ----------------------------------------------
function suites() {
  const dir = path.join(RAIZ, 'tests');
  return fs.existsSync(dir) ? fs.readdirSync(dir).filter((f) => f.endsWith('_test.sh')) : [];
}

const declaradas = acoesDeclaradas();
const exercitadas = acoesExercitadas();
const cobertas = [...declaradas].filter((a) => exercitadas.has(a)).sort();
const descobertas = [...declaradas].filter((a) => !exercitadas.has(a)).sort();
const pct = declaradas.size ? Math.round((cobertas.length / declaradas.size) * 100) : 0;

// Ação exercitada que não consta como declarada é sinal de despacho novo
// que este script ainda não sabe ler — vale avisar em vez de sumir com ela.
const orfas = [...exercitadas].filter((a) => !declaradas.has(a) && a !== 'qualquer').sort();

const linhas = [];
linhas.push('## Cobertura por ação de API');
linhas.push('');
linhas.push('| | |');
linhas.push('|---|---:|');
linhas.push(`| Ações que a API aceita | ${declaradas.size} |`);
linhas.push(`| Exercitadas por algum teste | ${cobertas.length} |`);
linhas.push(`| **Cobertura** | **${pct}%** |`);
// O run_all.sh informa uma a mais que a contagem de arquivos: ele conta
// o php -l como uma "suíte" própria. Aqui o rótulo diz o que a conta é,
// pra que os dois números não pareçam se contradizer.
linhas.push(`| Suítes (arquivos tests/*_test.sh) | ${suites().length} |`);
linhas.push('');
if (orfas.length) {
  linhas.push(`> Aviso: ${orfas.length} ação(ões) aparecem em teste mas não foram encontradas no despacho — provavelmente há um padrão novo que este script não lê: \`${orfas.join('`, `')}\``);
  linhas.push('');
}
linhas.push(`<details><summary>${descobertas.length} ações sem nenhum teste</summary>`);
linhas.push('');
linhas.push('```');
linhas.push(descobertas.join('\n') || '(nenhuma)');
linhas.push('```');
linhas.push('</details>');

const texto = linhas.join('\n');
if (process.argv.includes('--resumo-github') && process.env.GITHUB_STEP_SUMMARY) {
  fs.appendFileSync(process.env.GITHUB_STEP_SUMMARY, texto + '\n');
}
console.log(texto);
