// Modos da Área de Jogos. 'icone' é o nome de um desenho em jogos/index.html (ICONES), não emoji.
const JOGOS_CONFIG = [
  {
    id: 'simulador-tatico',
    nome: 'Simulador tático',
    descricao: 'Missões em 3D com radar giratório, visão noturna e o mapa da área em tempo real.',
    rota: '/jogos/simulador-tatico.html',
    modo: 'tatico',
    icone: 'alvo',
  },
  {
    id: 'mundo-simulado',
    nome: 'Mundo simulado',
    descricao: 'Dirija por ruas de verdade de grandes cidades, em 3D, com dia e noite e outras pessoas ao vivo.',
    rota: '/jogos/mundo-simulado/',
    modo: 'sim',
    icone: 'cidade',
  },
  {
    id: 'mundo-real',
    nome: 'Mundo real (GPS)',
    descricao: 'Apareça no mapa na sua posição real e veja quem mais está na sala, ao vivo.',
    rota: '/jogos/mundo-real/',
    modo: 'live',
    icone: 'pin',
  },
  {
    id: 'polaris-radar',
    nome: 'Radar',
    descricao: 'Radar ao vivo com camadas de informação e alertas de segurança.',
    rota: '/radar/',
    modo: 'radar',
    icone: 'radar',
  },
];

if (typeof module !== 'undefined' && module.exports) {
  module.exports = JOGOS_CONFIG;
} else {
  window.JOGOS_CONFIG = JOGOS_CONFIG;
}
