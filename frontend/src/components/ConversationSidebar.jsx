import { useEffect, useState } from 'react';
import { listarConversas } from '../api.js';
import './ConversationSidebar.css';

export default function ConversationSidebar({ activeConversationId, onSelectConversation, onNewConversation }) {
  const [conversas, setConversas] = useState([]);
  const [busca, setBusca] = useState('');
  const [carregando, setCarregando] = useState(true);
  const [erro, setErro] = useState(null);

  useEffect(() => {
    let cancelado = false;
    setCarregando(true);
    setErro(null);

    // Debounce: evita disparar uma requisição a cada tecla digitada.
    const timer = setTimeout(() => {
      listarConversas(busca)
        .then((data) => {
          if (!cancelado) setConversas(data.conversas || []);
        })
        .catch((e) => {
          if (!cancelado) setErro(e.message);
        })
        .finally(() => {
          if (!cancelado) setCarregando(false);
        });
    }, 300);

    return () => {
      cancelado = true;
      clearTimeout(timer);
    };
  }, [busca]);

  return (
    <aside className="polaris-sidebar" aria-label="Histórico de conversas">
      <div className="polaris-sidebar-header">
        <button
          type="button"
          className="polaris-sidebar-nova"
          onClick={() => onNewConversation?.()}
        >
          + Nova conversa
        </button>
      </div>

      <div className="polaris-sidebar-busca">
        <input
          type="search"
          placeholder="Buscar por palavra-chave..."
          value={busca}
          onChange={(e) => setBusca(e.target.value)}
          aria-label="Buscar conversas por palavra-chave"
        />
      </div>

      <div className="polaris-sidebar-lista" role="list">
        {carregando && <p className="polaris-sidebar-estado">Carregando…</p>}
        {erro && <p className="polaris-sidebar-estado polaris-sidebar-erro">{erro}</p>}
        {!carregando && !erro && conversas.length === 0 && (
          <p className="polaris-sidebar-estado">
            {busca ? 'Nenhuma conversa encontrada.' : 'Nenhuma conversa ainda.'}
          </p>
        )}
        {!carregando &&
          !erro &&
          conversas.map((c) => (
            <button
              key={c.id}
              type="button"
              role="listitem"
              className={
                'polaris-sidebar-item' + (c.id === activeConversationId ? ' ativa' : '')
              }
              onClick={() => onSelectConversation?.(c.id)}
            >
              <span className="polaris-sidebar-item-titulo">{c.titulo}</span>
              <span className="polaris-sidebar-item-data">{c.data}</span>
            </button>
          ))}
      </div>
    </aside>
  );
}
