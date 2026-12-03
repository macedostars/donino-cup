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

- O `index.html` da raiz é a **fonte oficial do front** em produção. Validado na bancada em 12/11/2026; desde 18/11/2026 o oficial é a versão do commit 3538137, compilada do `index-integrado.html`.
- **Hash oficial do index.html da raiz (sha256):** `4c6ede6375140200016ae6826b07eae4dc1541339cb8391f295cd9906fcbf424` · 1.510.992 bytes (03/12/2026: estrelas de fundo do portal se movendo devagar; antes, `d23af0ecc4c42630c209eb05ecce7d206d55df613d06d1f0b4c67358304dadb0` com 1.510.984 bytes (03/12/2026: carrossel do portal com chão luminoso, reflexo nos cartões e cartões um pouco mais altos; antes, `a5bf8eaaaf6f7f23fe94dbe0157cdd806770774f138e7379aa151465d5527f0c` com 1.510.979 bytes (28/11/2026: Mart com cara de marketplace, vitrine clara, cards brancos, preço em destaque, frete em verde, botão amarelo e fundo cinza atrás das fotos; antes, `1ad70a7f…` com 1.510.976 bytes; `535d42df…` com 1.508.270 bytes (26/11/2026: Central Master e guias sem jargão, abas com nomes claros; antes, `cf14ab77…` com telas de administração sem jargão e painel executivo que cabe no celular; antes, `7cae8c70…` com Núcleo (ícone de ajustes, data, áudio) e login; antes, `e0d25706…` com Chamadas, Live Location, Auditoria e saldo em reais; antes, `a46dd4f3…` com a lista de telas refeita; antes, `4434231f…` com as telas do app sem emoji e títulos sem jargão; antes, `f4f576ff…` com as versões novas do portal e das telas dos módulos; antes, `a157c05c…` com a Community do app com abas compactas e ícones de traço; antes, `3f71f761…` com o Polaris Bank e o Polaris Mart refeitos no mesmo desenho, sem desconto/nota/parcela inventados, módulos em tela cheia e o CSS do app inteiro no compilado; antes, `87e50be7…` de 25/11 com o Mart estilo Mercado Livre editado direto no index.html — mudança de front vai em `index-depois.html`/`index-integrado.html` e depois compila; antes, `2375c01a…` com fotos e vídeo no Mart). O teste `tests/versao_build_test.sh` compara o arquivo com este hash.
- Desde o commit 3538137 ele é **idêntico, byte a byte, ao `index-integrado.html` compilado** (`node ferramentas/compilar-index.js index-integrado.html build/index.html` gera o mesmo hash). O hash anterior (`a185afdb…`, de 12/11/2026) ficou para trás depois de três commits intencionais no front (60221d9, c7761e7, 3538137). Ao mudar o front: compile, copie para a raiz e atualize o hash acima no mesmo commit.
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
