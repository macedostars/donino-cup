// Conteúdo dos guias. Uma entrada por slug de POLARIS_GUIAS.
// Cada passo é [título, texto]. Escrito do comportamento real do código,
// não do que seria bonito prometer: se o app não faz, não está aqui.
module.exports = {

'app-recompensas': [
  ['Seu código nasce com você', 'Menu → Saldo → Recompensas. O código é um só, seu, e dá pra usar quantas vezes você quiser — não é de uso único. Ele sai do seu nome mais quatro caracteres, tipo DANIELA-3F9C.'],
  ['Como a pessoa entra pela sua indicação', 'Mande o link que a tela monta. Quem abrir cai no cadastro com o código já preenchido, e o nome de quem indicou aparece na tela pra pessoa confirmar que é você.'],
  ['Quando os 500 pontos caem', 'A indicação entra na sua lista assim que a pessoa se cadastra, mas os 500 pontos só entram quando o admin confirma que ela virou assinante de verdade. É de propósito: cadastro não é venda, e ninguém ganha ponto por cadastro que não vira nada.'],
  ['Ponto vira crédito de IA, não dinheiro na conta', 'Cem pontos viram um real de saldo extra — crédito de uso do Polaris. Digite quantos pontos quer resgatar e o servidor faz a conta na hora; a tela não repete a taxa, justamente pra ela nunca discordar do servidor.'],
  ['Tudo fica registrado', 'Cada resgate e cada crédito manual entram na auditoria com quem fez, quanto e por quê. Se o número não bater, o histórico responde.'],
],

'app-custo': [
  ['O que o número é', 'Menu → Saldo → Custo mostra o que a SUA conta gastou de IA hoje, em dólar, com quatro casas. Não é o gasto da empresa nem o de outra pessoa: é o seu dia.'],
  ['Por que ele zera', 'A conta é por dia, contada a partir da primeira mensagem. Vira o dia, começa do zero — o número que você viu ontem não some, só não é mais o de hoje.'],
  ['O limite ao lado', 'Cada conta tem um teto diário próprio. Quando você chega nele, o Polaris para de responder até virar o dia ou até você resgatar saldo extra em Recompensas.'],
  ['Voz e imagem contam separado', 'A voz premium tem teto próprio, e imagem e vídeo também. Estourar o teto da voz não derruba o chat: ele cai na voz do navegador e continua respondendo.'],
  ['Se você for admin, a tela muda', 'Administrador vê a linha de cada pessoa e o total do dia, com o provedor de cada uma. É a mesma tela — o que muda é quem ela deixa enxergar.'],
],

'eco-whatsapp': [
  ['São dois WhatsApps, e confundir os dois custa caro', 'O Polaris tem um número próprio, automatizado, que fala COM você em nome da plataforma. E tem o conector de WhatsApp, que é a SUA conta comercial ligada ao Polaris pra ele trabalhar as suas conversas. Um avisa, o outro trabalha.'],
  ['O número da plataforma: quando ele te procura', 'É por ele que chega o aviso de chamada perdida com o link pra entrar na sala, e o aviso de que alguém que você acompanha parou de atualizar a localização. Você não configura nada: ele já é do Polaris.'],
  ['O seu conector: quando VOCÊ liga o seu número', 'Menu → Núcleo → Conectores. Ali entra a sua conta do WhatsApp Business pela ligação oficial da Meta. A partir daí o Polaris lê e responde as suas conversas, com as suas credenciais — que ficam cifradas e nunca aparecem na tela de novo.'],
  ['Por que o serviço é separado', 'O número da plataforma roda como serviço Node à parte, em porta própria, porque hospedagem PHP compartilhada não sustenta conexão viva de WhatsApp. Se ele cair, o app continua inteiro — o que para é o aviso, não o Polaris.'],
  ['Quando o aviso não chega', 'Menu → Sistema → Diagnóstico diz se o canal está de pé e o motivo se não estiver. Aviso que não chega quase sempre é chave faltando no servidor, não número errado.'],
],

'eco-live-location': [
  ['Aparece só pra quem tem a área liberada', 'Live Location não é plano, é permissão. Se o item não está no seu menu, a área não foi liberada pra sua conta — quem libera é o admin, pessoa por pessoa.'],
  ['Você entra com o login que já tem', 'Não existe conta nova nem senha nova: o mapa aceita a mesma chave de acesso do Polaris. Chave inválida é recusada em todas as telas, sem exceção.'],
  ['O mapa guarda onde você está, não por onde passou', 'Só a posição atual fica, e fica na memória do serviço. Não existe histórico de trajeto pra consultar depois — foi decisão de projeto, não limitação.'],
  ['Cinco minutos sem atualizar e você some do mapa', 'Quem fecha o app, perde sinal ou desliga o celular sai da lista sozinho. Some do mapa não quer dizer que a pessoa sumiu: quer dizer que o mapa parou de ter notícia dela.'],
  ['Monitoramento parental é declarado, não escondido', 'Conta marcada como menor fica ligada ao responsável, e a interface diz "monitoramento parental ativo" em letra visível. Dá pra configurar uma área segura (casa, escola) com raio em metros: entrar e sair dela avisa o responsável no WhatsApp, e ficar cinco minutos sem sinal também.'],
  ['O que ainda depende do aplicativo', 'Rastreamento com o app fechado só acontece pelo aplicativo Android, que ainda está em desenvolvimento. Pelo navegador, a posição atualiza enquanto a página estiver aberta.'],
],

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
  ['É lido antes de toda resposta', 'Não é um cadastro parado: esse texto entra no contexto de cada mensagem, em qualquer conversa e em qualquer modelo (Polaris, GPT ou Gemini).'],
  ['O que colocar', 'O que você faz, como prefere receber resposta, e principalmente o que NÃO quer ouvir de novo. "Não me explique o que é nota fiscal" economiza parágrafo em toda conversa.'],
  ['Diferente da memória', 'Memória é o que ele aprendeu conversando com você. Sobre mim é o que você declarou de propósito — e vale mesmo numa conversa nova, do zero.'],
  ['Onde muda', 'Menu → Sobre mim. Vale na hora, sem sair e entrar.'],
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
  ['Ele enxerga, não só anexa', 'A imagem vai junto com a sua pergunta e ele responde sobre o que está nela. Mandar foto de uma nota e perguntar o valor funciona.'],
  ['De onde vem', 'No celular, "+" → Câmera / Fotos abre a câmera ou a galeria. No computador, o seletor de arquivos.'],
  ['Dá pra desistir antes de enviar', 'A prévia aparece acima da caixa de texto com um ✕. Enquanto a prévia está lá, nada foi enviado.'],
  ['Diferente de Meus arquivos', 'Foto é anexo de conversa. Meus arquivos é o seu acervo particular, que ninguém mais acessa e você pode baixar depois.'],
],

