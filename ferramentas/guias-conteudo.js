// Conteúdo dos guias. Uma entrada por slug de POLARIS_GUIAS.
// Cada passo é [título, texto]. Escrito do comportamento real do código,
// não do que seria bonito prometer: se o app não faz, não está aqui.
module.exports = {

'app-guia-completo': [
  ['Onde tudo começa', 'A caixa de texto embaixo e o urso no meio da tela são as duas portas. Escreva, ou toque no urso e fale — as duas levam ao mesmo lugar.'],
  ['Achar qualquer coisa em um passo', 'Ctrl+K (ou "Buscar tela, ação ou guia" no menu) procura por tela, ação e guia ao mesmo tempo. É mais rápido que lembrar em que grupo a coisa mora.'],
  ['O menu ☰', 'Tudo que não é conversa mora ali, dividido em grupos: Conversar, Pessoas, Negócio, Painel. O nome do grupo diz o assunto.'],
  ['O "+" do chat', 'Câmera/Fotos, Meus arquivos, Conectores, Agente sênior e Modelo de IA. É o gesto de anexar e de trocar o jeito dele pensar.'],
  ['Quando travar', 'Menu → Diagnóstico mostra o que está ligado e o que não está, com o motivo. Quase toda pergunta de "por que não funciona" se responde ali.'],
],

'app-conversar': [
  ['Escrever', 'Digite e envie. Ele lê o histórico da conversa aberta, então pode continuar de onde parou sem repetir contexto.'],
  ['Ele escolhe o modelo sozinho', 'Pergunta curta vai no modelo rápido; pergunta longa ou técnica vai no modelo mais forte. Você não precisa decidir — mas pode, em "+" → Modelo de IA.'],
  ['Trocar de conversa', 'Menu → Conversas guarda as anteriores por assunto, com busca por palavra. Abrir uma continua ela, não começa outra.'],
  ['Quando a resposta vier errada', 'Diga o que está errado na mesma conversa. Ele corrige com o contexto já carregado — começar de novo joga fora o que ele já sabe.'],
],

'app-falar-por-voz': [
  ['Tocar e falar', 'Toque no urso e fale. Ele transcreve e responde. Não precisa segurar o botão.'],
  ['Interromper', 'Se ele estiver falando e você tocar de novo, ele para na hora para ouvir você. É de propósito: interromper é mais rápido que esperar.'],
  ['Se não sair som', 'O app avisa quando o aparelho não tem nenhuma voz instalada — comum em navegador recém-instalado e em WebView do Android. O texto continua na tela para ler.'],
  ['Escolher outra voz', 'Menu → Voz. A escolha fica salva no aparelho, não na conta: cada aparelho seu pode ter uma voz diferente.'],
],

'app-modo-continuo': [
  ['Ligar', 'Toque em "Modo contínuo". O microfone fica ligado sem você tocar toda vez.'],
  ['A palavra de ativação', 'Diga "Polaris" antes do pedido. Frase sem a palavra é ignorada de propósito — é o que evita ele responder a conversa do lado.'],
  ['Desligar', 'Toque em "Contínuo: ON". Ele para de escutar na hora.'],
  ['Se parar sozinho', 'O navegador encerra a sessão de voz por conta própria depois de um tempo de silêncio. O app religa sozinho; se não religar, ele avisa em vez de ficar mudo.'],
],

'app-escolher-voz': [
  ['As três vozes', 'Lairjose (padrão, tom médio), Yuri (mais grave) e Adriano (narrador). Toque em uma e ele fala uma frase de amostra na hora.'],
  ['Voz premium e voz do navegador', 'A voz boa vem da ElevenLabs. Se ela falhar ou a conta estourar o teto do dia, ele cai na voz do navegador sozinho — a resposta não se perde.'],
  ['O teto de gasto', 'A voz premium tem limite diário próprio, separado do limite de imagem e vídeo. Menu → Meu plano mostra quanto sobrou.'],
  ['A escolha é do aparelho', 'Fica salva no navegador, não na conta. Trocar de celular significa escolher de novo.'],
],

'app-chamada': [
  ['Abrir', 'Toque em "Chamada com o Polaris". Tela cheia com o núcleo animado, para falar sem ficar lendo texto.'],
  ['O botão de áudio', 'Liga e desliga a fala dele. Desligado, ele continua respondendo — só não fala em voz alta.'],
  ['Sair', 'Voltar fecha a chamada e leva de volta ao chat. A conversa continua salva.'],
],

'app-historico-conversas': [
  ['O que fica guardado', 'O que você contou sobre você e sobre o trabalho, entre sessões, criptografado (AES-256) no servidor.'],
  ['Para que serve', 'É por isso que ele não pergunta a mesma coisa toda vez. Sem memória, cada conversa começaria do zero.'],
  ['Quem pode ver', 'Só você. O histórico de outra pessoa é fechado mesmo para administradores — só o Master vê a lista de pessoas.'],
  ['Apagar', 'Menu → Memória → apagar. Some do servidor, não vai para lixeira nenhuma.'],
],

'app-conversas': [
  ['Onde ficam', 'Menu → Conversas. Organizadas por assunto, a mais recente em cima.'],
  ['Buscar', 'A busca varre o texto das conversas, não só o título. Lembrar uma palavra que foi dita basta.'],
  ['Renomear e apagar', 'O título sai da primeira mensagem, mas pode ser trocado. Apagar é definitivo.'],
  ['Continuar', 'Abrir uma conversa antiga continua ela com todo o contexto — não começa uma nova.'],
],

'app-meu-perfil': [
  ['Sua foto', 'A foto do perfil aparece para as outras pessoas do ecossistema — inclusive no diretório de chamadas, onde antes só aparecia a inicial do seu nome.'],
  ['Seu nome', 'É como você aparece em presença, chamadas e menções.'],
  ['Trocar', 'Menu → Meu Perfil. A troca vale na hora, sem precisar sair e entrar.'],
],

'app-sobre-mim': [
  ['O que é', 'Um texto seu que ele lê antes de toda resposta: seu trabalho, seu jeito, o que você não quer ouvir de novo.'],
  ['Por que ajuda', 'Encurta conversa. O que está aqui ele não precisa perguntar.'],
  ['Onde muda', 'Menu → Sobre mim. Vale para todas as conversas, não só a aberta.'],
],

'app-meu-plano': [
  ['O que mostra', 'Seu plano, quanto do dia já foi usado e quanto sobrou — de conversa, de voz, de imagem e de vídeo.'],
  ['Os limites são por dia', 'Viram à meia-noite. Estourar um não derruba os outros: o limite de voz é separado do de imagem.'],
  ['Subir de plano', 'O botão Upgrade abre o pagamento. O plano novo vale assim que o pagamento confirma.'],
],

'app-meus-arquivos': [
  ['Onde fica agora', 'No "+" do chat, logo abaixo de Câmera / Fotos — onde a mão já está quando você pensa em anexar.'],
  ['O que pode subir', 'Livros e vídeos que você já possui, comprou ou baixou legalmente. Até 20MB por arquivo.'],
  ['Quem acessa', 'Só você. Nem outras pessoas do ecossistema nem administradores veem seus arquivos.'],
  ['Baixar de volta', 'Cada arquivo tem o botão de baixar. O que subiu continua seu.'],
],

'app-enviar-foto': [
  ['Mandar', '"+" → Câmera / Fotos. No celular abre a câmera ou a galeria; no computador, o seletor de arquivos.'],
  ['Ele enxerga', 'A imagem vai junto com a pergunta. Pergunte sobre o que está nela — não é só anexo.'],
  ['Antes de enviar', 'A prévia aparece acima da caixa de texto, com o ✕ para desistir.'],
],

'app-gerar-imagem': [
  ['Pedir', 'Descreva a imagem na conversa. Quanto mais concreto (o que, onde, que luz), mais perto sai.'],
  ['O custo', 'Cada imagem consome do seu limite diário de imagem, separado do de conversa.'],
  ['Refazer', 'Diga o que mudar na mesma conversa. Ele reaproveita o pedido anterior em vez de começar do zero.'],
],

'app-gerar-video': [
  ['Pedir', 'Descreva a cena. Vídeo demora mais que imagem — é normal a resposta não ser imediata.'],
  ['O custo', 'Sai do limite diário de vídeo, que é separado do de imagem e do de voz.'],
  ['Onde fica', 'Na conversa, e também em Menu → Fotos e vídeos.'],
],

'app-meu-desempenho': [
  ['O que conta', 'Quantas conversas você teve e há quantos dias seguidos usa. Nada além disso.'],
  ['Para que serve', 'Dias seguidos é o número que puxa recompensa. Conversas é só o seu histórico de uso.'],
  ['Quando atualiza', 'Ao abrir a tela. Não é tempo real.'],
],

'app-minha-tarefa': [
  ['O que é', 'A tarefa que o administrador deixou para você, com prazo e descrição.'],
  ['Marcar feita', 'O botão de concluir avisa quem passou a tarefa. Não precisa mandar mensagem separada.'],
  ['Se não tiver nada', 'Tela vazia significa nenhuma tarefa aberta — não significa erro.'],
],

'app-meus-contatos': [
  ['Quem aparece', 'As pessoas do ecossistema que você pode chamar.'],
  ['Chamar', 'O botão de chamada abre vídeo ou voz no navegador, sem instalar nada. A pessoa recebe o toque mesmo com a tela fechada.'],
  ['A foto', 'Quem tem foto de perfil aparece com a foto; quem não tem, com a inicial do nome.'],
],

'app-notificacoes': [
  ['O que chega', 'Aviso de tarefa, de menção ao seu nome e de resposta do administrador.'],
  ['Marcar lida', 'Abrir a notificação já marca. O contador no menu segue o que ainda não foi aberto.'],
  ['Onde ficam', 'Menu → Notificações guarda as antigas, não só as novas.'],
],

'app-falar-com-admin': [
  ['Quando usar', 'Para pedir mudança, reclamar de algo que não funciona ou sugerir. Vai direto para a caixa do administrador.'],
  ['O que escrever', 'Diga o que aconteceu e o que você esperava. Os dois juntos resolvem mais rápido que só um.'],
  ['A resposta', 'Chega como notificação dentro do app.'],
],

'app-suporte': [
  ['Quando usar', 'Problema técnico: tela que não abre, pagamento que não confirmou, acesso que sumiu.'],
  ['Antes de abrir', 'Menu → Diagnóstico costuma dizer o motivo, com o nome da coisa que está faltando.'],
  ['O que mandar junto', 'A versão que aparece no rodapé da tela de entrada. Ela diz exatamente que build você está usando.'],
],

'app-sugerir-livro': [
  ['O que é', 'Você pede um livro e o pedido entra na fila do administrador.'],
  ['O que informar', 'Título e autor. Se souber a edição, melhor.'],
  ['Depois', 'A resposta chega como notificação.'],
],

'app-versiculo-do-dia': [
  ['O que é', 'Um versículo por dia, o mesmo para todo mundo naquele dia.'],
  ['Onde', 'Menu → Versículo do dia.'],
  ['Muda quando', 'Vira à meia-noite.'],
],

'app-aparencia': [
  ['Sete temas', 'Claro, Gelo Polar, Estelar Dourada, Aurora, Neon Synth, Holograma e Vermelho Ígneo.'],
  ['Cada um tem dia e noite', 'Sol e lua são variantes do mesmo tema, não temas diferentes. Catorze combinações no total.'],
  ['A escolha é do aparelho', 'Fica salva no navegador. Outro aparelho começa no padrão (Gelo Polar, modo lua).'],
  ['Conteúdo compartilhado não muda', 'Guia, dashboard e link público saem sempre em Gelo Polar, seja qual for o seu tema — para quem recebe ver o que você viu.'],
],

'app-alternador-dia-noite': [
  ['Onde fica', 'O botão de sol/lua no topo, ao lado da engrenagem.'],
  ['O que faz', 'Troca entre a variante clara e a escura do tema que você já escolheu. Não troca o tema.'],
  ['Fica salvo', 'A escolha vale nas próximas vezes, no mesmo aparelho.'],
],

'app-biometria': [
  ['O que muda', 'Com biometria ativa a sessão dura 60 minutos e trava com digital ou rosto. Sem ela, dura 15 e desloga por inatividade.'],
  ['Por que vale a pena', 'Destravar com o dedo é mais rápido que digitar o token de novo a cada 15 minutos.'],
  ['Ativar', 'Menu → Biometria. Usa a digital ou o rosto que o aparelho já tem; nada de novo é cadastrado.'],
  ['Se o aparelho não tiver', 'A opção não aparece. Sem suporte no aparelho não há como ativar.'],
],

'app-seguranca': [
  ['Seu token', 'É a sua chave. Quem tem o token entra como você — trate como senha e não mande por mensagem.'],
  ['Se vazar', 'Fale com o administrador: um token novo é gerado e o antigo para de valer na hora.'],
  ['Sessão', 'Fecha sozinha por inatividade. Biometria estende de 15 para 60 minutos.'],
  ['Onde ver', 'Menu → Segurança mostra o estado da sua conta.'],
],

'app-polaris-shield': [
  ['O que é', 'A camada que barra pedido perigoso antes de executar: apagar em massa, mandar para fora, mexer em dinheiro.'],
  ['O que ele faz', 'Pede confirmação em vez de obedecer direto. Ação de risco fica registrada com quem pediu e quando.'],
  ['Não dá para desligar', 'É de propósito. Uma proteção que se desliga sozinha não protege de nada.'],
],

'app-modelo-ia': [
  ['O padrão é o Polaris', 'É ele que carrega a memória, o método e as regras do ecossistema. Não precisa escolher nada para usar.'],
  ['GPT e Gemini', 'Para segunda opinião, quando você quer outro raciocínio sobre a mesma pergunta. Disponível em plano Premium e para administradores.'],
  ['Onde troca', '"+" → Modelo de IA. A escolha vale da próxima mensagem em diante, na conversa aberta.'],
  ['O que não muda', 'A memória e o "Sobre mim" continuam valendo em qualquer um dos três.'],
],

'app-agente-senior': [
  ['O que é', 'Um jeito de fazer ele responder como um especialista da área: jurídico, financeiro, engenharia, vendas.'],
  ['O que muda', 'O tipo de pergunta que ele devolve e o que ele considera relevante — não o modelo por baixo.'],
  ['Onde liga', '"+" → Agente sênior. O agente ativo aparece escrito ao lado do botão.'],
  ['Desligar', 'Escolher "nenhum" volta ao normal.'],
],

'app-conectores-pessoais': [
  ['O que são', 'Ligações com sistemas de fora — loja, estoque, WhatsApp, planilha — para ele responder com dado de verdade em vez de chute.'],
  ['Ligar', '"+" → Conectores. Cada um pede o que precisa e diz na hora se conectou.'],
  ['Conector de risco', 'Os que mexem em dinheiro ou mandam mensagem para fora passam pelo Governed Executor: executam sob registro, não no escuro.'],
  ['Se parar', 'Menu → Diagnóstico diz qual conector caiu e por quê.'],
],

'app-guias-passo-a-passo': [
  ['O que são', 'Uma página por área, explicando o que a tela faz e como usar.'],
  ['Onde abrir', 'O botão de guia dentro de cada tela, ou a busca Ctrl+K pelo nome do assunto.'],
  ['Quem vê', 'Só quem está logado e tem permissão da área. Abrir o endereço direto sem estar logado não mostra o conteúdo.'],
],

'paleta-1-gelo-polar': [
  ['O que é', 'A paleta oficial do StarsPolaris: fundo escuro azulado, ouro da marca e turquesa de sistema.'],
  ['Onde é obrigatória', 'Em tudo que sai do app — guia, dashboard executivo, PDF, link público. Independe do tema pessoal de quem gerou.'],
  ['Por quê', 'Para quem recebe ver exatamente o que você viu. Documento que muda de cor conforme o tema de quem exportou não serve de registro.'],
],


// ======================= ECOSSISTEMA =======================
// Estes não são telas do app: são as áreas do negócio que o Polaris
// atende. Escritos do código de cada uma — o checklist de monitoramento
// está no polaris.php, os conectores no conectores.php, as abas da
// Central Master no CENTRAL_MASTER_ABAS. Nada aqui é suposição.

'eco-monitoramento': [
  ['O que é', 'O acompanhamento de uma instalação de câmeras do começo ao fim: 9 seções, 66 itens, do levantamento até o aceite do cliente.'],
  ['As nove etapas', '1 Levantamento · 2 Instalação Física · 3 NVR/Servidor · 4 Rede e Acesso Remoto · 5 Usuários e Segurança · 6 Vistoria e Conformidade · 7 Titularidade · 8 Documentação · 9 Critério de Aceite.'],
  ['Marcar item', 'Qualquer administrador marca e desmarca. Cada marcação fica registrada com quem marcou e quando — é o que vira prova na hora do aceite.'],
  ['Sincronizar', 'O botão Sincronizar pergunta ao Stars-Polaris quantas câmeras estão ativas e marca sozinho os itens do Critério de Aceite. Se a integração não estiver configurada, ele diz isso em vez de falhar calado.'],
  ['Por que o id não muda', 'Cada item tem id fixo. O texto pode ser corrigido depois sem perder o progresso já marcado — é de propósito.'],
],

'eco-bling-erp': [
  ['O que é', 'A ligação com o Bling ERP: pedido, estoque e nota fiscal. Um dos quatro conectores do stack real do negócio, junto com Mercado Pago, Z-API WhatsApp e WooCommerce.'],
  ['Para que serve no Polaris', 'Perguntar "quanto tem em estoque" ou "o pedido X saiu" e receber o dado de verdade, não uma resposta plausível.'],
  ['Conectar', '"+" → Conectores → Bling ERP. Ele pede o que precisa e diz na hora se conectou.'],
  ['É conector de risco', 'Mexe em documento fiscal, então passa pelo Governed Executor: executa sob registro, com quem pediu e quando. Não é burocracia — é o que permite auditar depois.'],
],

'eco-woocommerce': [
  ['O que é', 'A ligação com a loja WooCommerce: pedidos, produtos e clientes.'],
  ['Para que serve no Polaris', 'Responder sobre venda e pedido com o número real da loja, sem você abrir o painel do WooCommerce.'],
  ['Conectar', '"+" → Conectores → WooCommerce. Precisa da URL da loja e das chaves de consumidor, que saem do painel da própria loja.'],
  ['Quando a loja não responde', 'A chamada tem tempo limite próprio. Estourando, ele avisa que a loja não respondeu em vez de inventar o número.'],
],

'eco-producao': [
  ['O que é', 'A área de produção do negócio — uma permissão separada, não uma tela solta.'],
  ['Como funciona a permissão', 'Cada pessoa tem uma lista de áreas liberadas. Quem não tem "producao" não vê os guias nem os comandos dessa área. Não ver um item é permissão, não defeito.'],
  ['Quem libera', 'Administrador, na ficha da pessoa. Vale na hora, sem a pessoa sair e entrar.'],
  ['O que muda na prática', 'Os guias e comandos de produção passam a aparecer na busca (Ctrl+K) de quem tem a área.'],
],

'eco-jogos': [
  ['O que é', 'Uma área liberada por permissão, igual às outras — quem tem "jogos" na lista entra, quem não tem nem vê.'],
  ['Como entra', 'Pelo menu, quando liberada. A entrada confere o token e a área antes de abrir.'],
  ['Quem libera', 'Administrador. É permissão por pessoa, não por plano.'],
],

'eco-central-master': [
  ['O que é', 'O console de quem governa o sistema. Entra por starspolaris.com/master, que é só um atalho: continua sendo o mesmo app e o mesmo backend, com master_admin confirmado contra o servidor antes de abrir.'],
  ['As onze abas', 'Diagnóstico · Dashboard Executivo · Gastos Contínuos · Saldos de API · Painel de Tarefas · Gestão de Admins · Reclassificar Ações · Controle do Sistema · Painel de Ações · Auditoria · Perfil Secreto.'],
  ['Por onde começar', 'Diagnóstico. Ele diz o que está ligado e o que não está, com o motivo — quase toda pergunta de "por que não funciona" se responde ali.'],
  ['O visual não segue seu tema', 'A Central Master é sempre Gelo Polar, qualquer que seja o tema pessoal. Console oficial tem cara fixa, para uma tela nunca significar duas coisas.'],
  ['Kill switch', 'Fica em Controle do Sistema. Ativo, a barra vermelha aparece em qualquer tela com o botão de desativar num clique — impossível de não achar numa emergência.'],
],

};
