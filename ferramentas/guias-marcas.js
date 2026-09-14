// Uma marca por guia. SVG desenhado aqui, dentro do HTML — sem arquivo.
//
// POR QUE NÃO FOTO
// Os 33 guias abriam com a MESMA imagem (familia-ursos-guia.png, o único
// arquivo em guias/assets/). Abrir cinco guias seguidos era ver a mesma
// foto cinco vezes: nada dizia qual guia você abriu.
// Trinta e três fotos novas custariam ~4,3 MB num pacote que já tem 6,5,
// e foto não diz QUAL guia é — desenho diz. Estes traços custam zero
// arquivo, zero download, funcionam sem internet e herdam a paleta.
// A família de ursos não sumiu: virou assinatura do rodapé, que é onde
// assinatura mora.
//
// REGRA DO TRAÇO: viewBox 64×64, só stroke, currentColor no ouro da
// paleta e a turquesa como segunda voz. Nada de preenchimento chapado —
// o guia é claro e mancha escura briga com o texto.

const O = 'var(--gelo-acento)';        // ouro da marca
const T = 'var(--gelo-texto-suave)';   // segunda voz, mais quieta

function svg(corpo) {
  return '<svg class="marca-svg" viewBox="0 0 64 64" role="img" aria-hidden="true" ' +
    'fill="none" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">' + corpo + '</svg>';
}
const o = (d) => '<path d="' + d + '" stroke="' + O + '"/>';
const t = (d) => '<path d="' + d + '" stroke="' + T + '"/>';
const oc = (cx, cy, r) => '<circle cx="' + cx + '" cy="' + cy + '" r="' + r + '" stroke="' + O + '"/>';
const tc = (cx, cy, r) => '<circle cx="' + cx + '" cy="' + cy + '" r="' + r + '" stroke="' + T + '"/>';
const or = (x, y, w, h, rx) => '<rect x="' + x + '" y="' + y + '" width="' + w + '" height="' + h + '" rx="' + (rx||3) + '" stroke="' + O + '"/>';
const tr = (x, y, w, h, rx) => '<rect x="' + x + '" y="' + y + '" width="' + w + '" height="' + h + '" rx="' + (rx||3) + '" stroke="' + T + '"/>';