'app-gerar-imagem': [
  ['Pedir', 'Descreva a imagem na conversa. Quanto mais concreto (o que, onde, que luz), mais perto sai.'],
  ['O custo', 'Cada imagem consome do seu limite diário de imagem, separado do de conversa.'],
  ['Refazer', 'Diga o que mudar na mesma conversa. Ele reaproveita o pedido anterior em vez de começar do zero.'],
],

'app-gerar-video': [
  ['Descreva a cena, não o objeto', '"Urso polar caminhando na neve ao entardecer, câmera parada" sai melhor que "urso". Vídeo tem tempo e movimento — dizer o que acontece importa mais que o que aparece.'],
  ['Demora, e é normal', 'Não é imediato como texto nem como imagem. A resposta chega quando ficar pronta; não precisa repetir o pedido.'],
  ['O limite é separado', 'Sai do teto diário de vídeo, que não é o mesmo da imagem nem o da voz. Estourar vídeo não derruba os outros dois.'],
  ['Onde fica depois', 'Na conversa e em Menu → Fotos e vídeos, que junta tudo que você gerou.'],
],

'app-meu-desempenho': [
  ['Dias seguidos é calculado, não guardado', 'O Polaris olha os dias em que você teve conversa e conta pra trás a partir de hoje. Um dia sem usar quebra a sequência — e o número recomeça do 1, não do zero.'],
  ['O dia de hoje ainda não conta contra você', 'Se você não usou hoje, a contagem começa de ontem. Abrir o app de manhã não zera nada só porque você ainda não conversou.'],
  ['Conversas é o total da sua conta', 'Não é do mês nem da semana: é tudo desde que a conta existe.'],
  ['Para que serve', 'Dias seguidos é o número que puxa recompensa. Conversas é só histórico de uso.'],
],

