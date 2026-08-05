import { useState } from 'react';
import { iniciarTarefa, pausarTarefa, concluirTarefa } from '../api.js';
import './TaskTracker.css';

// Botões Iniciar / Pausar / Concluir na tela de tarefa da pessoa. O
// backend não expõe um "status atual" separado (só os 3 endpoints de
// ação pedidos) — o estado da tarefa em andamento é controlado aqui,
// localmente, a partir das respostas de cada ação.
export default function TaskTracker() {
  const [nomeTarefa, setNomeTarefa] = useState('');
  const [taskId, setTaskId] = useState(null);
  const [status, setStatus] = useState('idle'); // idle | em_andamento | pausada | concluida
  const [erro, setErro] = useState(null);
  const [carregando, setCarregando] = useState(false);

  async function handleIniciar() {
    if (!nomeTarefa.trim()) {
      setErro('Descreve a tarefa antes de iniciar.');
      return;
    }
    setErro(null);
    setCarregando(true);
    try {
      const data = await iniciarTarefa(nomeTarefa.trim());
      if (data.ok) {
        setTaskId(data.id);
        setStatus('em_andamento');
      } else {
        setErro(data.erro || 'Não foi possível iniciar a tarefa.');
      }
    } catch (e) {
      setErro(e.message);
    } finally {
      setCarregando(false);
    }
  }

  async function handlePausar() {
    setErro(null);
    setCarregando(true);
    try {
      const data = await pausarTarefa(taskId);
      if (data.ok) {
        setStatus('pausada');
      } else {
        setErro(data.erro || 'Não foi possível pausar.');
      }
    } catch (e) {
      setErro(e.message);
    } finally {
      setCarregando(false);
    }
  }

  async function handleConcluir() {
    setErro(null);
    setCarregando(true);
    try {
      const data = await concluirTarefa(taskId);
      if (data.ok) {
        setStatus('concluida');
      } else {
        setErro(data.erro || 'Não foi possível concluir.');
      }
    } catch (e) {
      setErro(e.message);
    } finally {
      setCarregando(false);
    }
  }

  function handleNovaTarefa() {
    setNomeTarefa('');
    setTaskId(null);
    setStatus('idle');
    setErro(null);
  }

  return (
    <div className="polaris-task-tracker">
      <h3>Minha tarefa</h3>

      {status === 'idle' && (
        <input
          type="text"
          placeholder="O que você vai fazer?"
          value={nomeTarefa}
          onChange={(e) => setNomeTarefa(e.target.value)}
          disabled={carregando}
        />
      )}

      {status !== 'idle' && (
        <p className="polaris-task-tracker-nome">
          {nomeTarefa} — <span className={`polaris-task-status polaris-task-status-${status}`}>{status}</span>
        </p>
      )}

      <div className="polaris-task-tracker-botoes">
        <button type="button" onClick={handleIniciar} disabled={status !== 'idle' || carregando}>
          Iniciar
        </button>
        <button type="button" onClick={handlePausar} disabled={status !== 'em_andamento' || carregando}>
          Pausar
        </button>
        <button
          type="button"
          onClick={handleConcluir}
          disabled={(status !== 'em_andamento' && status !== 'pausada') || carregando}
        >
          Concluir
        </button>
        {status === 'concluida' && (
          <button type="button" onClick={handleNovaTarefa}>
            Nova tarefa
          </button>
        )}
      </div>

      {erro && <p className="polaris-task-tracker-erro">{erro}</p>}
    </div>
  );
}
