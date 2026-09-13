import { Injectable } from '@nestjs/common';

// URL do polaris.php na HostGator — mesma variável de ambiente que os
// outros serviços Node do ecossistema (Jogos, Live Location) já usam
// pra falar com o PHP. Configure em .env: POLARIS_PHP_URL=https://starspolaris.com/api/polaris.php
const POLARIS_PHP_URL = process.env.POLARIS_PHP_URL || 'https://starspolaris.com/api/polaris.php';

export interface AcessoChamadas {
  ok: boolean;
  nome?: string;
  slug?: string;
  erro?: string;
}

export interface PessoaChamavel {
  slug: string;
  nome: string;
  admin: boolean;
  online: boolean;
}

@Injectable()
export class PolarisAuthService {
  /**
   * Confirma com o polaris.php que o token é válido e que a pessoa tem
   * a área 'chamadas' liberada. Chamado a cada conexão de socket nova
   * (não a cada evento de sinalização — isso já ficaria caro demais na
   * HostGator, é por isso que o token some junto quando a conexão
   * websocket é estabelecida e fica em memória no processo Node).
   */
  async verificarAcesso(token: string): Promise<AcessoChamadas> {
    if (!token) return { ok: false, erro: 'token ausente' };
    try {
      const resp = await fetch(POLARIS_PHP_URL, {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json',
          'X-Polaris-Token': token,
        },
        body: JSON.stringify({ acao: 'chamada_verificar_acesso' }),
      });
      const data = (await resp.json()) as AcessoChamadas;
      return data;
    } catch (e) {
      return { ok: false, erro: 'Falha ao validar token com o Polaris.' };
    }
  }

  /**
   * Busca a lista de pessoas que o usuário logado pode chamar
   * (admin + demais usuários com a área 'chamadas'), repassando o
   * mesmo token pro polaris.php responder o de sempre.
   */
  async listarPessoas(token: string): Promise<PessoaChamavel[]> {
    try {
      const resp = await fetch(POLARIS_PHP_URL, {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json',
          'X-Polaris-Token': token,
        },
        body: JSON.stringify({ acao: 'chamada_listar_pessoas' }),
      });
      const data = (await resp.json()) as { pessoas?: PessoaChamavel[] };
      return data.pessoas || [];
    } catch (e) {
      return [];
    }
  }
}
