import { describe, it, expect, vi, beforeEach } from 'vitest';
import { render, screen, waitFor } from '@testing-library/react';
import '@testing-library/jest-dom';
import MeuDesempenho from './MeuDesempenho.jsx';
import * as api from '../api.js';

describe('MeuDesempenho', () => {
  beforeEach(() => {
    vi.restoreAllMocks();
  });

  it('mostra o resumo de tarefas (conectado ao rastreamento) junto com os registros manuais', async () => {
    vi.spyOn(api, 'verRanking').mockResolvedValue({
      registros: [{ titulo: 'Vendas de julho', metrica: 'reais', valor: '12000', data: '2026-07-31', ts: 1 }],
      resumo_tarefas: {
        tarefas_concluidas: 5,
        tarefas_em_aberto: 1,
        tempo_total_segundos: 5400,
        tempo_total_formatado: '1h30m',
      },
    });

    render(<MeuDesempenho />);

    await waitFor(() => expect(screen.getByText('1h30m')).toBeInTheDocument());
    expect(screen.getByText('5')).toBeInTheDocument();
    expect(screen.getByText('tarefas concluídas')).toBeInTheDocument();
    expect(screen.getByText(/Vendas de julho/)).toBeInTheDocument();
  });
});
