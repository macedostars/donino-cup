# Chave da Google Maps exposta — o que aconteceu e o que fazer

## O achado

Uma chave real da Google Maps JavaScript API estava em claro em dois
arquivos, dentro do pacote de implantação congelado que veio da outra
linhagem do projeto na unificação de 09/09:

    deploy-live-location/public_html/index-integrado.html
    deploy-live-location/public_html/index.html

Chave (primeiros caracteres, para identificação): `AIzaSyB1_KL42…`

## O que NÃO aconteceu

- Ela **não** está no `index-integrado.html` atual — o que é compilado e
  implantado hoje não a contém.
- Ela **não** entra em nenhum pacote gerado por `ferramentas/montar-pacote.js`.

Ou seja: não há exposição ativa pela implantação atual.

## O que aconteceu, e por que ainda importa

Os dois arquivos são retratos de um pacote que **foi ao ar** em algum
momento. Chave de Maps é sempre pública por natureza — vive no JavaScript
do navegador. A proteção dela nunca foi o sigilo, e sim a **restrição por
referenciador HTTP** no console do Google Cloud. Uma chave sem restrição
é conta de terceiro para quem achar.

Além disso, ela está no **histórico do git**. Remover do arquivo, como foi
feito aqui, impede que ela se espalhe daqui pra frente — não a apaga do
passado, e o conteúdo deste repositório também vive dentro do monorepo
`Stars-Polaris`.

## O que fazer (é do dono da conta, não dá pra automatizar)

1. Abrir o Google Cloud Console → APIs e Serviços → Credenciais.
2. **Restringir** a chave por referenciador HTTP a `starspolaris.com/*`
   (e ao domínio de teste, se houver). Se ela já estiver restrita, o risco
   real é baixo — confirme antes de decidir o passo 3.
3. Se estiver sem restrição, ou se houver qualquer sinal de uso indevido
   na aba de métricas: **gerar chave nova e apagar a antiga**, e colocar a
   nova no `config.php` do servidor, nunca no repositório.

## Por que a varredura não pegou na hora

`ferramentas/varredura.sh` procurava com `git grep`, que só enxerga
arquivo **rastreado**. No minuto em que os arquivos foram copiados e ainda
não commitados, a varredura passou limpa — e disse "VARREDURA OK" com a
chave já em disco. Corrigido na mesma auditoria: agora a procura cobre
também o que ainda não está no índice.
