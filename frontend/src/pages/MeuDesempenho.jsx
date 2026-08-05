import { useEffect, useState } from 'react';
import { verRanking } from '../api.js';
import './MeuDesempenho.css';

// "Meu desempenho" já existia no backend como registro manual e livre
// (título/métrica/valor). Agora ver_ranking também devolve um
// "resumo_tarefas" calculado a partir do rastreamento de tarefa — esta
// tela mostra os dois juntos.
export default function MeuDesempenho() {
  const [registros, setRegistros] = useState([]);
  const [resumoTarefas, setResumoTarefas] = useState(null);
  const [carregando, setCarregando] = useState(true);
  const [erro, setErro] = useState(null);

  useEffect(() => {
    verRanking()
      .then((data) => {
        setRegistros(data.registros || []);
        setResumoTarefas(data.resumo_tarefas || null);
      })
      .catch((e) => setErro(e.message))
      .finally(() => setCarregando(false));
  }, []);

  if (carregando) return <p>Carregando…</p>;
  if (erro) return <p className="polaris-desempenho-erro">{erro}</p>;

  return (
    <div className="polaris-desempenho">
      <h2>Meu desempenho</h2>

      {resumoTarefas && (
        <div className="polaris-desempenho-resumo">
          <div>
            <span className="polaris-desempenho-numero">{resumoTarefas.tarefas_concluidas}</span>
            <span>tarefas concluídas</span>
          </div>
          <div>
            <span className="polaris-desempenho-numero">{resumoTarefas.tarefas_em_aberto}</span>
            <span>em aberto</span>
          </div>
          <div>
            <span className="polaris-desempenho-numero">{resumoTarefas.tempo_total_formatado}</span>
            <span>tempo total trabalhado</span>
          </div>
        </div>
      )}

      <h3>Registros</h3>
      {registros.length === 0 && <p>Nenhum registro ainda.</p>}
      <ul className="polaris-desempenho-lista">
        {registros.map((r) => (
          <li key={r.ts}>
            <strong>{r.titulo}</strong> — {r.valor} {r.metrica} ({r.data})
          </li>
        ))}
      </ul>
    </div>
  );
}