'app-minha-tarefa': [
  ['O que é', 'A tarefa que um administrador criou pra você, com descrição e prazo. Aparece no seu menu, não no e-mail.'],
  ['Concluir avisa sozinho', 'O botão de concluir notifica quem passou a tarefa. Não precisa mandar mensagem separada dizendo que acabou.'],
  ['Tela vazia não é erro', 'Sem tarefa aberta, a tela fica vazia de propósito. Não significa que falhou o carregamento.'],
  ['O administrador vê o conjunto', 'Quem cria tarefas acompanha todas em Painel de tarefas, com quem está com o quê.'],
],

'app-meus-contatos': [
  ['Quem aparece', 'Todo mundo do ecossistema, com bolinha verde em quem está online agora e "visto há X" em quem não está. Admin aparece junto, com selo de equipe — assinante e sócio não se confundem.'],
  ['Chamar', 'O botão de chamada abre vídeo ou voz no navegador, sem instalar nada. A pessoa recebe o toque mesmo com a tela fechada.'],
  ['A foto', 'Quem tem foto de perfil aparece com a foto; quem não tem, com a inicial do nome.'],
],

'app-notificacoes': [
  ['Os tipos que chegam', 'Aviso geral, urgente, mudança de plano, pedido de plano, cota de caracteres acabando, saldo de conta e resposta a uma avaliação sua.'],
  ['Nem toda notificação é pra todo mundo', 'Algumas nascem marcadas como só-Master — alerta de tentativa de invasão, por exemplo. Elas são filtradas antes de sair do servidor: quem não é Master nem sabe que existiram.'],
  ['Marcar lida', 'Abrir já marca. O contador no menu segue só o que ainda não foi aberto.'],
  ['As antigas não somem', 'Menu → Notificações guarda o histórico, não só as novas.'],
],

'app-falar-com-admin': [
  ['Vai pra uma caixa, não pro vazio', 'A mensagem entra na Caixa de feedback do administrador, que vê quantas estão pendentes direto no painel dele.'],
  ['O que escrever', 'O que aconteceu E o que você esperava que acontecesse. Só um dos dois obriga a perguntar de volta e atrasa.'],
  ['A resposta volta pra cá', 'Chega como notificação dentro do app, do tipo "resposta à avaliação". Não vai por e-mail.'],
  ['Quando NÃO usar', 'Problema técnico — tela que não abre, pagamento que não confirmou — é Suporte. Aqui é pedido, reclamação e sugestão.'],
],

'app-suporte': [
  ['Quando usar', 'Problema técnico: tela que não abre, pagamento que não confirmou, acesso que sumiu.'],
  ['Antes de abrir', 'Menu → Diagnóstico costuma dizer o motivo, com o nome da coisa que está faltando.'],
  ['O que mandar junto', 'A versão que aparece no rodapé da tela de entrada. Ela diz exatamente qual versão do app você está usando.'],
],

'app-sugerir-livro': [
  ['Título e motivo', 'O motivo não é enfeite: é ele que o administrador lê pra decidir. "Preciso pra estudar X" aprova mais rápido que só o título. O título precisa ter ao menos 2 caracteres.'],
  ['O pedido tem três estados', 'Entra como pendente e vira aprovado ou rejeitado. Enquanto está pendente, ele aparece no painel do administrador com o seu nome ao lado.'],
  ['Onde o administrador vê', 'Menu → Pedidos de livros, com a lista do mais recente pro mais antigo e o nome de quem pediu — não o nome interno.'],
  ['Depois', 'A resposta chega como notificação dentro do app. Não precisa ficar voltando na tela pra conferir.'],
],

