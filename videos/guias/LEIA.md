# videos/guias/

Aqui moram os vídeos dos guias do Polaris Play.

## A regra é uma só

O nome do arquivo é o **slug do guia**, com `.mp4`:

    app-conversar.mp4       -> vira o vídeo de "Conversar com o Polaris"
    eco-monitoramento.mp4   -> vira o vídeo da "Central de Monitoramento"

Não existe lista em lugar nenhum dizendo quais guias têm vídeo. O card
deixa de dizer "só escrito" no minuto em que o arquivo aparece aqui, e
volta a dizer se o arquivo sair. Lista escrita à mão apodrece na primeira
vez que alguém sobe um arquivo e esquece de anotar — este projeto já teve
esse defeito duas vezes.

Os slugs válidos são as chaves de `POLARIS_GUIAS` no `config.php`, que
são os mesmos nomes dos arquivos em `guias/`.

## Os capítulos

Cada vídeo é dividido pelos **passos escritos daquele guia**, que já
existem. Os tempos vêm de `guias-capitulos.json`, gerado por:

    node ferramentas/gerar-capitulos.js

Enquanto ninguém gravou, o tempo de cada capítulo é **estimado** a partir
do tamanho do texto (14 caracteres por segundo, que é o ritmo da voz que
o app já usa). A tela diz "tempo estimado" ao lado de cada marca, pra
ninguém tomar estimativa por medida.

Depois de gravar, abra `guias-capitulos.json`, corrija os campos
`inicio` e `dur` daquele guia com os tempos reais e troque
`"estimado": true` por `false`. O gerador **preserva** o que está marcado
como não-estimado: rodar ele de novo não apaga o seu trabalho.

## Por que os quatro primeiros

O "Comece por aqui" da tela tem quatro guias, e são cerca de 4 minutos de
vídeo no total:

    app-guia-completo · app-conversar · app-falar-por-voz · app-modo-continuo

Com esses quatro gravados a área já nasce útil. Os outros 39 continuam
abrindo o guia escrito, que é o estado normal e não um defeito.
