# Dossiê Comercial B2B — Polaris Music (Macedo Stars)

**Projeto:** Stars Polaris  
**Módulo:** Polaris Music  
**Data de referência:** 2026-12-09  
**Status:** Preparação comercial (sem contratação ativa)

## 1. Apresentação Institucional
O **Polaris Music** é o módulo de streaming musical, rádio ao vivo e videoclipes integrado nativamente ao ecossistema **Stars Polaris** (desenvolvido pela **Macedo Stars**), operando em arquitetura web responsiva (desktop, tablet e mobile) com player global persistente.

## 2. Modelo de Negócio Previsto
- **Camada Gratuita:** Streaming de conteúdo autorizado, rádios abertas e descoberta musical, com espaço para publicidade identificada e autorizada.
- **Camada Premium (Futura / Condicionada a Licenças):** Assinatura paga com catálogo completo comercialmente licenciado (`commercial_verified`), condicionada à homologação financeira no *Polaris Revenue* e contratos B2B vigentes.
- **Ecossistema Independente:** Parcerias diretas com artistas, selos e emissoras próprias.

## 3. Mercados, Territórios e Projeções
- **Território Inicial Prioritário:** Brasil (conteúdo nacional e internacional com liberação territorial BR).
- **Expansão Prevista:** América Latina e mercados internacionais, respeitando estritamente o filtro territorial (`territory_restricted`) por faixa/contrato.
- **Estimativas de Consumo:** *Projeção de fase inicial* — métricas reais de usuários ativos, streams mensais e receita serão medidas somente após abertura comercial em produção; não há faturamento ou audiência histórica declarada neste dossiê.

## 4. Metas de Catálogo e Direitos
- **Meta de Catálogo:** `100.000` músicas únicas indexadas (com horizonte de escala para `1.000.000`).
- **Meta Comercial:** `50.000` faixas com classificação estrita **`commercial_verified`** (contrato assinado e escopo validado).

## 5. Requisitos Técnicos, Relatórios e Homologação
- **API & Streaming:** REST/JSON com autenticação server-to-server (OAuth/API Key exclusivamente no backend), metadados normalizados com **ISRC**, capas HD e URLs de stream seguras (HTTPS/HLS/MP3/AAC).
- **Relatórios & Royalties:** Registro granular de execuções por faixa, ISRC, usuário/sessão e país para prestação de contas (DSR / DDEX).
- **Proteção Territorial:** Bloqueio automático (`territory_restricted`) fora dos países contratados.
- **Homologação Prévia:** Disponibilização de ambiente *sandbox* em `https://homolog.starspolaris.com` antes da entrada em produção.