'app-versiculo-do-dia': [
  ['Não vem de nenhum serviço externo', 'O banco de devocionais mora dentro do próprio Polaris — 30 entradas, versículos em domínio público (Almeida Corrigida Fiel). Não depende de serviço de fora, então nunca aparece fora do ar.'],
  ['Vem com reflexão, não só versículo', 'Cada entrada tem um texto curto ligando o versículo ao trabalho: projeto, decisão, dia difícil, gente. É esse texto que faz a diferença entre um versículo solto e um devocional.'],
  ['Por que é o mesmo pra todo mundo', 'A escolha é pelo dia do ano, em ciclo sobre as 30 entradas. Todos que abrirem hoje veem o mesmo — dá pra comentar com alguém sem precisar explicar qual saiu.'],
  ['Troca à meia-noite', 'O resultado do dia fica guardado em cache. Abrir dez vezes no mesmo dia não sorteia dez versículos diferentes.'],
],

'app-aparencia': [
  ['Sete temas', 'Claro, Gelo Polar, Estelar Dourada, Aurora, Neon Synth, Holograma e Vermelho Ígneo.'],
  ['Cada um tem dia e noite', 'Sol e lua são variantes do mesmo tema, não temas diferentes. Catorze combinações no total.'],
  ['A escolha é do aparelho', 'Fica salva no navegador. Outro aparelho começa no padrão (Gelo Polar, modo lua).'],
  ['Conteúdo compartilhado não muda', 'Guia, dashboard e link público saem sempre em Gelo Polar, seja qual for o seu tema — para quem recebe ver o que você viu.'],
],

'app-alternador-dia-noite': [
  ['Sol e lua não são dois temas', 'São as duas variantes do MESMO tema. Se você está em Aurora, o sol te dá Aurora claro e a lua Aurora escuro — o tema escolhido não muda, só a luz.'],
  ['Onde fica', 'O botão de sol/lua no topo, ao lado da engrenagem. Um toque, sem submenu.'],
  ['São catorze combinações', 'Sete temas × duas luzes. O padrão de fábrica é Gelo Polar na lua.'],
  ['Nos temas futuristas o claro é mais quieto', 'Em Neon Synth e Holograma o brilho e a transparência perdem impacto no modo claro, de propósito: efeito de néon em fundo branco vira sujeira, não futuro.'],
],

'app-biometria': [
  ['O que muda', 'Com biometria ativa a sessão dura 60 minutos e trava com digital ou rosto. Sem ela, dura 15 e desloga por inatividade.'],
  ['Por que vale a pena', 'Destravar com o dedo é mais rápido que digitar a chave de acesso de novo a cada 15 minutos.'],
  ['Ativar', 'Menu → Biometria. Usa a digital ou o rosto que o aparelho já tem; nada de novo é cadastrado.'],
  ['Se o aparelho não tiver', 'A opção não aparece. Sem suporte no aparelho não há como ativar.'],
],

'app-seguranca': [
  ['Sua chave de acesso', 'É a sua chave. Quem tem essa chave entra como você — trate como senha e não mande por mensagem.'],
  ['Se vazar', 'Fale com o administrador: uma chave nova é gerada e a antiga para de valer na hora.'],
  ['Sessão', 'Fecha sozinha por inatividade. Biometria estende de 15 para 60 minutos.'],
  ['Onde ver', 'Menu → Segurança. Mostra se a biometria está ativa, quanto tempo a sua sessão dura e quando foi o último acesso.'],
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
  ['Desligar', 'Escolher "nenhum" volta ao Polaris comum. O agente não fica grudado na conversa — some quando você tira.'],
],

'app-conectores-pessoais': [
  ['O que são', 'Ligações com sistemas de fora — loja, estoque, WhatsApp, planilha — para ele responder com dado de verdade em vez de chute.'],
  ['Ligar', '"+" → Conectores. Cada um pede o que precisa e diz na hora se conectou.'],
  ['Conector de risco', 'Os que mexem em dinheiro ou mandam mensagem para fora passam pela fila de aprovação das integrações de risco: executam com registro, não no escuro.'],
  ['Se parar', 'Menu → Diagnóstico diz qual conector caiu e por quê.'],
],

