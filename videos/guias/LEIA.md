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

## O que já está aqui (19/11/2026)

Os 43 guias têm vídeo. São 38 minutos, com o urso da StarsPolaris apresentando cada passo, e os tempos dos capítulos
em `guias-capitulos.json` são os reais (`"estimado": false`).

- **Como foram feitos:** `ferramentas/videos-guias/LEIA.md` explica como foram feitos e como refazer.
- **Voz:** sintética, Letícia-F123 (RHVoice), CC BY-SA 4.0.
- **Próximo passo de qualidade:** urso animado por IA (Veo) e originais dos ursos em alta resolução.

Ao trocar um vídeo, mantenha o nome do arquivo e atualize os tempos daquele guia.
