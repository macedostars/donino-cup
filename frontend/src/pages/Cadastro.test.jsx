import { describe, it, expect, vi, beforeEach } from 'vitest';
import { render, screen, fireEvent, waitFor } from '@testing-library/react';
import '@testing-library/jest-dom';
import Cadastro from './Cadastro.jsx';
import * as api from '../api.js';

function preencherCampos() {
  fireEvent.change(screen.getByLabelText('Nome'), { target: { value: 'Bruno Teste' } });
  fireEvent.change(screen.getByLabelText('E-mail'), { target: { value: 'bruno@example.com' } });
  fireEvent.change(screen.getByLabelText('Senha'), { target: { value: 'senha123' } });
}

describe('Cadastro', () => {
  beforeEach(() => {
    vi.restoreAllMocks();
  });

  it('botão de concluir cadastro fica desabilitado sem o checkbox marcado', () => {
    render(<Cadastro />);
    preencherCampos();
    expect(screen.getByText('Concluir cadastro')).toBeDisabled();
  });

  it('marcar o checkbox habilita o botão (com os outros campos preenchidos)', () => {
    render(<Cadastro />);
    preencherCampos();
    fireEvent.click(screen.getByRole('checkbox'));
    expect(screen.getByText('Concluir cadastro')).not.toBeDisabled();
  });

  it('o texto do checkbox linka para /termos', () => {
    render(<Cadastro />);
    const link = screen.getByText('Ler o Termo de Uso, Coleta de Dados e Aceite de Permissões');
    expect(link).toHaveAttribute('href', '/termos');
  });

  it('mostra o texto exato de aceite pedido', () => {
    render(<Cadastro />);
    expect(
      screen.getByText(/Li e aceito o Termo de Uso, Coleta de Dados e Aceite de Permissões do StarsPolaris/)
    ).toBeInTheDocument();
    expect(
      screen.getByText(/meus dados serão processados conforme meu nível de acesso, com segurança criptografada e trilha de auditoria completa/)
    ).toBeInTheDocument();
  });

  it('envia termo_aceito:true pra API só quando o checkbox está marcado, e mostra sucesso', async () => {
    const spy = vi.spyOn(api, 'solicitarCadastro').mockResolvedValue({ ok: true, mensagem: 'Cadastro enviado! Aguarda a aprovação.' });

    render(<Cadastro />);
    preencherCampos();
    fireEvent.click(screen.getByRole('checkbox'));
    fireEvent.click(screen.getByText('Concluir cadastro'));

    await waitFor(() =>
      expect(spy).toHaveBeenCalledWith({
        nome: 'Bruno Teste',
        email: 'bruno@example.com',
        senha: 'senha123',
        termoAceito: true,
      })
    );
    await waitFor(() => expect(screen.getByText('Cadastro enviado! Aguarda a aprovação.')).toBeInTheDocument());
  });

  it('mostra o erro do backend quando o cadastro falha (ex.: e-mail duplicado)', async () => {
    vi.spyOn(api, 'solicitarCadastro').mockResolvedValue({ ok: false, erro: 'Já existe um cadastro com esse e-mail.' });

    render(<Cadastro />);
    preencherCampos();
    fireEvent.click(screen.getByRole('checkbox'));
    fireEvent.click(screen.getByText('Concluir cadastro'));

    await waitFor(() => expect(screen.getByText('Já existe um cadastro com esse e-mail.')).toBeInTheDocument());
  });
});
