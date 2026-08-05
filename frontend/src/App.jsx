import { useState } from 'react';
import ConversationSidebar from './components/ConversationSidebar.jsx';
import { buscarConversa } from './api.js';
import './App.css';

export default function App() {
  const [activeConversationId, setActiveConversationId] = useState(null);
  const [conversaAberta, setConversaAberta] = useState(null);
  const [erro, setErro] = useState(null);

  async function abrirConversa(id) {
    setErro(null);
    setActiveConversationId(id);
    try {
      const data = await buscarConversa(id);
      if (data.ok) {
        setConversaAberta(data.conversa);
      } else {
        setErro(data.erro || 'Não foi possível abrir a conversa.');
        setConversaAberta(null);
      }
    } catch (e) {
      setErro(e.message);
      setConversaAberta(null);
    }
  }

  function novaConversa() {
    setActiveConversationId(null);
    setConversaAberta(null);
    setErro(null);
  }

  return (
    <div className="polaris-app">
      <ConversationSidebar
        activeConversationId={activeConversationId}
        onSelectConversation={abrirConversa}
        onNewConversation={novaConversa}
      />
      <main className="polaris-conteudo">
        {erro && <p className="polaris-conteudo-erro">{erro}</p>}
        {!conversaAberta && !erro && (
          <p className="polaris-conteudo-vazio">
            Selecione uma conversa no painel ao lado, ou clique em "Nova conversa" para começar.
          </p>
        )}
        {conversaAberta && (
          <div className="polaris-conversa">
            <h2>{conversaAberta.titulo}</h2>
            <div className="polaris-conversa-mensagens">
              {(conversaAberta.mensagens || []).map((m, i) => (
                <div key={i} className={`polaris-msg polaris-msg-${m.role}`}>
                  {m.content}
                </div>
              ))}
            </div>
          </div>
        )}
      </main>
    </div>
  );
}
