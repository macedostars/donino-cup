# Polaris Backend

Backup versionado do backend PHP que roda em produÃƒÂ§ÃƒÂ£o na HostGator
(domÃƒÂ­nio starspolaris.com/api). Este repositÃƒÂ³rio existe porque o
cÃƒÂ³digo estava rodando no servidor sem nenhum controle de versÃƒÂ£o.

## ConteÃƒÂºdo

- `polaris.php` Ã¢â‚¬â€ arquivo principal do backend
- `backup.php` Ã¢â‚¬â€ script de backup
- `conectores.php` Ã¢â‚¬â€ conectores do sistema
- `conector-worker.php` Ã¢â‚¬â€ worker de conectores
- `config-referencia-completo.php` Ã¢â‚¬â€ referÃƒÂªncia de configuraÃƒÂ§ÃƒÂ£o
- `error_log` Ã¢â‚¬â€ log de erros capturado no momento do backup

## Importante

- Este ÃƒÂ© um **backup de referÃƒÂªncia**, nÃƒÂ£o um deploy automatizado Ã¢â‚¬â€
  mudanÃƒÂ§as aqui nÃƒÂ£o refletem no servidor sozinhas, e mudanÃƒÂ§as no
  servidor nÃƒÂ£o entram aqui sozinhas.
- Segredos e credenciais (pasta `polaris-secrets` da hospedagem)
  **nÃƒÂ£o estÃƒÂ£o neste repositÃƒÂ³rio** e nÃƒÂ£o devem ser adicionados aqui.
- Snapshot feito em 03/08/2026 a partir do servidor de produÃƒÂ§ÃƒÂ£o.

## Front oficial (index.html)

- O `index.html` da raiz ÃƒÂ© a **fonte oficial do front** em produÃƒÂ§ÃƒÂ£o. Foi validado na bancada em 12/11/2026 e estÃƒÂ¡ versionado exatamente como estava: sem rebuild.
- **Hash oficial do index.html da raiz (sha256):** `09a044cafeb8a7f42a3352927a1206ac23487619b01a1eea482489346570f95c` Ã‚Â· 1.442.080 bytes. O teste `tests/versao_build_test.sh` compara o arquivo com este hash.
- Ele **nÃƒÂ£o** ÃƒÂ© gerado a partir de `index-integrado.html`. O build desse arquivo grava em `build/index.html` (pasta ignorada pelo git) e nÃƒÂ£o substitui o oficial. Fica fora do caminho de produÃƒÂ§ÃƒÂ£o atÃƒÂ© decisÃƒÂ£o do dono.
- O `index.html` da raiz ÃƒÂ© versionado normalmente. A regra `/index.html` do `.gitignore` foi removida nesta branch (decisÃƒÂ£o do dono). As regras `vendor/` e `node_modules/` continuam.
- **DependÃƒÂªncias locais, nÃƒÂ£o versionadas.** O `index.html` carrega cinco arquivos de `vendor/`. A pasta continua no `.gitignore` (linha 12) e nÃƒÂ£o vai para o git. O `ferramentas/montar-pacote.js` nÃƒÂ£o inclui essa pasta: em produÃƒÂ§ÃƒÂ£o ela precisa estar no servidor. VersÃƒÂ£o lida do cabeÃƒÂ§alho de cada arquivo; onde o cabeÃƒÂ§alho nÃƒÂ£o traz versÃƒÂ£o, estÃƒÂ¡ registrado como "nÃƒÂ£o identificada".

  | Arquivo | VersÃƒÂ£o (cabeÃƒÂ§alho) | sha256 |
  |---|---|---|
  | `vendor/react.js` | nÃƒÂ£o identificada | `d949f1c3687aedadcedac85261865f29b17cd273997e7f6b2bfc53b2f9d4c4dd` |
  | `vendor/react-dom.js` | nÃƒÂ£o identificada | `35f4f974f4b2bcd44da73963347f8952e341f83909e4498227d4e26b98f66f0d` |
  | `vendor/leaflet.js` | Leaflet 1.9.4 | `db49d009c841f5ca34a888c96511ae936fd9f5533e90d8b2c4d57596f4e5641a` |
  | `vendor/hls.js` | nÃƒÂ£o identificada | `e5753b10fc65eae35f21883e684d22c43ce66de968d35166792585b9b8a3f1a2` |
  | `vendor/socket.io.js` | Socket.IO v4.7.5 | `73eba16bc895fdfa454e27ecb80def31ede8d861f99e175ff93b110eabec044f` |

- Testes do front: `tests/versao_build_test.sh` confere o hash da raiz com o hash registrado acima. `tests/painel_glass_test.sh` confere se `build/index.html` (gerado por `npm run build`, pasta ignorada) estÃƒÂ¡ em dia com `index-integrado.html`.
- **MigraÃƒÂ§ÃƒÂµes do Growth (`growth/migracoes/`).** Ordem: `001_community_core.sql` Ã¢â€ â€™ `002_diretor.sql` Ã¢â€ â€™ `003_inteligencia.sql` Ã¢â€ â€™ `004_distribuicao.sql` Ã¢â€ â€™ `005_comercio.sql` Ã¢â€ â€™ `006_criadores.sql` Ã¢â€ â€™ `007_receita.sql`. A aplicaÃƒÂ§ÃƒÂ£o ÃƒÂ© **manual**, no momento do deploy do Growth. O `900_desfazer.sql` **nunca roda em produÃƒÂ§ÃƒÂ£o**: ele remove as tabelas `cg_*` e serve sÃƒÂ³ para homologaÃƒÂ§ÃƒÂ£o.
