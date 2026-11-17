// Configuracao dos Modos da Area de Jogos Stars Polaris 3.0
const JOGOS_CONFIG = [
  {
    id: 'simulador-tatico',
    nome: 'Simulador Tático Militar 3.0',
    descricao: 'Simulador tático ultra-realista com texturas PBR, radar ativo giratório, faróis xênon com sombras volumétricas e telemetria WGS84 em tempo real.',
    rota: '/jogos/simulador-tatico.html',
    modo: 'tatico',
    icone: '🎯',
  },
  {
    id: 'mundo-simulado',
    nome: 'Mundo Simulado — Ruas Reais',
    descricao: 'Dirija por ruas reais de qualquer metrópole global com dados OpenStreetMap 3D, prédios procedurais, ciclo dia/noite e multiplayer ao vivo.',
    rota: '/jogos/mundo-simulado/',
    modo: 'sim',
    icone: '🏙️',
  },
  {
    id: 'mundo-real',
    nome: 'Mundo Real — GPS Tático',
    descricao: 'Apareça no mapa com sua posição GPS real ao vivo. Veja quem mais está na sala com avatares táticos e rastreamento em tempo real.',
    rota: '/jogos/mundo-real/',
    modo: 'live',
    icone: '🛰️',
  },
  {
    id: 'polaris-radar',
    nome: 'Stars Polaris Radar',
    descricao: 'Central de monitoramento tático com radar ao vivo, camadas de informação, alertas de segurança e telemetria multi-sensor em tempo real.',
    rota: '/radar/',
    modo: 'radar',
    icone: '📡',
  },
];

if (typeof module !== 'undefined' && module.exports) {
  module.exports = JOGOS_CONFIG;
} else {
  window.JOGOS_CONFIG = JOGOS_CONFIG;
}
