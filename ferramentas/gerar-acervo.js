// Gera acervo-publico.json a partir de acervo-curadoria.js.
//
// O QUE ESTE ARQUIVO FAZ, EM UMA FRASE
// Pega a lista de candidatos escolhidos à mão, pergunta ao archive.org
// se cada um existe e é o que diz ser, e escreve no JSON só os que
// passaram. O que não passou vira aviso no terminal.
//
// POR QUE A CONFERÊNCIA É O CORAÇÃO DISTO, E NÃO UM ENFEITE
// Identificador de archive.org é string escrita à mão, e string escrita
// à mão erra. Sem esta etapa, um caractere trocado na curadoria viraria
// um cartão no aplicativo com capa quebrada e um player que não toca —
// e ninguém descobriria até um cliente clicar. Com ela, o mesmo erro
// vira uma linha no terminal e um título a menos. O modo de falhar é
// escolhido, não sorteado.
//
// A REGRA QUE NÃO SE NEGOCIA: REDE CAÍDA NÃO APAGA ACERVO BOM
// Se o archive.org não responder, este programa NÃO escreve um arquivo
// vazio por cima de um catálogo que estava certo. Ele para, diz que não
// conseguiu falar com o archive.org, e deixa o arquivo como estava.
// Gerador que zera o catálogo quando a rede oscila é pior que gerador
// nenhum: some conteúdo do ar sem ninguém ter mexido em nada.
//
// DE ONDE SAI CADA CAMPO
// Tudo do metadata do próprio archive.org — título, ano, duração,
// tamanho e o arquivo de vídeo. Nada é inventado aqui e nada é copiado
// da curadoria a não ser o motivo da escolha e a prateleira.
//
// DIREITOS: O QUE O ACERVO DECLARA, COPIADO SEM MAQUIAGEM
// O campo 'direitos' guarda, literal, o que o archive.org declara
// (licenseurl, rights). Quando não há declaração nenhuma, fica
// 'nao-declarado' e a tela DIZ isso. O produto não afirma que uma obra é
// livre — ele mostra o que a fonte afirma, e deixa quem lê julgar. Essa
// diferença é exatamente a que separa citar de assumir responsabilidade.
//
// Uso:
//   node ferramentas/gerar-acervo.js             grava o JSON
//   node ferramentas/gerar-acervo.js --conferir  só confere e sai 1 se mudou
const fs = require('fs');
const path = require('path');
const CURADORIA = require('./acervo-curadoria.js');

const RAIZ = path.resolve(__dirname, '..');
const SAIDA = path.join(RAIZ, 'acervo-publico.json');
const CONFERIR = process.argv.includes('--conferir');
const TEMPO_LIMITE = 20000;

// Duração vem em segundos ("5391.2") ou em relógio ("1:29:51"). As duas
// formas aparecem no mesmo acervo, às vezes no mesmo item.
function paraSegundos(valor) {
  if (valor === undefined || valor === null) return 0;
  const texto = String(valor).trim();
  if (texto === '') return 0;
  if (texto.includes(':')) {
    const partes = texto.split(':').map((p) => parseFloat(p) || 0);
    return Math.round(partes.reduce((acc, p) => acc * 60 + p, 0));
  }
  return Math.round(parseFloat(texto) || 0);
}

// O melhor mp4 do item: o maior, que é o de melhor qualidade. Descarta
// os derivados de amostra (thumb, sample) que o acervo gera sozinho.
function escolherVideo(arquivos) {
  const candidatos = (arquivos || []).filter((a) => {
    const nome = String(a.name || '').toLowerCase();
    if (!nome.endsWith('.mp4')) return false;
    if (nome.includes('sample') || nome.includes('thumb')) return false;
    return true;
  });
  if (candidatos.length === 0) return null;
  candidatos.sort((a, b) => (parseInt(b.size, 10) || 0) - (parseInt(a.size, 10) || 0));
  return candidatos[0];
}

async function buscarMetadata(identificador) {
  const url = 'https://archive.org/metadata/' + encodeURIComponent(identificador);
  const corte = AbortSignal.timeout ? AbortSignal.timeout(TEMPO_LIMITE) : undefined;
  const resp = await fetch(url, { signal: corte, headers: { 'User-Agent': 'Polaris/acervo (gerador)' } });
  if (!resp.ok) throw new Error('HTTP ' + resp.status);
  return await resp.json();
}

