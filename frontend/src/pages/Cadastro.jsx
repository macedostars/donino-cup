import { useState } from 'react';
import { solicitarCadastro } from '../api.js';
import './Cadastro.css';

const TEXTO_TERMO =
  'Li e aceito o Termo de Uso, Coleta de Dados e Aceite de Permissões do StarsPolaris. ' +
  'Entendo que meus dados serão processados conforme meu nível de acesso, com segurança ' +
  'criptografada e trilha de auditoria completa.';

export default function Cadastro() {
  const [nome, setNome] = useState('');
  const [email, setEmail] = useState('');
  const [senha, setSenha] = useState('');
  const [termoAceito, setTermoAceito] = useState(false);
  const [enviando, setEnviando] = useState(false);
  const [erro, setErro] = useState(null);
  const [sucesso, setSucesso] = useState(null);

  // Cadastro não conclui sem o checkbox marcado — validado aqui (o botão
  // fica desabilitado) e TAMBÉM no backend (solicitar_cadastro rejeita sem
  // termo_aceito=true), porque o frontend não é a fronteira de confiança.
  const podeEnviar = nome.trim().length >= 2 && email.trim() && senha.length >= 6 && termoAceito;

  async function handleSubmit(e) {
    e.preventDefault();
    if (!podeEnviar) return;
    setErro(null);
    setSucesso(null);
    setEnviando(true);
    try {
      const data = await solicitarCadastro({ nome: nome.trim(), email: email.trim(), senha, termoAceito });
      if (data.ok) {
        setSucesso(data.mensagem || 'Cadastro enviado! Aguarda a aprovação.');
        setNome('');
        setEmail('');
        setSenha('');
        setTermoAceito(false);
      } else {
        setErro(data.erro || 'Não foi possível concluir o cadastro.');
      }
    } catch (e2) {
      setErro(e2.message);
    } finally {
      setEnviando(false);
    }
  }

  return (
    <form className="polaris-cadastro" onSubmit={handleSubmit}>
      <h2>Criar acesso</h2>

      <label>
        Nome
        <input type="text" value={nome} onChange={(e) => setNome(e.target.value)} disabled={enviando} />
      </label>

      <label>
        E-mail
        <input type="email" value={email} onChange={(e) => setEmail(e.target.value)} disabled={enviando} />
      </label>

      <label>
        Senha
        <input type="password" value={senha} onChange={(e) => setSenha(e.target.value)} disabled={enviando} />
      </label>

      <label className="polaris-cadastro-termo">
        <input
          type="checkbox"
          checked={termoAceito}
          onChange={(e) => setTermoAceito(e.target.checked)}
          disabled={enviando}
        />
        <span>
          {TEXTO_TERMO}{' '}
          <a href="/termos" target="_blank" rel="noopener noreferrer">
            Ler o Termo de Uso, Coleta de Dados e Aceite de Permissões
          </a>
          .
        </span>
      </label>

      <button type="submit" disabled={!podeEnviar || enviando}>
        {enviando ? 'Enviando…' : 'Concluir cadastro'}
      </button>

      {erro && <p className="polaris-cadastro-erro">{erro}</p>}
      {sucesso && <p className="polaris-cadastro-sucesso">{sucesso}</p>}
    </form>
  );
}
