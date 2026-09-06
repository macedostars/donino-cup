# O estado do Polaris: onde mora hoje, e como sai daqui

O `polaris.php` guarda tudo em arquivo JSON. Não é gambiarra — funciona bem
na escala de hoje, é fácil de inspecionar e não depende de serviço nenhum
no ar. Mas é o teto, e é o que quebra numa migração para nuvem com mais de
uma instância rodando ao mesmo tempo: cada instância teria o seu próprio
disco, e o saldo de pontos de uma não existiria para a outra.

Este documento é o mapa para o dia dessa troca.

## O que mudou: de quarenta portas para três

Antes, cada domínio abria e gravava o seu arquivo por conta própria —
dezoito pares de `ler_`/`salvar_` mais umas quarenta aberturas soltas no
meio dos tratadores. Trocar arquivo por banco significaria caçar cada uma
dessas quase sessenta linhas em 6.500, e esquecer uma seria fácil. Pior:
esquecer uma não dá erro. Dá dado que se perde devagar.

Hoje **os 33 domínios entram e saem por três funções**, e são 101 chamadas:

| Porta | Para quê |
|---|---|
| `polaris_json_ler($caminho, $cripto)` | leitura |
| `polaris_json_escrever($caminho, $dados, $flags, $cripto)` | escrita |
| `polaris_json_transacao($caminho, $mutador, $seFalhar, $flags, $cripto)` | ciclo ler-conferir-gravar sob a mesma trava |

A terceira é a que não é opcional. As outras duas trancam só o instante da
escrita, o que basta para leitura e escrita isoladas mas **não** para
"leia, confira se pode, grave" — que é o formato de todo gasto de saldo,
todo contador e todo append. Solto, duas requisições leem o mesmo valor,
as duas passam na conferência, e as duas gravam.

### Os três lugares que ficaram de fora, de propósito

`error.log` e o log de acesso, que são texto puro com `FILE_APPEND`, e a
gravação de avatar, que é binário. Nenhum é estado JSON e nenhum vai para o
banco.

### O guarda

`tests/porta_unica_test.sh` recorta os corpos das 50 funções de domínio com
o tokenizador do PHP e falha se alguma voltar a chamar `file_get_contents`,
`file_put_contents` ou `fopen` por conta própria.

O risco não é alguém desfazer isto de propósito. É a próxima função nova
nascer com o padrão antigo copiado da vizinha, e ninguém reparar. Quando
converter mais um domínio, acrescente o nome na lista `DOMINIOS` do teste e
suba o piso do contador.

## Passar pela porta não é o mesmo que ser atômico

Duas coisas diferentes, e vale não confundir:

- **Passar pela porta** resolve a *migração*. Os 33 domínios já passam.
- **Ser atômico** resolve a *corrida*. Sete domínios são.

Um `polaris_json_ler()` seguido de um `polaris_json_escrever()` são duas
travas separadas: outra requisição cabe no meio. Só
`polaris_json_transacao()` segura a trava durante o ciclo inteiro.

**Atômicos hoje** — `pontos-usuarios`, `saldos-extra`, `links-pagamento`,
`custos`, `auditoria`, `tentativas-login`, `rate-limit`. São os que doem se
um registro se perde: dinheiro, gasto de API, trilha de auditoria e os dois
contadores de segurança. Cada um tem teste de concorrência com processos
paralelos de verdade, e cada teste foi visto falhando com o código antigo
antes de ser aceito.

**Ainda não atômicos** — `feedback-admin`, `midias`, `mencoes`, `location`,
`ultima-atividade`, e os demais de conteúdo. Continuam expostos ao mesmo
problema: duas escritas simultâneas, uma sobrescreve a outra. A diferença
é que aqui o custo é um registro de conteúdo perdido, não dinheiro.

Converter cada um é mecânico: trocar o par ler/escrever por uma chamada a
`polaris_json_transacao()` com a mutação dentro. O que dá trabalho é o
teste — e sem o teste visto falhando antes, a conversão não prova nada.

## As duas instalações dividem o mesmo estado

O `polaris.php` procura o `config.php` em duas profundidades, e
`POLARIS_SECRETS_DIR` é o diretório de onde ele achou. A instalação da raiz
chega em `polaris-secrets/` por `../../`; a da pasta `3.0/` chega na **mesma
pasta** por `../../../`.

Ou seja: as duas leem e gravam os mesmos 33 arquivos. Mesmos tokens, mesmo
saldo de pontos, mesmo kill switch, mesma auditoria, mesmo contador de
tentativas de login. Isso é bom — não há duas verdades — mas tem duas
consequências que não são óbvias.

