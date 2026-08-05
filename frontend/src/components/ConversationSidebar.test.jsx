import { describe, it, expect, vi, beforeEach } from 'vitest';
import { render, screen, fireEvent, waitFor } from '@testing-library/react';
import '@testing-library/jest-dom';
import ConversationSidebar from './ConversationSidebar.jsx';
import * as api from '../api.js';

describe('ConversationSidebar', () => {
  beforeEach(() => {
    vi.restoreAllMocks();
  });

  it('lista as conversas retornadas pelo backend, mais recente já vem primeiro (ordem do backend)', async () => {
    vi.spyOn(api, 'listarConversas').mockResolvedValue({
      conversas: [
        { id: 'conv_2', titulo: 'Bolo de cenoura', data: '2026-08-04 12:00' },
        { id: 'conv_1', titulo: 'Plano de marketing', data: '2026-08-04 10:00' },
      ],
    });

    render(<ConversationSidebar onSelectConversation={() => {}} onNewConversation={() => {}} />);

    await waitFor(() => expect(screen.getByText('Bolo de cenoura')).toBeInTheDocument());
    const itens = screen.getAllByRole('listitem');
    expect(itens[0]).toHaveTextContent('Bolo de cenoura');
    expect(itens[1]).toHaveTextContent('Plano de marketing');
  });

  it('chama onSelectConversation com o id certo ao clicar num item', async () => {
    vi.spyOn(api, 'listarConversas').mockResolvedValue({
      conversas: [{ id: 'conv_1', titulo: 'Plano de marketing', data: '2026-08-04 10:00' }],
    });
    const onSelect = vi.fn();

    render(<ConversationSidebar onSelectConversation={onSelect} onNewConversation={() => {}} />);

    await waitFor(() => expect(screen.getByText('Plano de marketing')).toBeInTheDocument());
    fireEvent.click(screen.getByText('Plano de marketing'));
    expect(onSelect).toHaveBeenCalledWith('conv_1');
  });

  it('chama onNewConversation ao clicar em "+ Nova conversa"', async () => {
    vi.spyOn(api, 'listarConversas').mockResolvedValue({ conversas: [] });
    const onNew = vi.fn();

    render(<ConversationSidebar onSelectConversation={() => {}} onNewConversation={onNew} />);

    fireEvent.click(screen.getByText('+ Nova conversa'));
    expect(onNew).toHaveBeenCalledTimes(1);
  });

  it('busca por palavra-chave chama a API com o termo digitado (filtra pelo conteúdo salvo)', async () => {
    const spy = vi.spyOn(api, 'listarConversas').mockResolvedValue({ conversas: [] });

    render(<ConversationSidebar onSelectConversation={() => {}} onNewConversation={() => {}} />);

    await waitFor(() => expect(spy).toHaveBeenCalledWith(''));

    fireEvent.change(screen.getByPlaceholderText('Buscar por palavra-chave...'), {
      target: { value: 'orçamento' },
    });

    await waitFor(() => expect(spy).toHaveBeenCalledWith('orçamento'), { timeout: 1000 });
  });

  it('mostra estado vazio quando não há conversas', async () => {
    vi.spyOn(api, 'listarConversas').mockResolvedValue({ conversas: [] });

    render(<ConversationSidebar onSelectConversation={() => {}} onNewConversation={() => {}} />);

    await waitFor(() => expect(screen.getByText('Nenhuma conversa ainda.')).toBeInTheDocument());
  });
});
