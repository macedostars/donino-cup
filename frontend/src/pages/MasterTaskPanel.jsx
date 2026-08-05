import { useEffect, useState } from 'react';
import { tarefasPainel } from '../api.js';
import './MasterTaskPanel.css';

// Painel de tarefas de todas as pessoas — só o Master Admin vê dados aqui
// de verdade. O sigilo é garantido pelo BACKEND (quem não é Master recebe
// {tarefas: []}, sem distinção de erro) — este componente não tenta
// replicar controle de acesso no frontend, só exibe o que o servidor
// mandar. A tela em si só deveria ficar acessível/linkada pro Master no
// menu do app real; aqui ela é só o componente isolado.
export default function MasterTaskPanel() {
  const [tarefas, setTarefas] = useState([]);
  const [carregando, setCarregando] = useState(true);
  const [erro, setErro] = useState(null);

  useEffect(() => {
    tarefasPainel()
      .then((data) => setTarefas(data.tarefas || []))
      .catch((e) => setErro(e.message))
      .finally(() => setCarregando(false));
  }, []);

  if (carregando) return <p>Carregando…</p>;
  if (erro) return <p className="polaris-master-painel-erro">{erro}</p>;

  return (
    <div className="polaris-master-painel">
      <h2>Painel de tarefas</h2>
      {tarefas.length === 0 && <p>Nenhuma tarefa registrada.</p>}
      {tarefas.length > 0 && (
        <table>
          <thead>
            <tr>
              <th>Pessoa</th>
              <th>Tarefa</th>
              <th>Status</th>
              <th>Tempo total</th>
            </tr>
          </thead>
          <tbody>
            {tarefas.map((t) => (
              <tr key={t.id}>
                <td>{t.pessoa}</td>
                <td>{t.tarefa}</td>
                <td>{t.status}</td>
                <td>{t.tempo_total_formatado}</td>
              </tr>
            ))}
          </tbody>
        </table>
      )}
    </div>
  );
}
