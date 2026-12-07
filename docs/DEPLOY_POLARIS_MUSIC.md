# Guia de Implantação Controlada e Rollback — Polaris Music & Radio Network

**Branch:** `feat/polaris-music-radio` | **Commit base:** `c8375e1`

## 1. Pacote de Implantação (Arquivos)
- `index.html` (integração no menu principal e montagem do `PolarisMusicMiniPlayer`)
- `polaris-music.css`
- `polaris-music.js`
- `api/polaris_music.php`
- `api/polaris_music_config.php`
- `deploy/polaris_music_preflight.php`
- `docs/POLARIS_MUSIC_DOCUMENTATION.md`

## 2. Pré-requisitos do Servidor Linux/PHP
- PHP `8.1+` (recomendado `8.3`) com extensões `curl`, `openssl`, `json`.
- CA bundle do sistema operacional atualizado (`/etc/ssl/certs/ca-certificates.crt` ou equivalente).
- Permissão de escrita para o usuário do servidor web (`www-data` / `nginx`) em `data/polaris_music/`.
- Variáveis de ambiente no servidor (sem segredos no GitHub):
  - `JAMENDO_CLIENT_ID` (opcional)
  - `RADIOBROWSER_BASE` (opcional; padrão `https://de1.api.radio-browser.info/json`)

## 3. Procedimento de Implantação Controlada
1. **Backup:** `cp index.html index.html.bak.$(date +%F_%H%M%S)`
2. **Deploy dos arquivos** da branch `feat/polaris-music-radio` (sem merge na `main`).
3. **Permissões:** `mkdir -p data/polaris_music/cache && chown -R www-data:www-data data/polaris_music`
4. **Preflight:** `php deploy/polaris_music_preflight.php` (confirmar `ok: true` em `https_itunes` e `https_radiobrowser`).
5. **Homologação:** Login no `index.html`, abrir `Polaris Music`, testar pesquisa iTunes, 3 rádios reais e persistência do mini-player.

## 4. Procedimento de Rollback
1. Restaurar `index.html`: `mv index.html.bak.<timestamp> index.html`
2. Remover os arquivos novos do módulo (`polaris-music.css`, `polaris-music.js`, `api/polaris_music.php`, `api/polaris_music_config.php`) ou executar `git checkout <commit_anterior>`.
