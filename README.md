# Polaris Backend

Backup versionado do backend PHP que roda em produção na HostGator
(domínio starspolaris.com/api). Este repositório existe porque o
código estava rodando no servidor sem nenhum controle de versão.

## Conteúdo

- `polaris.php` — arquivo principal do backend
- `backup.php` — script de backup
- `conectores.php` — conectores do sistema
- `conector-worker.php` — worker de conectores
- `config-referencia-completo.php` — referência de configuração
- `error_log` — log de erros capturado no momento do backup

## Importante

- Este é um **backup de referência**, não um deploy automatizado —
  mudanças aqui não refletem no servidor sozinhas, e mudanças no
  servidor não entram aqui sozinhas.
- Segredos e credenciais (pasta `polaris-secrets` da hospedagem)
  **não estão neste repositório** e não devem ser adicionados aqui.
- Snapshot feito em 03/08/2026 a partir do servidor de produção.

## Front oficial (index.html)

- O `index.html` da raiz é a **fonte oficial do front** em produção. Foi validado na bancada em 12/11/2026 e está versionado exatamente como estava: sem rebuild.
- sha256: `63bc6efde87f3c9e9ab3595e4e3d6bf68782891e98c064b6d08d6d32ae6e9160` · 1.442.080 bytes.
- Ele **não** é gerado a partir de `index-integrado.html`. O build desse arquivo grava em `build/index.html` (pasta ignorada pelo git) e não substitui o oficial. Fica fora do caminho de produção até decisão do dono.
- O `.gitignore` ignora `/index.html` (regra de artefato de build). O arquivo foi versionado com `git add -f`; a regra não foi alterada.
- Dependências locais: o `index.html` carrega `vendor/react.js`, `vendor/react-dom.js`, `vendor/leaflet.js`, `vendor/hls.js` e `vendor/socket.io.js`. A pasta `vendor/` está no `.gitignore` e não está no git. O pacote de `ferramentas/montar-pacote.js` não inclui essa pasta: em produção ela precisa estar no servidor.
- Testes que comparam o `index.html` da raiz com o build (`tests/versao_build_test.sh`, `tests/painel_glass_test.sh`) vão falhar nesta branch enquanto a decisão não for tomada.