(async () => {
  const aprovados = [];
  const recusados = [];
  let redeMorreu = null;

  for (const item of CURADORIA) {
    const { slug, identificador, prateleira, porque } = item;
    const recusar = (motivo) => recusados.push({ slug, identificador, motivo });

    if (!slug || !/^[a-z0-9-]+$/.test(slug)) { recusar('slug fora do formato [a-z0-9-]'); continue; }
    if (!identificador) { recusar('sem identificador'); continue; }
    if (!porque) { recusar('sem o motivo escrito — a regra da curadoria'); continue; }

    let dados;
    try {
      dados = await buscarMetadata(identificador);
    } catch (e) {
      // Erro de rede é diferente de item errado, e tratar os dois igual
      // é como um catálogo bom some numa oscilação.
      redeMorreu = e.message;
      recusar('nao consegui falar com o archive.org: ' + e.message);
      continue;
    }

    const m = dados && dados.metadata;
    if (!m) { recusar('o archive.org nao conhece esse identificador'); continue; }
    if (m.mediatype !== 'movies') { recusar(`mediatype e "${m.mediatype}", nao "movies"`); continue; }

    const video = escolherVideo(dados.files);
    if (!video) { recusar('o item existe mas nao tem nenhum .mp4 tocavel'); continue; }

    const direitos = m.licenseurl || m.rights || 'nao-declarado';
    aprovados.push({
      slug,
      prateleira: prateleira || 'Acervo',
      porque,
      titulo: String(m.title || slug),
      ano: parseInt(String(m.year || m.date || '').slice(0, 4), 10) || null,
      autor: Array.isArray(m.creator) ? m.creator.join(', ') : (m.creator || ''),
      resumo: String(Array.isArray(m.description) ? m.description[0] : (m.description || ''))
                .replace(/<[^>]*>/g, ' ').replace(/\s+/g, ' ').trim().slice(0, 400),
      // O vídeo toca direto do acervo. Eles são uma biblioteca pública e
      // servem o arquivo; não há cópia nossa pra manter em dia.
      video: 'https://archive.org/download/' + encodeURIComponent(identificador) + '/' + encodeURIComponent(video.name),
      // Para onde a atribuição aponta. Cada cartão leva este link.
      fonte: 'https://archive.org/details/' + encodeURIComponent(identificador),
      // A CAPA DE CADA FILME, e não um ícone igual pra todos.
      //
      // Cartão com a mesma imagem em todos é o defeito que este projeto
      // já pagou duas vezes: os 33 guias antigos abriam com a mesma foto,
      // e os 43 cartões do Play nasceram com o mesmo ícone. Numa
      // prateleira de filme isso é pior ainda — a capa É como a pessoa
      // reconhece o que está olhando; sem ela a estante vira uma grade de
      // retângulos cinzentos com legenda.
      //
      // O archive.org serve a miniatura de qualquer item neste endereço
      // fixo, derivado do identificador. Não é campo do metadata, é rota
      // do serviço — por isso é montada, não lida.
      capa: 'https://archive.org/services/img/' + encodeURIComponent(identificador),
      total: paraSegundos(video.length || m.runtime),
      mb: Math.round((parseInt(video.size, 10) || 0) / 1048576),
      direitos,
    });
  }

  if (redeMorreu && aprovados.length === 0) {
    console.error('');
    console.error('  O archive.org nao respondeu (' + redeMorreu + ').');
    console.error('  NAO escrevi nada: ' + path.basename(SAIDA) + ' fica como estava.');
    console.error('  Rode de novo de uma maquina com saida pra archive.org.');
    console.error('');
    process.exit(2);
  }

  aprovados.sort((a, b) => a.prateleira.localeCompare(b.prateleira, 'pt-BR')
                        || a.titulo.localeCompare(b.titulo, 'pt-BR'));
  const json = JSON.stringify(aprovados, null, 2) + '\n';

  for (const r of recusados) {
    console.error(`  recusado: ${r.slug} (${r.identificador}) — ${r.motivo}`);
  }

  const antes = fs.existsSync(SAIDA) ? fs.readFileSync(SAIDA, 'utf8') : '';
  if (CONFERIR) {
    if (antes !== json) {
      console.error('acervo-publico.json esta desatualizado. Rode: node ferramentas/gerar-acervo.js');
      process.exit(1);
    }
    console.log(`conferido: ${aprovados.length} titulo(s) no acervo, ${recusados.length} recusado(s)`);
    return;
  }

  fs.writeFileSync(SAIDA, json);
  const horas = aprovados.reduce((s, a) => s + a.total, 0) / 3600;
  console.log(`acervo-publico.json: ${aprovados.length} titulo(s), ${horas.toFixed(1)} h de acervo, ${recusados.length} recusado(s)`);
})();