module.exports = {
  // ---- recompensas: quem indica puxa alguém pra roda ----
  'app-recompensas': svg(oc(24,32,12) + t('M40 22a12 12 0 010 20') + t('M48 18a18 18 0 010 28') + o('M19 32l4 4 7-8')),
  // ---- custo: a barra do dia contra o teto ----
  'app-custo': svg(or(12,36,40,14) + o('M12 36h22') + t('M12 22h40M12 28h28') + t('M44 14v10')),
  // ---- whatsapp: dois balões, um que avisa e um que trabalha ----
  'eco-whatsapp': svg(o('M12 20h24v16H24l-8 6v-6h-4z') + t('M32 30h20v14H42l-6 5v-5h-4') + oc(24,28,2)),
  // ---- live location: o alfinete com o raio da área segura ----
  'eco-live-location': svg(o('M32 52c0 0-13-13-13-22a13 13 0 0126 0c0 9-13 22-13 22z') + oc(32,29,5) + t('M12 44a24 24 0 0040 0')),
  // ---- o mapa geral: bússola apontando pro norte (a estrela Polaris) ----
  'app-guia-completo': svg(oc(32,32,20) + o('M32 12v4M32 48v4M12 32h4M48 32h4') + t('M25 39l6-14 8 14-7-3z')),
  // ---- conversa: dois balões que se encaixam ----
  'app-conversar': svg(o('M10 18h28v18H22l-8 7v-7h-4z') + t('M28 28h26v16H42l-6 5v-5h-8')),
  // ---- voz: onda de fala ----
  'app-falar-por-voz': svg(o('M32 14v36') + t('M22 22v20M42 22v20M12 29v6M52 29v6')),
  // ---- contínuo: laço sem fim ----
  'app-modo-continuo': svg(o('M20 32c0-7 5-11 11-11s11 4 11 11-5 11-11 11-11-4-11-11z') + t('M42 32c0-7 4-11 9-11s9 4 9 11-4 11-9 11-9-4-9-11z') + o('M14 24l-6 8 6 8')),
  // ---- escolher voz: três alturas, três vozes ----
  'app-escolher-voz': svg(o('M18 40V24') + t('M32 46V18M46 36V28') + o('M10 46h44')),
  // ---- chamada: o núcleo pulsando ----
  'app-chamada': svg(oc(32,32,8) + t('M20 20a17 17 0 000 24M44 20a17 17 0 010 24') + t('M13 13a27 27 0 000 38M51 13a27 27 0 010 38')),
  // ---- memória: camadas guardadas ----
  'app-historico-conversas': svg(t('M12 22l20-8 20 8-20 8z') + o('M12 32l20 8 20-8') + o('M12 42l20 8 20-8')),
  // ---- conversas: abas de pasta ----
  'app-conversas': svg(t('M10 22h16l4 5h24v23H10z') + o('M16 34h32M16 42h22')),
  // ---- perfil: uma pessoa ----
  'app-meu-perfil': svg(oc(32,24,10) + o('M14 52c0-10 8-16 18-16s18 6 18 16')),
  // ---- sobre mim: ficha escrita ----
  'app-sobre-mim': svg(or(12,12,40,40) + o('M20 26h24M20 34h24M20 42h14')),
  // ---- plano: ponteiro de consumo ----
  'app-meu-plano': svg(o('M10 44a22 22 0 0144 0') + t('M32 44l14-12') + oc(32,44,2)),
  // ---- arquivos: papel com a ponta dobrada ----
  'app-meus-arquivos': svg(o('M16 10h22l12 12v32H16z') + t('M38 10v12h12') + o('M24 34h16M24 42h16')),
  // ---- enviar foto: moldura com horizonte ----
  'app-enviar-foto': svg(or(10,16,44,32) + t('M10 40l12-11 9 8 8-7 15 13') + oc(22,27,3)),
  // ---- gerar imagem: a moldura e a faísca ----
  'app-gerar-imagem': svg(or(10,16,36,32) + t('M10 40l10-9 8 7') + o('M48 12l2 7 7 2-7 2-2 7-2-7-7-2 7-2z')),
  // ---- gerar vídeo: quadro e play ----
  'app-gerar-video': svg(or(8,18,34,28) + o('M20 28l10 6-10 6z') + t('M46 26l10-6v28l-10-6z')),
  // ---- desempenho: a subida ----
  'app-meu-desempenho': svg(o('M10 52h44') + t('M18 52V38M30 52V28M42 52V32') + o('M14 24l14-10 12 8 12-10')),
  // ---- tarefa: marcada ----
  'app-minha-tarefa': svg(or(12,12,40,40) + o('M22 32l7 8 14-16')),
  // ---- contatos: duas pessoas ----
  'app-meus-contatos': svg(oc(24,24,8) + o('M8 48c0-8 7-13 16-13s16 5 16 13') + tc(45,27,6) + t('M37 46c2-6 7-9 13-9 6 0 11 3 12 9')),
  // ---- notificações: sino ----
  'app-notificacoes': svg(o('M18 42V29a14 14 0 0128 0v13l5 6H13z') + t('M27 54a5 5 0 0010 0')),
  // ---- falar com o admin: carta que sai ----
  'app-falar-com-admin': svg(or(8,16,38,28) + t('M8 18l19 14 19-14') + o('M50 44l8-8-8-8M58 36H40')),
  // ---- suporte: boia ----
  'app-suporte': svg(oc(32,32,20) + oc(32,32,8) + t('M18 18l8 8M46 18l-8 8M18 46l8-8M46 46l-8-8')),
  // ---- sugerir livro: livro aberto ----
  'app-sugerir-livro': svg(o('M32 18v32') + t('M32 18c-6-4-14-5-22-4v30c8-1 16 0 22 4M32 18c6-4 14-5 22-4v30c-8-1-16 0-22 4')),
  // ---- versículo: o livro e a luz ----
  'app-versiculo-do-dia': svg(t('M14 20c7-2 13-1 18 3v27c-5-4-11-5-18-3z') + t('M50 20c-7-2-13-1-18 3v27c5-4 11-5 18-3z') + o('M32 8l2 6 6 2-6 2-2 6-2-6-6-2 6-2z')),
  // ---- aparência: os temas ----
  'app-aparencia': svg(oc(24,26,12) + tc(40,26,12) + o('M16 48h32')),
  // ---- dia e noite: o mesmo círculo, duas luzes ----
  'app-alternador-dia-noite': svg(oc(32,32,14) + o('M32 18a14 14 0 000 28z') + t('M32 6v5M32 53v5M6 32h5M53 32h5M14 14l3 3M47 47l3 3M50 14l-3 3M17 47l-3 3')),
  // ---- biometria: a digital ----
  'app-biometria': svg(o('M32 50c0-10 0-14 0-18a8 8 0 0116 0c0 6-1 10-3 14') + t('M24 52c-2-6-3-12-3-20a11 11 0 0122 0') + t('M14 40c-1-5-1-9-1-12a19 19 0 0138 0')),
  // ---- segurança: escudo ----
  'app-seguranca': svg(o('M32 10l20 7v16c0 13-9 19-20 23-11-4-20-10-20-23V17z')),
  // ---- shield: escudo com a barreira ----
  'app-polaris-shield': svg(o('M32 10l20 7v16c0 13-9 19-20 23-11-4-20-10-20-23V17z') + t('M22 32h20M32 24v16')),
  // ---- modelo de ia: os três cérebros, um no centro ----
  'app-modelo-ia': svg(oc(32,32,9) + tc(14,18,5) + tc(50,18,5) + tc(32,54,5) + t('M18 22l8 5M46 22l-8 5M32 41v8')),
  // ---- agente sênior: a pasta de trabalho ----
  'app-agente-senior': svg(or(10,22,44,28) + o('M24 22v-6h16v6') + t('M10 34h44')),
  // ---- conectores: o encaixe ----
  'app-conectores-pessoais': svg(o('M26 26l-8 8a9 9 0 0013 13l8-8') + t('M38 38l8-8a9 9 0 00-13-13l-8 8') + o('M27 37l10-10')),
  // ---- guias: os degraus ----
  'app-guias-passo-a-passo': svg(o('M12 50h12V38h12V26h16') + t('M12 26h8M12 34h8') + oc(52,26,4)),
  // ---- paleta: as três cores ----
  'paleta-1-gelo-polar': svg(oc(22,28,10) + tc(38,28,10) + o('M14 48h36')),

  // ======= ECOSSISTEMA =======
  // ---- monitoramento: a câmera que olha ----
  'eco-monitoramento': svg(o('M10 22h26v18H10z') + o('M36 27l14-6v22l-14-6') + t('M16 46v8M30 46v8M12 54h22')),
  // ---- bling: a nota fiscal ----
  'eco-bling-erp': svg(o('M16 8h32v46l-5-4-5 4-6-4-6 4-5-4-5 4z') + t('M24 22h16M24 30h16M24 38h10')),
  // ---- woocommerce: o carrinho ----
  'eco-woocommerce': svg(o('M8 12h8l7 26h24l6-18H19') + tc(26,50,4) + tc(44,50,4)),
  // ---- produção: a engrenagem na esteira ----
  'eco-producao': svg(oc(32,26,9) + o('M32 8v5M32 39v5M14 26h5M45 26h5M19 13l4 4M41 35l4 4M45 13l-4 4M23 35l-4 4') + t('M8 52h48')),
  // ---- jogos: o controle ----
  'eco-jogos': svg(o('M16 22h32a10 10 0 010 20H16a10 10 0 010-20z') + t('M24 28v8M20 32h8') + tc(42,29,2) + tc(46,35,2)),
  // ---- central master: a grade de comando ----
  'eco-central-master': svg(or(8,10,20,18) + tr(36,10,20,18) + tr(8,36,20,18) + or(36,36,20,18)),
};
