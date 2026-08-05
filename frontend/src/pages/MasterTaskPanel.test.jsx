import { describe, it, expect, vi, beforeEach } from 'vitest';
import { render, screen, waitFor } from '@testing-library/react';
import '@testing-library/jest-dom';
import MasterTaskPanel from './MasterTaskPanel.jsx';
import * as api from '../api.js';

describe('MasterTaskPanel', () => {
  beforeEach(() => {
    vi.restoreAllMocks();
  });

  it('mostra a tabela com pessoa, tarefa, status e tempo total quando é Master', async () => {
    vi.spyOn(api, 'tarefasPainel').mockResolvedValue({
      tarefas: [
        { id: 't1', pessoa: 'Luiz', tarefa: 'Organizar estoque', status: 'concluida', tempo_total_formatado: '1h30m' },
      ],
    });

    render(<MasterTaskPanel />);

    await waitFor(() => expect(screen.getByText('Luiz')).toBeInTheDocument());
    expect(screen.getByText('Organizar estoque')).toBeInTheDocument();
    expect(screen.getByText('1h30m')).toBeInTheDocument();
  });

  it('mostra "Nenhuma tarefa registrada" quando o backend devolve lista vazia (caso de quem não é Master)', async () => {
    // Simula exatamente a resposta que o backend dá pra usuário comum ou
    // admin comum: {tarefas: []} — o frontend não distingue "sem
    // permissão" de "sem dados", porque o backend não distingue também
    // (sigilo).
    vi.spyOn(api, 'tarefasPainel').mockResolvedValue({ tarefas: [] });

    render(<MasterTaskPanel />);

    await waitFor(() => expect(screen.getByText('Nenhuma tarefa registrada.')).toBeInTheDocument());
  });
});