**A primeira: o kill switch é compartilhado.** Ligá-lo na instalação
"silenciosa" derruba a outra junto. Não é um ambiente de teste isolado; é um
segundo endereço para o mesmo sistema.

**A segunda: enquanto as duas rodarem código diferente, as correções de
concorrência não valem.** A trava de arquivo do PHP é *consultiva*: só
funciona se todos os escritores pedirem. `polaris_json_transacao()` segura o
`flock` durante o ciclo inteiro, mas o código antigo lê com
`file_get_contents()` sem trava nenhuma — e leitura não é bloqueada por
trava consultiva. Então o antigo lê um valor velho, espera a trava para
gravar, e escreve por cima do que o novo acabou de salvar.

Medido com 20 créditos de 10 pontos, que deveriam somar 200:

| Quem escreve | Resultado |
|---|---|
| Só o código novo | 200, 200, 200 |
| Novo e antigo juntos | 200, 30, 150 |

Numa das rodadas, 170 dos 200 pontos se perderam. Na prática o risco é
proporcional ao movimento simultâneo nas duas instalações — baixo quando uma
delas quase não é usada — mas quando acontece, some calado.

**Conclusão operacional:** o estado misto não é um lugar para ficar. Subir o
mesmo arquivo para as duas instalações é o que faz as correções valerem, e
não custa nada além do envio: é o mesmo arquivo, sem uma linha de diferença.

## Os 33 domínios

Os quatro primeiros são os que doem se um registro se perde. Os últimos
são cache e conveniência.

**Dinheiro e crédito** — `pontos-usuarios`, `saldos-extra`,
`links-pagamento`, `custos`
**Governança e segurança** — `auditoria`, `kill-switch`, `modo`,
`tentativas-login`, `rate-limit`
**Identidade e acesso** — `admins-extra`, `precadastros`,
`planos-usuarios`, `perfis-publicos`, `sobre-mim`, `contatos` (cifrado),
`conectores-pessoais` (cifrado), `memory` (cifrado)
**Operação** — `notificacoes`, `feedback-admin`, `monitoramento`,
`ultima-atividade`, `dashboard-dados`, `fundo-infra`
**Conteúdo e social** — `blog-posts`, `livros`, `videos`, `midias`,
`mencoes`, `ranking`, `codigos-indicacao`, `indicacoes`, `location`,
`versiculo-cache`

## Como fazer a troca, quando for a hora

Nunca existe um caminho único não provado. O padrão é expandir e contrair:

1. **Escrever nos dois.** `polaris_json_escrever()` e
   `polaris_json_transacao()` passam a gravar no arquivo *e* no banco. A
   leitura continua vindo do arquivo. Se o banco cair, nada quebra.
   É **uma alteração em duas funções** — não 33.
2. **Conferir por dias.** Um script compara arquivo e banco domínio a
   domínio, e reporta divergência. Só se passa adiante quando bate.
3. **Virar a leitura.** `polaris_json_ler()` passa a ler do banco.
   O arquivo continua sendo escrito, como rede.
4. **Contrair.** Depois de um tempo tranquilo, para de escrever no arquivo.

Cada passo volta atrás sozinho, e nenhum precisa de janela de manutenção.

### A ordem dos domínios

Do mais barato ao mais caro de errar, para que a mão já esteja treinada
quando chegar no dinheiro:

1. `versiculo-cache`, `perfis-publicos`, `ranking` — perder um registro
   aqui não custa nada
2. `notificacoes`, `midias`, `blog-posts`, `livros`, `videos`, `mencoes`
3. `auditoria`, `kill-switch`, `modo`, `tentativas-login`, `rate-limit`
4. `pontos-usuarios`, `saldos-extra`, `links-pagamento`, `custos` — por
   último, quando o processo já tiver sido feito três vezes

### Qual banco

O que já existe. O `api/core/db.php` já abre MySQL e o Governed Executor
foi escrito para MariaDB. Não há motivo para introduzir um banco novo no
meio de uma migração.

### O que o banco compra que o arquivo não dá

- **O resgate de pontos vira uma transação só.** Hoje ele debita num
  arquivo e credita em outro; cada passo é atômico, os dois juntos não
  são. Uma queda no meio perde os pontos. Isso não tem remendo em arquivo.
- **A auditoria vira somente-inclusão por construção**, com a conta do
  banco sem `UPDATE` nem `DELETE` na tabela — não por disciplina de quem
  escreve o código.
- **A nuvem deixa de ser armadilha.** Várias instâncias passam a enxergar
  o mesmo estado.

## A ordem entre as duas migrações

Esta é a segunda. A primeira é unificar as duas instalações do servidor
(raiz e `3.0/`). **A ordem importa:** migrar armazenamento com duas
instalações no ar é fazer todo o trabalho duas vezes.