'app-guias-passo-a-passo': [
  ['Uma página por área', 'Cada guia explica uma parte do ecossistema — as telas do app e também Monitoramento, Bling, WooCommerce, Produção, Jogos e Central Master.'],
  ['Dois jeitos de chegar', 'O botão de guia dentro da própria tela, ou Ctrl+K buscando pelo assunto. A busca acha guia, tela e ação ao mesmo tempo.'],
  ['Só abre pra quem tem acesso', 'O guia confere a sua chave de acesso e a permissão da área antes de mostrar o conteúdo. Abrir o endereço direto sem estar logado não mostra nada.'],
  ['Se um guia não aparece', 'É permissão da área, não falta de guia. Peça a liberação ao administrador.'],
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
  ['O que é', 'A ligação com o Bling ERP: pedido, estoque e nota fiscal. Um dos quatro conectores do dia a dia do negócio, junto com Mercado Pago, Z-API WhatsApp e WooCommerce.'],
  ['Para que serve no Polaris', 'Perguntar "quanto tem em estoque" ou "o pedido X saiu" e receber o dado de verdade, não uma resposta plausível.'],
  ['Conectar', '"+" → Conectores → Bling ERP. Ele pede o que precisa e diz na hora se conectou.'],
  ['É conector de risco', 'Mexe em documento fiscal, então passa pela fila de aprovação das integrações de risco: executa com registro de quem pediu e quando. Não é burocracia — é o que permite auditar depois.'],
],

'eco-woocommerce': [
  ['O que é', 'O Polaris fala com a sua loja pela conexão oficial do WooCommerce e lê pedido, produto e cliente direto de lá — não uma cópia, não um relatório de ontem.'],
  ['Para que serve no Polaris', 'Responder sobre venda e pedido com o número real da loja, sem você abrir o painel do WooCommerce.'],
  ['Conectar', '"+" → Conectores → WooCommerce. Precisa do endereço da loja e das chaves de acesso, que saem do painel da própria loja.'],
  ['Quando a loja não responde', 'A chamada tem tempo limite próprio. Estourando, ele avisa que a loja não respondeu em vez de inventar o número.'],
],

'eco-producao': [
  ['O que é', 'A área de produção do negócio — uma permissão separada, não uma tela solta.'],
  ['Como funciona a permissão', 'Cada pessoa tem uma lista de áreas liberadas. Quem não tem "producao" não vê os guias nem os comandos dessa área. Não ver um item é permissão, não defeito.'],
  ['Quem libera', 'Administrador, na ficha da pessoa. Vale na hora, sem a pessoa sair e entrar.'],
  ['O que muda na prática', 'Os guias e comandos de produção passam a aparecer na busca (Ctrl+K) de quem tem a área.'],
],

'eco-jogos': [
  ['É permissão, não plano', 'Quem tem "jogos" na lista de áreas entra; quem não tem, nem vê. Pagar mais não libera — quem libera é administrador, pessoa por pessoa.'],
  ['A porta confere duas coisas', 'Chave de acesso válida E área liberada, nessa ordem, antes de abrir. Ter a chave não basta.'],
  ['Não ver o item é permissão', 'Se alguém diz que tem Jogos e você não acha no menu, a área não está na sua lista — não é defeito da tela.'],
],

'eco-central-master': [
  ['O que é', 'O console de quem governa o sistema. Entra por starspolaris.com/master, que é só um atalho: continua sendo o mesmo app e o mesmo backend, com master_admin confirmado contra o servidor antes de abrir.'],
  ['As abas', 'Painel · Diagnóstico · Painel executivo · Gastos contínuos · Saldo dos serviços · Painel de tarefas · Gestão de admins · Reclassificar ações · Controle do sistema · Painel de ações · Auditoria · Perfil secreto · Integrações de risco · Alertas de segurança · Catálogo do Mart · Extrato por pessoa · Moderação da rede social · Agentes.'],
  ['Por onde começar', 'Diagnóstico. Ele diz o que está ligado e o que não está, com o motivo — quase toda pergunta de "por que não funciona" se responde ali.'],
  ['O visual não segue seu tema', 'A Central Master é sempre Gelo Polar, qualquer que seja o tema pessoal. Console oficial tem cara fixa, para uma tela nunca significar duas coisas.'],
  ['Trava geral', 'Fica em Controle do sistema. Ligada, a faixa vermelha aparece em qualquer tela com o botão de desligar num clique — impossível de não achar numa emergência.'],
],

};
