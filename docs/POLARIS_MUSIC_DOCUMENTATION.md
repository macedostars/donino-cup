# Polaris Music & Polaris Radio Network — Documentação Técnica e Homologação

**Projeto:** Stars Polaris  
**Módulo:** Polaris Music & Polaris Radio Network  
**Branch:** `feat/polaris-music-radio`  
**Versão:** 4.0.0

## 1. Arquitetura Implementada
- **Backend (`api/polaris_music.php`, `api/polaris_music_config.php`)**:
  - Catálogo musical autorizado: Acervo Independente Macedo Stars (`indie_tracks.json`), iTunes Search API (prévias oficiais de 30s) e Jamendo API v3 (quando `JAMENDO_CLIENT_ID` configurado via variável de ambiente).
  - **Polaris Radio Network**: Integração com Radio Browser API cobrindo as 12 categorias oficiais (`Brasil`, `Internacional`, `Sertanejo`, `Gospel`, `Pop`, `Rock`, `Eletrônica`, `Samba e pagode`, `Notícias`, `Cultura`, `Regional`, `Independentes`).
  - **Emissoras Próprias**: Cadastro e gestão de emissoras da Macedo Stars (`own_stations.json`) com status honesto (`Planejado (Sem servidor ativo)` quando sem servidor de áudio).
  - **Segurança de Streams**: `validate_stream_url()` bloqueia protocolos inseguros (`file://`, `javascript:`, `data:`), `localhost` e faixas de IP privadas/reservadas (proteção SSRF).
  - **Cache de Metadados**: Cache em disco com TTL configurável (`data/polaris_music/cache`).
- **Frontend (`polaris-music.js`, `polaris-music.css`, `index.html`)**:
  - Interface Premium Experience 4.0 com Glassmorphism, suporte a tema escuro e claro, layout responsivo.
  - Player Global Persistente (`PolarisMusicMiniPlayer`) + Player Expandido, mantendo reprodução contínua durante a navegação no Stars Polaris, com separação clara entre modo Música e modo Rádio (badge `AO VIVO` e reconexão automática).

## 2. Configuração de APIs e Variáveis de Ambiente
Nenhuma chave é armazenada no código-fonte. Configure no servidor:
- `JAMENDO_CLIENT_ID` (opcional): habilita busca estendida de faixas Creative Commons no Jamendo.
- `RADIOBROWSER_BASE` (opcional): padrão `https://de1.api.radio-browser.info/json`.

## 3. Testes e Evidências de Homologação
- `php -l api/polaris_music_config.php` — Sem erros de sintaxe.
- `php -l api/polaris_music.php` — Sem erros de sintaxe.
- `node --check polaris-music.js` — Sem erros de sintaxe.
- `php tests/test_polaris_music.php` — `Config OK`.

## 4. Funcionalidades Concluídas vs. Pendentes
- **Concluídas**: Catálogo autorizado, pesquisa musical, envio de faixas independentes, diretório de rádios com 12 categorias, player global contínuo com reconexão automática, favoritos, biblioteca, painel de emissoras próprias, integração ao menu principal do Stars Polaris.
- **Planejadas (dependem de infraestrutura externa)**: Servidor próprio de streaming Icecast/HLS para transmissões ao vivo das emissoras próprias e integração financeira homologada para planos pagos.

## 5. Instruções de Implantação
1. Garantir permissão de escrita em `data/polaris_music/` para o usuário do servidor web (PHP 8.1+).
2. Definir `JAMENDO_CLIENT_ID` no ambiente caso deseje habilitar o provedor Jamendo.
3. Fazer merge da branch `feat/polaris-music-radio` após revisão e homologação.
