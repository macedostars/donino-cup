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
- **Hash oficial do index.html da raiz (sha256):** `63bc6efde87f3c9e9ab3595e4e3d6bf68782891e98c064b6d08d6d32ae6e9160` · 1.442.080 bytes. O teste `tests/versao_build_test.sh` compara o arquivo com este hash.
- Ele **não** é gerado a partir de `index-integrado.html`. O build desse arquivo grava em `build/index.html` (pasta ignorada pelo git) e não substitui o oficial. Fica fora do caminho de produção até decisão do dono.
- O `index.html` da raiz é versionado normalmente. A regra `/index.html` do `.gitignore` foi removida nesta branch (decisão do dono). As regras `vendor/` e `node_modules/` continuam.
- **Dependências locais, não versionadas.** O `index.html` carrega cinco arquivos de `vendor/`. A pasta continua no `.gitignore` (linha 12) e não vai para o git. O `ferramentas/montar-pacote.js` não inclui essa pasta: em produção ela precisa estar no servidor. Versão lida do cabeçalho de cada arquivo; onde o cabeçalho não traz versão, está registrado como "não identificada".

  | Arquivo | Versão (cabeçalho) | sha256 |
  |---|---|---|
  | `vendor/react.js` | não identificada | `d949f1c3687aedadcedac85261865f29b17cd273997e7f6b2bfc53b2f9d4c4dd` |
  | `vendor/react-dom.js` | não identificada | `35f4f974f4b2bcd44da73963347f8952e341f83909e4498227d4e26b98f66f0d` |
  | `vendor/leaflet.js` | Leaflet 1.9.4 | `db49d009c841f5ca34a888c96511ae936fd9f5533e90d8b2c4d57596f4e5641a` |
  | `vendor/hls.js` | não identificada | `e5753b10fc65eae35f21883e684d22c43ce66de968d35166792585b9b8a3f1a2` |
  | `vendor/socket.io.js` | Socket.IO v4.7.5 | `73eba16bc895fdfa454e27ecb80def31ede8d861f99e175ff93b110eabec044f` |

- Testes do front: `tests/versao_build_test.sh` confere o hash da raiz com o hash registrado acima. `tests/painel_glass_test.sh` confere se `build/index.html` (gerado por `npm run build`, pasta ignorada) está em dia com `index-integrado.html`.
- **Migrações do Growth (`growth/migracoes/`).** Ordem: `001_community_core.sql` → `002_diretor.sql` → `003_inteligencia.sql` → `004_distribuicao.sql` → `005_comercio.sql` → `006_criadores.sql` → `007_receita.sql`. A aplicação é **manual**, no momento do deploy do Growth. O `900_desfazer.sql` **nunca roda em produção**: ele remove as tabelas `cg_*` e serve só para homologação.
