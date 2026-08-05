// Cliente mínimo para o backend Polaris (polaris.php). O backend não tem
// rotas REST — é um único endpoint POST que despacha por `acao` no corpo
// JSON, com autenticação via header X-Polaris-Token (ver polaris.php).
// Mantemos essa mesma convenção aqui em vez de fingir rotas REST que o
// servidor não tem.

const API_URL = import.meta.env.VITE_POLARIS_API_URL || '/api/polaris.php';

export function getToken() {
  return localStorage.getItem('polaris_token') || '';
}

export function setToken(token) {
  localStorage.setItem('polaris_token', token);
}

export async function polarisRequest(acao, body = {}) {
  const res = await fetch(API_URL, {
    method: 'POST',
    headers: {
      'Content-Type': 'application/json',
      'X-Polaris-Token': getToken(),
    },
    body: JSON.stringify({ acao, ...body }),
  });
  if (!res.ok) {
    throw new Error(`Polaris API respondeu ${res.status}`);
  }
  return res.json();
}

// --- Histórico de conversas ---
export function listarConversas(busca = '') {
  return polarisRequest('historico_conversas', busca ? { busca } : {});
}

export function buscarConversa(id) {
  return polarisRequest('ver_conversa', { id });
}

// --- Rastreamento de tarefa por pessoa ---
export function iniciarTarefa(tarefa) {
  return polarisRequest('iniciar_tarefa', { tarefa });
}

export function pausarTarefa(id = null) {
  return polarisRequest('pausar_tarefa', id ? { id } : {});
}

export function concluirTarefa(id = null) {
  return polarisRequest('concluir_tarefa', id ? { id } : {});
}

// Restrito ao Master Admin no backend — quem não é Master recebe
// {tarefas: []}, igual a qualquer outro endpoint sem permissão.
export function tarefasPainel() {
  return polarisRequest('tarefas_painel');
}

// --- Meu desempenho (ranking pessoal, agora com o resumo de tarefas) ---
export function verRanking(usuario = null) {
  return polarisRequest('ver_ranking', usuario ? { usuario } : {});
}

// --- Cadastro público (roda sem token — solicitar_cadastro é tratado
// antes da checagem de token no backend, igual a login_por_email). ---
export function solicitarCadastro({ nome, email, senha, termoAceito }) {
  return polarisRequest('solicitar_cadastro', {
    nome,
    email,
    senha,
    termo_aceito: termoAceito,
  });
}
