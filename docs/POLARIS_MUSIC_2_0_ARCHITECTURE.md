# Polaris Music 2.0 — Plano Técnico e Arquitetura (Ordem Executiva Master Nº 33)

**Branch:** `feat/polaris-music-2.0` (criada a partir da estável `feat/polaris-music-radio` @ `4a66959`)  
**Produção (`https://starspolaris.com`) e `main`:** Preservadas intactas, sem publicação intermediária.

## 1. Diagnóstico & Reutilização da Arquitetura Atual
- **Preservado e Reutilizado:** `PolarisMusicStore`, `PolarisMusicMiniPlayer`, `catalog_index.json` (`11.475` faixas deduplicadas), `polaris_music_catalog.php`, `polaris_music_br.php`, `polaris_music_radar.php`, `polaris_music_consolidation.php`, `polaris_music_open_sources.php`, `polaris_music_lyrics.php` e `polaris_music_video.php`.
- **Novo Módulo 2.0:** `api/polaris_music_2_0.php` (Biblioteca 2.0 por `user_id` + Recomendações Personalizadas baseadas em histórico real).

## 2. Fases do Roadmap 2.0
1. **Fase 1 (Implementada na `feat/polaris-music-2.0`):**
   - Biblioteca Pessoal 2.0: Playlists Pessoais (criar, excluir, adicionar/remover faixas, tocar), Artistas/Álbuns/Músicas/Rádios Favoritas.
   - Player Global 2.0: Fila interativa (`📋 Fila`), salto direto e remoção de itens da fila.
   - Recomendações Personalizadas baseadas no histórico e gêneros ouvidos pelo usuário (sem popularidade fictícia).
2. **Fase 2 — Discovery e Experiência Brasileira:** Discografias organizadas para Sertanejo, MPB, Samba, Pagode, Forró, Gospel, Funk, Rap/Hip-Hop, Rock, Pop e Regional, preservando versões Ao Vivo, Remaster e Deluxe.
3. **Fase 3 — Vídeos e Letras:** Integração YouTube Data API v3 (`YOUTUBE_API_KEY` no servidor, sem vídeos de demonstração como busca real) + LRCLIB sincronizado (`.lrc`).
4. **Fase 4 — Polaris Radio:** Diretório Radio Browser (12 categorias) com reconexão automática e player contínuo.
5. **Fase 5 — Polaris Intelligence (IA Híbrida):**
   - Motor local determinístico (pesos por gênero/artista no histórico) como fallback gratuito e imediato.
   - Camada opcional de IA conversacional/playlists automáticas via provedor configurável no backend, com limite de cota e sem consumo de créditos pagos sem autorização expressa.

## 3. Rollback
- A branch estável `feat/polaris-music-radio` (`4a66959`) permanece intocada; `git checkout feat/polaris-music-radio` restaura imediatamente o estado de produção.
