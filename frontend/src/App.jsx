import { useState } from 'react';
import ConversationSidebar from './components/ConversationSidebar.jsx';
import TaskTracker from './components/TaskTracker.jsx';
import MeuDesempenho from './pages/MeuDesempenho.jsx';
import MasterTaskPanel from './pages/MasterTaskPanel.jsx';
import Cadastro from './pages/Cadastro.jsx';
import { buscarConversa } from './api.js';
import './App.css';

// App de demonstração — reúne os componentes das 3 partes num shell mínimo
// só pra eles serem visualizáveis/testáveis num navegador. Não é o app
// real de produção (que não existe neste repositório).
const ABAS = ['Conversas', 'Minha tarefa', 'Meu desempenho', 'Painel do Master', 'Cadastro'];

export default function App() {
  const [aba, setAba] = useState('Conversas');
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
    <div className="polaris-app-shell">
      <nav className="polaris-abas">
        {ABAS.map((a) => (
          <button
            key={a}
            type="button"
            className={a === aba ? 'ativa' : ''}
            onClick={() => setAba(a)}
          >
            {a}
          </button>
        ))}
      </nav>

      {aba === 'Conversas' && (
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
      )}

      {aba === 'Minha tarefa' && (
        <main className="polaris-conteudo polaris-conteudo-solo">
          <TaskTracker />
        </main>
      )}

      {aba === 'Meu desempenho' && (
        <main className="polaris-conteudo polaris-conteudo-solo">
          <MeuDesempenho />
        </main>
      )}

      {aba === 'Painel do Master' && (
        <main className="polaris-conteudo polaris-conteudo-solo">
          <MasterTaskPanel />
        </main>
      )}

      {aba === 'Cadastro' && (
        <main className="polaris-conteudo polaris-conteudo-solo">
          <Cadastro />
        </main>
      )}
    </div>
  );
}
