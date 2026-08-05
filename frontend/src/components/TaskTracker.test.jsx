import { describe, it, expect, vi, beforeEach } from 'vitest';
import { render, screen, fireEvent, waitFor } from '@testing-library/react';
import '@testing-library/jest-dom';
import TaskTracker from './TaskTracker.jsx';
import * as api from '../api.js';

describe('TaskTracker', () => {
  beforeEach(() => {
    vi.restoreAllMocks();
  });

  it('só permite Iniciar no começo; Pausar e Concluir vêm desabilitados', () => {
    render(<TaskTracker />);
    expect(screen.getByText('Iniciar')).not.toBeDisabled();
    expect(screen.getByText('Pausar')).toBeDisabled();
    expect(screen.getByText('Concluir')).toBeDisabled();
  });

  it('não inicia sem descrever a tarefa', () => {
    render(<TaskTracker />);
    fireEvent.click(screen.getByText('Iniciar'));
    expect(screen.getByText('Descreve a tarefa antes de iniciar.')).toBeInTheDocument();
  });

  it('fluxo completo: Iniciar -> Pausar -> Concluir chama a API na ordem certa', async () => {
    const spyIniciar = vi.spyOn(api, 'iniciarTarefa').mockResolvedValue({ ok: true, id: 'task_1' });
    const spyPausar = vi.spyOn(api, 'pausarTarefa').mockResolvedValue({ ok: true });
    const spyConcluir = vi.spyOn(api, 'concluirTarefa').mockResolvedValue({ ok: true });

    render(<TaskTracker />);

    fireEvent.change(screen.getByPlaceholderText('O que você vai fazer?'), {
      target: { value: 'Organizar estoque' },
    });
    fireEvent.click(screen.getByText('Iniciar'));
    await waitFor(() => expect(spyIniciar).toHaveBeenCalledWith('Organizar estoque'));
    await waitFor(() => expect(screen.getByText('em_andamento')).toBeInTheDocument());

    expect(screen.getByText('Pausar')).not.toBeDisabled();
    fireEvent.click(screen.getByText('Pausar'));
    await waitFor(() => expect(spyPausar).toHaveBeenCalledWith('task_1'));
    await waitFor(() => expect(screen.getByText('pausada')).toBeInTheDocument());

    fireEvent.click(screen.getByText('Concluir'));
    await waitFor(() => expect(spyConcluir).toHaveBeenCalledWith('task_1'));
    await waitFor(() => expect(screen.getByText('concluida')).toBeInTheDocument());
  });

  it('mostra erro do backend quando a ação falha', async () => {
    vi.spyOn(api, 'iniciarTarefa').mockResolvedValue({ ok: false, erro: 'Descreve a tarefa antes de iniciar.' });

    render(<TaskTracker />);
    fireEvent.change(screen.getByPlaceholderText('O que você vai fazer?'), { target: { value: 'x' } });
    fireEvent.click(screen.getByText('Iniciar'));

    await waitFor(() => expect(screen.getByText('Descreve a tarefa antes de iniciar.')).toBeInTheDocument());
  });
});
