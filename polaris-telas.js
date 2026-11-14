/* Telas novas do portal. Cada cartão do menu tem a sua tela, no estilo do portal (vidro, acentos ouro e gelo).
   Cada bloco é uma destas coisas: ação real do backend (carregada sob demanda), formulário real (transferir),
   atalho para a tela atual do app, ou espaço reservado para o que ainda não foi validado. Nada é inventado aqui:
   os textos de valor vêm do próprio menu do produto. */
(function () {
  'use strict';
  var API = 'api/polaris.php';
  var CARTOES = [{"nome": "Painel", "desc": "Visão geral do dia — quem está online agora", "blocos": [{"id": "Painel-visao", "titulo": "Visão geral", "detalhe": "Visão geral do dia — quem está online agora", "status": "ok", "acoes": ["ver_quem_esta_online"], "tela": "Painel", "grupo": "Painel", "item": null, "rotulo": null}]}, {"nome": "Núcleo", "desc": "A mente e os sentidos do Polaris — voz, memória, visão e busca", "blocos": [{"id": "Núcleo › Voz", "titulo": "Voz", "detalhe": "Reconhecimento de voz + palavra de ativação \"Polaris\"", "status": "em_validacao", "acoes": [], "tela": "Núcleo › Voz", "grupo": "Núcleo", "item": "Voz", "rotulo": "Escolher voz", "admin": false, "motivo": "A lista de vozes vem do aparelho. O navegador de teste não tem nenhuma voz instalada: validar no celular."}, {"id": "Núcleo › Memória", "titulo": "Memória", "detalhe": "Histórico entre sessões, criptografado (AES-256)", "status": "ok", "acoes": ["historico"], "tela": "Núcleo › Memória", "grupo": "Núcleo", "item": "Memória", "rotulo": "Ver histórico", "admin": false}, {"id": "Núcleo › Conversas", "titulo": "Conversas", "detalhe": "Suas conversas anteriores, organizadas por assunto — busca por palavra-chave e continue de onde parou", "status": "ok", "acoes": ["historico_conversas"], "tela": "Núcleo › Conversas", "grupo": "Núcleo", "item": "Conversas", "rotulo": "Ver conversas", "admin": false}, {"id": "Núcleo › Sobre mim", "titulo": "Sobre mim", "detalhe": "Opcional e privado — só você e o seu Polaris veem isso, ninguém mais", "status": "ok", "acoes": ["ver_sobre_mim"], "tela": "Núcleo › Sobre mim", "grupo": "Núcleo", "item": "Sobre mim", "rotulo": "Editar", "admin": false}, {"id": "Núcleo › Busca na web", "titulo": "Busca na web", "detalhe": "Respostas podem incluir busca em tempo real", "status": "em_validacao", "acoes": [], "tela": "Núcleo › Busca na web", "grupo": "Núcleo", "item": "Busca na web", "rotulo": null, "admin": false, "motivo": "O 3.0 não tem ação própria para a busca na web: ela acontece dentro da conversa, sem tela para validar. Entra quando existir uma ação própria."}, {"id": "Núcleo › Visão", "titulo": "Visão", "detalhe": "Envie uma foto para o Polaris analisar", "status": "em_validacao", "acoes": [], "tela": "Núcleo › Visão", "grupo": "Núcleo", "item": "Visão", "rotulo": null, "admin": false, "motivo": "Precisa de uma foto enviada e de um modelo de visão configurado. O 3.0 não tem ação própria para validar aqui."}, {"id": "Núcleo › Versículo do dia", "titulo": "Versículo do dia", "detalhe": "Um versículo bíblico por dia (tradução ACF, domínio público)", "status": "ok", "acoes": ["versiculo_do_dia"], "tela": "Núcleo › Versículo do dia", "grupo": "Núcleo", "item": "Versículo do dia", "rotulo": "Ver hoje", "admin": false}]}, {"nome": "Polaris Bank", "desc": "Carteira digital, extrato, saldo e PIX", "blocos": [{"id": "Polaris Bank-visao", "titulo": "Carteira", "detalhe": "Saldo em PLC e em reais, endereço e histórico da sua carteira", "status": "ok", "acoes": ["carteira"], "tela": "Polaris Bank", "grupo": "Polaris Bank", "item": null, "rotulo": null}, {"id": "Polaris Bank-transferir", "titulo": "Transferir PLC", "detalhe": "Envie Polaris Coin para outro usuário. Você revisa o envio antes de confirmar.", "status": "form", "acoes": ["transferir"], "tela": "Polaris Bank › Transferir PLC", "grupo": "Polaris Bank", "item": "Transferir / Sacar", "rotulo": null}, {"id": "Polaris Bank › Polaris Bank — Carteira", "titulo": "Polaris Bank — Carteira", "detalhe": "Saldo, Pix, transferências, depósitos e gestão da carteira digital", "status": "ok", "acoes": ["carteira"], "tela": "Polaris Bank › Polaris Bank — Carteira", "grupo": "Polaris Bank", "item": "Polaris Bank — Carteira", "rotulo": "Abrir Carteira", "admin": false}, {"id": "Polaris Bank › Polaris Mart — Marketplace", "titulo": "Polaris Mart — Marketplace", "detalhe": "Loja oficial: compre com o saldo do Polaris Bank ou navegue nos produtos", "status": "ok", "acoes": ["mart_catalogo"], "tela": "Polaris Bank › Polaris Mart — Marketplace", "grupo": "Polaris Bank", "item": "Polaris Mart — Marketplace", "rotulo": "Abrir Loja", "admin": false}, {"id": "Polaris Bank › Extrato Bancário", "titulo": "Extrato Bancário", "detalhe": "Entradas, saídas e custos com saldo após cada linha", "status": "ok", "acoes": ["meu_extrato"], "tela": "Polaris Bank › Extrato Bancário", "grupo": "Polaris Bank", "item": "Extrato Bancário", "rotulo": "Ver Extrato", "admin": false}, {"id": "Polaris Bank-depositar", "titulo": "Depositar via Pix", "detalhe": "Depósito com código Pix na aba Depositar. Fica em homologação até a cobrança do PSP e o webhook assinado estarem prontos.", "status": "bloqueada", "acoes": [], "tela": "Polaris Bank › Depositar via Pix", "grupo": "Polaris Bank", "item": null, "rotulo": null}]}, {"nome": "Polaris Mart", "desc": "Marketplace oficial de produtos e serviços Stars Polaris", "blocos": [{"id": "Polaris Mart-visao", "titulo": "Visão geral", "detalhe": "Marketplace oficial de produtos e serviços Stars Polaris", "status": "ok", "acoes": ["mart_catalogo", "carteira"], "tela": "Polaris Mart", "grupo": "Polaris Mart", "item": null, "rotulo": null}]}, {"nome": "Polaris Play", "desc": "Cinema 24h, séries e TV Brasil ao vivo (144 canais IPTV)", "blocos": [{"id": "Polaris Play-visao", "titulo": "Visão geral", "detalhe": "Cinema 24h, séries e TV Brasil ao vivo (144 canais IPTV)", "status": "ok", "acoes": ["play_catalogo"], "tela": "Polaris Play", "grupo": "Polaris Play", "item": null, "rotulo": null}, {"id": "Polaris Play › Polaris Play — Cinema & IPTV", "titulo": "Polaris Play — Cinema & IPTV", "detalhe": "Catálogo de filmes e séries do backend. Os canais ao vivo não foram validados nesta rodada.", "status": "ok", "acoes": ["play_catalogo"], "tela": "Polaris Play › Polaris Play — Cinema & IPTV", "grupo": "Polaris Play", "item": "Polaris Play — Cinema & IPTV", "rotulo": "Assistir", "admin": false}, {"id": "Polaris Play › Acervo em domínio público", "titulo": "Acervo em domínio público", "detalhe": "Filmes cujo direito já caiu, servidos pelo Internet Archive", "status": "ok", "acoes": ["acervo_listar"], "tela": "Polaris Play › Acervo em domínio público", "grupo": "Polaris Play", "item": "Acervo em domínio público", "rotulo": "Abrir Acervo", "admin": false}, {"id": "Polaris Play › Guias em vídeo", "titulo": "Guias em vídeo", "detalhe": "Os mesmos passos, assistidos — abre aqui dentro", "status": "ok", "acoes": ["play_listar"], "tela": "Polaris Play › Guias em vídeo", "grupo": "Polaris Play", "item": "Guias em vídeo", "rotulo": "Abrir Guias", "admin": false}]}, {"nome": "Radar Stars Polaris", "desc": "Simulador tático 3D ultra-realista com telemetria e radar WGS84", "blocos": [{"id": "Radar Stars Polaris › Radar & GPS ao Vivo", "titulo": "Radar & GPS ao Vivo", "detalhe": "Rastreamento em tempo real do ecossistema e GPS", "status": "sem_api", "acoes": [], "tela": "Radar Stars Polaris › Radar & GPS ao Vivo", "grupo": "Radar Stars Polaris", "item": "Radar & GPS ao Vivo", "rotulo": "Abrir Radar", "admin": false, "abrir": "radar/index.html?token={token}"}]}, {"nome": "Área de Jogos", "desc": "Mundo Simulado 3D e Mundo Real (GPS), multiplayer ao vivo", "blocos": [{"id": "Área de Jogos › Área de Jogos (Mundo Simulado)", "titulo": "Área de Jogos (Mundo Simulado)", "detalhe": "Mundo Simulado 3D e Mundo Real (GPS), multiplayer ao vivo", "status": "sem_api", "acoes": [], "tela": "Área de Jogos › Área de Jogos (Mundo Simulado)", "grupo": "Área de Jogos", "item": "Área de Jogos (Mundo Simulado)", "rotulo": "Jogar", "admin": false, "abrir": "https://starspolaris.com/jogos/?token={token}"}, {"id": "Área de Jogos › Mundo Real (GPS)", "titulo": "Mundo Real (GPS)", "detalhe": "Modo GPS no mundo real sincronizado com a posição geográfica", "status": "sem_api", "acoes": [], "tela": "Área de Jogos › Mundo Real (GPS)", "grupo": "Área de Jogos", "item": "Mundo Real (GPS)", "rotulo": "Abrir GPS", "admin": false, "abrir": "https://starspolaris.com/jogos/mapa.html?token={token}"}, {"id": "Área de Jogos › Área de Jogos", "titulo": "Área de Jogos", "detalhe": "Confirma se a sua conta tem acesso à área de jogos. O mundo abre no serviço de jogos.", "status": "ok", "acoes": ["jogos_disponiveis"], "tela": "Área de Jogos › Área de Jogos", "grupo": "Área de Jogos", "item": "Área de Jogos", "rotulo": "Abrir Área de Jogos", "admin": false}]}, {"nome": "Live Location", "desc": "Mapa tático de satélite, coordenadas GPS e patrulha ao vivo", "blocos": [{"id": "Live Location-visao", "titulo": "Visão geral", "detalhe": "", "status": "demo", "acoes": ["radar_stars_polaris", "ver_localizacoes"], "tela": "Live Location", "grupo": "Live Location", "item": null, "rotulo": null}, {"id": "Live Location › Mapa Tático Stars Polaris (GPS)", "titulo": "Mapa Tático Stars Polaris (GPS)", "detalhe": "Posições ao vivo de quem compartilhou a localização. Só o admin vê. O mapa de satélite fica na tela do 3.0.", "status": "ok", "acoes": ["ver_localizacoes"], "tela": "Live Location › Mapa Tático Stars Polaris (GPS)", "grupo": "Live Location", "item": "Mapa Tático Stars Polaris (GPS)", "rotulo": "Abrir Mapa", "admin": false}]}, {"nome": "Chamadas", "desc": "Salas de voz e vídeo em tempo real entre membros e suporte", "blocos": [{"id": "Chamadas › Chamadas Stars Polaris", "titulo": "Chamadas Stars Polaris", "detalhe": "Salas de voz e vídeo em tempo real entre membros e suporte", "status": "sem_api", "acoes": [], "tela": "Chamadas › Chamadas Stars Polaris", "grupo": "Chamadas", "item": "Chamadas Stars Polaris", "rotulo": "Entrar na Sala", "admin": false, "abrir": "https://starspolaris.com/calls/?token={token}&php={api}"}]}, {"nome": "Polaris Community", "desc": "Feed de publicações, histórias de 24h, amigos e chat privado", "blocos": [{"id": "Polaris Community-visao", "titulo": "Visão geral", "detalhe": "Feed de publicações, histórias de 24h, amigos e chat privado", "status": "ok", "acoes": ["feed_listar", "notificacoes_sociais_listar", "amigos_listar"], "tela": "Polaris Community", "grupo": "Polaris Community", "item": null, "rotulo": null}, {"id": "Polaris Community › Feed", "titulo": "Feed", "detalhe": "Publicações e stories de 24h de quem você é amigo", "status": "ok", "acoes": ["feed_listar"], "tela": "Polaris Community › Feed", "grupo": "Polaris Community", "item": "Feed", "rotulo": "Ver feed", "admin": false}, {"id": "Polaris Community › Amigos", "titulo": "Amigos", "detalhe": "Pedidos recebidos e enviados, e gente nova pra adicionar", "status": "ok", "acoes": ["amigos_listar", "amigos_pessoas_disponiveis", "usuario_bloqueados_listar"], "tela": "Polaris Community › Amigos", "grupo": "Polaris Community", "item": "Amigos", "rotulo": "Ver amigos", "admin": false}, {"id": "Polaris Community › Chat privado", "titulo": "Chat privado", "detalhe": "Conversa direta com cada amigo, separada do chat com o Polaris", "status": "ok", "acoes": ["chats_listar"], "tela": "Polaris Community › Chat privado", "grupo": "Polaris Community", "item": "Chat privado", "rotulo": "Ver chat", "admin": false}, {"id": "Polaris Community › Notificações da comunidade", "titulo": "Notificações da comunidade", "detalhe": "Pedido de amizade, curtida, comentário e mensagem nova — tudo num só lugar", "status": "ok", "acoes": ["notificacoes_sociais_listar"], "tela": "Polaris Community › Notificações da comunidade", "grupo": "Polaris Community", "item": "Notificações da comunidade", "rotulo": "Ver notificações", "admin": false}]}, {"nome": "Saldo", "desc": "Seu plano, seu gasto, seus pontos e sua evolução", "blocos": [{"id": "Saldo › Extrato", "titulo": "Extrato", "detalhe": "Onde foi seu dinheiro: entradas, saídas e custos, com o saldo depois de cada linha", "status": "ok", "acoes": ["meu_extrato"], "tela": "Saldo › Extrato", "grupo": "Saldo", "item": "Extrato", "rotulo": "Abrir", "admin": false}, {"id": "Saldo › Polaris Mart", "titulo": "Polaris Mart", "detalhe": "Compre com o saldo do Polaris Bank, ou siga para a loja de um parceiro", "status": "ok", "acoes": ["mart_catalogo", "carteira"], "tela": "Saldo › Polaris Mart", "grupo": "Saldo", "item": "Polaris Mart", "rotulo": "Abrir", "admin": false}, {"id": "Saldo › Recompensas", "titulo": "Recompensas", "detalhe": "Seus pontos, seu código de indicação e o resgate por saldo extra", "status": "ok", "acoes": ["rewards_saldo", "rewards_gerar_codigo_indicacao", "rewards_minhas_indicacoes", "rewards_listar_todas_indicacoes", "ver_status_uso"], "tela": "Saldo › Recompensas", "grupo": "Saldo", "item": "Recompensas", "rotulo": "Abrir", "admin": false}, {"id": "Saldo › Meu desempenho", "titulo": "Meu desempenho", "detalhe": "Registra sua evolução em qualquer projeto (mapa, canal, conteúdo) — com data automática", "status": "ok", "acoes": ["ver_ranking"], "tela": "Saldo › Meu desempenho", "grupo": "Saldo", "item": "Meu desempenho", "rotulo": "Ver/Adicionar", "admin": false}, {"id": "Saldo › Meu plano", "titulo": "Meu plano", "detalhe": "Seu plano, quanto você já usou hoje e no mês, seu saldo extra, e como pedir upgrade", "status": "ok", "acoes": ["meu_plano", "meu_saldo_extra"], "tela": "Saldo › Meu plano", "grupo": "Saldo", "item": "Meu plano", "rotulo": "Ver plano", "admin": false}, {"id": "Saldo › Custo de todos", "titulo": "Custo de todos", "detalhe": "", "status": "ok", "acoes": ["custos"], "tela": "Saldo › Custo de todos", "grupo": "Saldo", "item": "Custo de todos", "rotulo": "Ver gastos de hoje", "admin": true}]}, {"nome": "Operação", "desc": "O que você está fazendo agora e o que você guarda", "blocos": [{"id": "Operação › Minha tarefa", "titulo": "Minha tarefa", "detalhe": "Inicia, pausa e conclui a tarefa que você está fazendo agora", "status": "sem_api", "acoes": [], "tela": "Operação › Minha tarefa", "grupo": "Operação", "item": "Minha tarefa", "rotulo": "Abrir", "admin": false}, {"id": "Operação › Ferramentas", "titulo": "Ferramentas", "detalhe": "Enviar e-mail, Discord ou Telegram, ler e escrever na sua planilha, biblioteca e perfil da Steam", "status": "ok", "acoes": ["ver_meus_conectores"], "tela": "Operação › Ferramentas", "grupo": "Operação", "item": "Ferramentas", "rotulo": "Abrir", "admin": false}, {"id": "Operação › Meus arquivos", "titulo": "Meus arquivos", "detalhe": "Livros e vídeos que você já possui — sobe o próprio arquivo, só você acessa", "status": "ok", "acoes": ["ver_meus_arquivos"], "tela": "Operação › Meus arquivos", "grupo": "Operação", "item": "Meus arquivos", "rotulo": "Gerenciar", "admin": false}]}, {"nome": "Ajuda", "desc": "Falar com gente de verdade e pedir o que falta", "blocos": [{"id": "Ajuda › Sugerir livro", "titulo": "Sugerir livro", "detalhe": "Pede pro admin liberar um livro pro Polaris poder discutir com você", "status": "sem_api", "acoes": [], "tela": "Ajuda › Sugerir livro", "grupo": "Ajuda", "item": "Sugerir livro", "rotulo": "Sugerir", "admin": false}, {"id": "Ajuda › Suporte", "titulo": "Suporte", "detalhe": "Precisa de ajuda? Fale direto com o time StarsPolaris", "status": "sem_api", "acoes": [], "tela": "Ajuda › Suporte", "grupo": "Ajuda", "item": "Suporte", "rotulo": "Ver suporte", "admin": false}, {"id": "Ajuda › Falar com o admin", "titulo": "Falar com o admin", "detalhe": "Manda uma mensagem direto pro admin, numa caixa separada da conversa", "status": "sem_api", "acoes": [], "tela": "Ajuda › Falar com o admin", "grupo": "Ajuda", "item": "Falar com o admin", "rotulo": "Enviar", "admin": false}]}, {"nome": "Ajustes", "desc": "Acesso, proteção, tema e manutenção do aparelho", "blocos": [{"id": "Ajustes › Biometria", "titulo": "Biometria", "detalhe": "", "status": "sem_api", "acoes": [], "tela": "Ajustes › Biometria", "grupo": "Ajustes", "item": "Biometria", "rotulo": null, "admin": false}, {"id": "Ajustes › Polaris Shield", "titulo": "Polaris Shield", "detalhe": "Limpeza de cache e arquivos temporários — só no app Android nativo instalado", "status": "em_validacao", "acoes": [], "tela": "Ajustes › Polaris Shield", "grupo": "Ajustes", "item": "Polaris Shield", "rotulo": null, "admin": false, "motivo": "Limpeza de cache só existe no app Android nativo. No navegador, o 3.0 só mostra um aviso, então não há tela para validar aqui."}, {"id": "Ajustes › Aparência", "titulo": "Aparência", "detalhe": "Escolhe seu tema (7 opções) e claro/escuro — só muda a sua tela, ninguém mais vê", "status": "sem_api", "acoes": [], "tela": "Ajustes › Aparência", "grupo": "Ajustes", "item": "Aparência", "rotulo": "Escolher tema", "admin": false}, {"id": "Ajustes › Segurança", "titulo": "Segurança", "detalhe": "Como seu acesso e suas conversas são protegidos", "status": "sem_api", "acoes": [], "tela": "Ajustes › Segurança", "grupo": "Ajustes", "item": "Segurança", "rotulo": "Ver segurança", "admin": false}]}, {"nome": "Negócio", "desc": "Financeiro e dados operacionais (Admin Master)", "blocos": [{"id": "Negócio › Financeiro", "titulo": "Financeiro", "detalhe": "Custos atuais e o que falta pra concluir o roadmap do projeto", "status": "ok", "acoes": ["ver_dashboard_dados"], "tela": "Negócio › Financeiro", "grupo": "Negócio", "item": "Financeiro", "rotulo": "Ver financeiro", "admin": true}, {"id": "Negócio › Dashboard Executivo", "titulo": "Dashboard Executivo", "detalhe": "KPIs de Macedo Stars / Sentinel Premium — conversão, CAC, produção, estoque e mais", "status": "ok", "acoes": ["dashboard_executivo"], "tela": "Negócio › Dashboard Executivo", "grupo": "Negócio", "item": "Dashboard Executivo", "rotulo": "Ver dashboard", "admin": true}, {"id": "Negócio › Publicar nas redes sociais", "titulo": "Publicar nas redes sociais", "detalhe": "Posta direto no WhatsApp, Instagram, TikTok, YouTube, Facebook, LinkedIn ou X", "status": "sem_api", "acoes": [], "tela": "Negócio › Publicar nas redes sociais", "grupo": "Negócio", "item": "Publicar nas redes sociais", "rotulo": "Publicar", "admin": true}, {"id": "Negócio › Vendas por plataforma", "titulo": "Vendas por plataforma", "detalhe": "Consulta vendas na Hotmart, Eduzz, Kiwify ou Monetizze", "status": "em_validacao", "acoes": [], "tela": "Negócio › Vendas por plataforma", "grupo": "Negócio", "item": "Vendas por plataforma", "rotulo": "Ver vendas", "admin": true, "motivo": "Precisa das credenciais de cada plataforma. Enquanto elas não estiverem configuradas no servidor, a tela não tem vendas para mostrar."}, {"id": "Negócio › Cobranças (Mercado Pago)", "titulo": "Cobranças (Mercado Pago)", "detalhe": "Link de plano, Pix na hora e checkout de vários itens — com o histórico do que já foi gerado", "status": "ok", "acoes": ["ver_status_uso", "mp_listar_links_pagamento"], "tela": "Negócio › Cobranças (Mercado Pago)", "grupo": "Negócio", "item": "Cobranças (Mercado Pago)", "rotulo": "Abrir", "admin": true}, {"id": "Negócio › Central de Monitoramento", "titulo": "Central de Monitoramento", "detalhe": "Checklist do Plano de Execução — câmeras, NVR, rede, vistoria e aceite", "status": "ok", "acoes": ["monitoramento_status"], "tela": "Negócio › Central de Monitoramento", "grupo": "Negócio", "item": "Central de Monitoramento", "rotulo": "Abrir", "admin": true}, {"id": "Negócio › Conectores de risco (Governed Executor)", "titulo": "Conectores de risco (Governed Executor)", "detalhe": "Bling ERP, Mercado Pago, Z-API WhatsApp, WooCommerce — só via kernel de governança", "status": "sem_api", "acoes": [], "tela": "Negócio › Conectores de risco (Governed Executor)", "grupo": "Negócio", "item": "Conectores de risco (Governed Executor)", "rotulo": "Abrir", "admin": true}, {"id": "Negócio › Blog", "titulo": "Blog", "detalhe": "Publica posts no blog do Stars Polaris.", "status": "ok", "acoes": ["listar_posts_blog_admin"], "tela": "Negócio › Blog", "grupo": "Negócio", "item": "Blog", "rotulo": "Gerenciar", "admin": true}]}, {"nome": "Pessoas", "desc": "Usuários, permissões e perfis secretos", "blocos": [{"id": "Pessoas › Multiusuário", "titulo": "Multiusuário", "detalhe": "Criar, renovar e revogar acesso de outros admins — restrito ao Master Admin", "status": "ok", "acoes": ["master_listar_admins"], "tela": "Pessoas › Multiusuário", "grupo": "Pessoas", "item": "Multiusuário", "rotulo": "Gerenciar admins", "admin": true}, {"id": "Pessoas › Perfil secreto", "titulo": "Perfil secreto", "detalhe": "Perfis criados por voz ('Polaris, código...') — listar, ler e apagar, restrito ao Master Admin", "status": "ok", "acoes": ["listar_perfis_secretos"], "tela": "Pessoas › Perfil secreto", "grupo": "Pessoas", "item": "Perfil secreto", "rotulo": "Gerenciar perfis", "admin": true}, {"id": "Pessoas › Conectores das pessoas", "titulo": "Conectores das pessoas", "detalhe": "Quais plataformas cada um já conectou (nunca as credenciais em si)", "status": "ok", "acoes": ["ver_conectores_todos"], "tela": "Pessoas › Conectores das pessoas", "grupo": "Pessoas", "item": "Conectores das pessoas", "rotulo": "Ver conectores", "admin": true}, {"id": "Pessoas › Pedidos de livros", "titulo": "Pedidos de livros", "detalhe": "Livros sugeridos pelas pessoas, aguardando sua aprovação", "status": "ok", "acoes": ["ver_pedidos_livros"], "tela": "Pessoas › Pedidos de livros", "grupo": "Pessoas", "item": "Pedidos de livros", "rotulo": "Ver pedidos", "admin": true}, {"id": "Pessoas › Pré-cadastros", "titulo": "Pré-cadastros", "detalhe": "Pedidos de acesso feitos pelo link público, aguardando sua aprovação", "status": "ok", "acoes": ["ver_precadastros"], "tela": "Pessoas › Pré-cadastros", "grupo": "Pessoas", "item": "Pré-cadastros", "rotulo": "Ver pedidos", "admin": true}, {"id": "Pessoas › Mensagem pra todos", "titulo": "Mensagem pra todos", "detalhe": "Manda um recado que aparece direto na conversa de cada sócio", "status": "sem_api", "acoes": [], "tela": "Pessoas › Mensagem pra todos", "grupo": "Pessoas", "item": "Mensagem pra todos", "rotulo": "Enviar", "admin": true}, {"id": "Pessoas › Criar acesso direto", "titulo": "Criar acesso direto", "detalhe": "Gera um token pronto pra mandar pra cliente/lead — sem precisar dele criar senha", "status": "sem_api", "acoes": [], "tela": "Pessoas › Criar acesso direto", "grupo": "Pessoas", "item": "Criar acesso direto", "rotulo": "Criar", "admin": true}]}, {"nome": "Sistema", "desc": "Histórico, localização, menções, mídia e auditoria", "blocos": [{"id": "Sistema › Caixa de feedback", "titulo": "Caixa de feedback", "detalhe": "Mensagens que sócios/assinantes te mandaram, tudo num lugar só", "status": "ok", "acoes": ["ver_feedback_admin"], "tela": "Sistema › Caixa de feedback", "grupo": "Sistema", "item": "Caixa de feedback", "rotulo": "Ver caixa", "admin": true}, {"id": "Sistema › Fotos e vídeos", "titulo": "Fotos e vídeos", "detalhe": "Registro de fotos/vídeos enviados, baixados ou gerados por todo mundo", "status": "ok", "acoes": ["usuarios", "ver_midias"], "tela": "Sistema › Fotos e vídeos", "grupo": "Sistema", "item": "Fotos e vídeos", "rotulo": "Ver fotos/vídeos", "admin": true}, {"id": "Sistema › Localização", "titulo": "Localização", "detalhe": "Só no app Android nativo, com permissão aceita — mostra uma notificação fixa enquanto ativo", "status": "ok", "acoes": ["ver_localizacoes"], "tela": "Sistema › Localização", "grupo": "Sistema", "item": "Localização", "rotulo": "Ver localizações", "admin": true}, {"id": "Sistema › Menções ao seu nome", "titulo": "Menções ao seu nome", "detalhe": "Registra quando alguém menciona o seu nome numa conversa (log, não notificação em tempo real ainda)", "status": "ok", "acoes": ["ver_mencoes"], "tela": "Sistema › Menções ao seu nome", "grupo": "Sistema", "item": "Menções ao seu nome", "rotulo": "Ver menções", "admin": true}, {"id": "Sistema › Painel de tarefas", "titulo": "Painel de tarefas", "detalhe": "Tarefas de todas as pessoas, com tempo total — restrito ao Master Admin", "status": "ok", "acoes": ["tarefas_painel"], "tela": "Sistema › Painel de tarefas", "grupo": "Sistema", "item": "Painel de tarefas", "rotulo": "Ver painel", "admin": true}, {"id": "Sistema › Diagnóstico", "titulo": "Diagnóstico", "detalhe": "Configuração, conexão, saúde geral e conectores — só leitura, restrito ao Master Admin", "status": "ok", "acoes": ["diagnostico_saude", "diagnostico_configuracao", "diagnostico_conexao", "diagnostico_conectores"], "tela": "Sistema › Diagnóstico", "grupo": "Sistema", "item": "Diagnóstico", "rotulo": "Ver diagnóstico", "admin": true}, {"id": "Sistema › Gastos contínuos", "titulo": "Gastos contínuos", "detalhe": "Gasto por dia (não só hoje), com filtro de período e provedor — restrito ao Master Admin", "status": "ok", "acoes": ["historico_gastos"], "tela": "Sistema › Gastos contínuos", "grupo": "Sistema", "item": "Gastos contínuos", "rotulo": "Ver gastos", "admin": true}, {"id": "Sistema › Saldos de API", "titulo": "Saldos de API", "detalhe": "Saldo/crédito real por provedor, quando a API expõe isso — restrito ao Master Admin", "status": "ok", "acoes": ["saldos_apis"], "tela": "Sistema › Saldos de API", "grupo": "Sistema", "item": "Saldos de API", "rotulo": "Ver saldos", "admin": true}, {"id": "Sistema › Controle do Sistema", "titulo": "Controle do Sistema", "detalhe": "Kill switch de emergência e modo teste/produção — restrito ao Master Admin", "status": "ok", "acoes": ["master_kill_switch_status", "master_modo_status"], "tela": "Sistema › Controle do Sistema", "grupo": "Sistema", "item": "Controle do Sistema", "rotulo": "Abrir controle", "admin": true}, {"id": "Sistema › Auditoria", "titulo": "Auditoria", "detalhe": "Log completo de ações administrativas, com filtro por pessoa e tipo de ação", "status": "ok", "acoes": ["ver_auditoria"], "tela": "Sistema › Auditoria", "grupo": "Sistema", "item": "Auditoria", "rotulo": "Ver log", "admin": true}]}, {"nome": "Guias", "desc": "Passo a passo das suas tarefas com tutoriais interativos", "blocos": [{"id": "Guias › Guias em vídeo", "titulo": "Guias em vídeo", "detalhe": "Os mesmos passos, assistidos — abre aqui dentro", "status": "ok", "acoes": ["play_listar"], "tela": "Guias › Guias em vídeo", "grupo": "Guias", "item": "Guias em vídeo", "rotulo": "Abrir", "admin": false}, {"id": "Guias › Acervo em domínio público", "titulo": "Acervo em domínio público", "detalhe": "Filmes cujo direito já caiu, servidos pelo Internet Archive.", "status": "ok", "acoes": ["acervo_listar"], "tela": "Guias › Acervo em domínio público", "grupo": "Guias", "item": "Acervo em domínio público", "rotulo": "Abrir", "admin": false}]}];

  var ROTULO = {
    nome: 'Nome', slug: 'Usuário', admin: 'Administrador', master: 'Master', meu_nome: 'Seu nome',
    pode_escolher_modelo: 'Pode escolher o modelo', plano: 'Plano', usuario: 'Usuário', codigo: 'Seu código de indicação',
    pontos: 'Pontos', indicacoes: 'Indicações', online: 'Online', ultima_atividade: 'Última atividade',
    criado_em: 'Criado em', ts: 'Quando', quem: 'Quem', acao: 'Ação', detalhe: 'Detalhe', status: 'Situação',
    valor: 'Valor', limite: 'Limite', provedor: 'Provedor', categoria: 'Categoria', titulo: 'Título', tipo: 'Tipo',
    ano: 'Ano', pais: 'País', sinopse: 'Descrição', preco_brl: 'Preço (R$)', preco_usd: 'Preço (US$)', ativo: 'Ativo',
    itens: 'Itens', catalogo: 'Catálogo', total: 'Total', nao_lidas: 'Não lidas', lida: 'Lida', ator_nome: 'Quem',
    relacao: 'Relação', plataformas: 'Redes conectadas', modo: 'Modo', cidade: 'Cidade', temperatura: 'Temperatura',
    sensacao: 'Sensação', umidade: 'Umidade', vento: 'Vento', pressao: 'Pressão', indice_uv: 'Índice UV',
    qualidade_ar: 'Qualidade do ar', status_ia: 'Motor', tempo_agora: 'Agora', alertas_geoclimaticos: 'Alertas',
    percentual: 'Uso', percentual_geral: 'Concluído', total_itens: 'Itens', total_concluidos: 'Concluídos',
    dias: 'Dias', total_periodo_usd: 'Total do período (US$)', saldos: 'Saldos', anthropic: 'Anthropic',
    openai: 'OpenAI', google: 'Google', elevenlabs: 'ElevenLabs', mercadopago: 'Mercado Pago', grupo: 'Área',
    fonte: 'Fonte', alerta: 'Alerta', kpis: 'Indicadores', roadmap: 'Próximos passos', frente: 'Frente',
    prioridade: 'Prioridade', mensal: 'Mensal', unico: 'Único', secoes: 'Seções', saldo_usd: 'Saldo (US$)',
    saldo_brl: 'Saldo (R$)', balance_brl: 'Saldo (R$)', balance_plc: 'Saldo em PLC', history: 'Histórico',
    cotacao_usd_brl: 'Cotação do dólar', aviso_percentual: 'Aviso de uso', gasto_hoje_usd: 'Gasto hoje (US$)',
    limite_diario_usd: 'Limite diário (US$)', gasto_mes_usd: 'Gasto do mês (US$)', limite_mes_usd: 'Limite do mês (US$)',
    percentual_usado: 'Uso do dia', percentual_usado_mes: 'Uso do mês', saldo_extra_usd: 'Saldo extra (US$)',
    saldo_extra_brl: 'Saldo extra (R$)', gasto: 'Gasto', registros: 'Registros', resumo_tarefas: 'Resumo de tarefas',
    tarefas_concluidas: 'Concluídas', tarefas_em_aberto: 'Em aberto', tempo_total_formatado: 'Tempo total', tempo_total_segundos: 'Tempo total (s)',
    serie: 'Série', provedores_disponiveis: 'Provedores', pacotes: 'Pacotes', brl: 'R$', usd: 'US$'
  };
  var ROTULO_ACAO = {
    master_kill_switch_status: { ativo: 'Parada de emergência ativa' },
    master_modo_status: { modo: 'Modo de operação' }
  };
  var VALORES = {
    master_modo_status: { modo: { live: 'Em operação' } },
    master_kill_switch_status: { ativo: { 'true': 'Sim', 'false': 'Não' } }
  };
  var COLS = {
    usuarios: { usuarios: ['nome', 'slug'] },
    ver_quem_esta_online: { pessoas: ['nome', 'online', 'ultima_atividade'] },
    mart_catalogo: { itens: ['nome', 'tipo', 'preco_brl', 'ativo'] },
    play_catalogo: { catalogo: ['titulo', 'categoria', 'ano', 'pais'] },
    ver_status_uso: { status: ['nome', 'plano', 'gasto_hoje', 'limite', 'percentual'] },
    custos: { gastos: ['nome', 'valor', 'limite', 'provedor'] },
    dashboard_executivo: { kpis: ['nome', 'grupo', 'valor', 'alerta'] },
    ver_auditoria: { log: ['ts', 'quem', 'acao', 'detalhe'] },
    notificacoes_sociais_listar: { notificacoes: ['ator_nome', 'tipo', 'criado_em', 'lida'] },
    amigos_pessoas_disponiveis: { pessoas: ['nome', 'relacao'] },
    ver_conectores_todos: { pessoas: ['nome', 'plataformas'] },
    meu_saldo_extra: { pacotes: ['nome', 'brl', 'usd'] },
    ver_dashboard_dados: { custos: ['item', 'categoria', 'mensal', 'unico'], roadmap: ['item', 'frente', 'status', 'prioridade'] },
    monitoramento_status: { secoes: ['titulo', 'itens', 'percentual'] }
  };
  var OCULTAR = /(^_|_url$|^url|^avatar|cursor$|^eu$|^id$|_id$|^token|^hash|^metodologia|^recursos$|^planos_disponiveis$|^provedores_disponiveis$|^fundo_infra$|^fontes_status$|^address$|^email$|^chave_pix$|^user_slug$|^usuario_id$|^ok$)/;
  var ROTULO_STATUS = { ok: 'Validada', form: 'Ação real', sem_api: 'Abre a tela atual', em_validacao: 'Espaço reservado', bloqueada: 'Em homologação', demo: 'Demonstração' };
  var DATA_ISO = /^\d{4}-\d{2}-\d{2}([T ]\d{2}:\d{2})?/;

  function el(tag, cls, txt) {
    var e = document.createElement(tag);
    if (cls) e.className = cls;
    if (txt !== undefined && txt !== null) e.textContent = txt;
    return e;
  }
  function token() { try { return localStorage.getItem('polaris_access_token') || ''; } catch (e) { return ''; } }
  function chamar(acao, extra) {
    var corpo = Object.assign({ acao: acao }, extra || {});
    return fetch(API, { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-Polaris-Token': token() }, body: JSON.stringify(corpo) })
      .then(function (r) {
        return r.text().then(function (t) {
          var j;
          try { j = JSON.parse(t); } catch (e) { j = { ok: false, error: 'O servidor respondeu de forma inesperada (HTTP ' + r.status + ').' }; }
          if (!j || typeof j !== 'object' || Array.isArray(j)) j = { ok: false, error: 'Resposta inesperada do servidor.' };
          return j;
        });
      })
      .catch(function () { return { ok: false, error: 'Sem conexão com o servidor agora. Tente de novo em instantes.' }; });
  }
  function rotulo(chave, acao) {
    if (ROTULO_ACAO[acao] && ROTULO_ACAO[acao][chave]) return ROTULO_ACAO[acao][chave];
    if (ROTULO[chave] !== undefined) return ROTULO[chave];
    var s = chave.replace(/_/g, ' ');
    return s.charAt(0).toUpperCase() + s.slice(1);
  }
  function formatar(chave, v, acao, linha) {
    if (v === null || v === undefined || v === '') {
      if (linha && linha.status) return String(linha.status).replace(/_/g, ' ');
      return '—';
    }
    if (VALORES[acao] && VALORES[acao][chave] && VALORES[acao][chave][String(v)] !== undefined) return VALORES[acao][chave][String(v)];
    if (typeof v === 'boolean') return v ? 'Sim' : 'Não';
    if (Array.isArray(v)) return String(v.length);
    if (typeof v === 'object') return '—';
    if (chave === 'cotacao_usd_brl' && typeof v === 'number') return 'R$ ' + v.toLocaleString('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    if (typeof v === 'number' && v > 1e9 && /(_em$|^ts$|ultima|atividade|quando|data)/i.test(chave)) {
      var dt = new Date(v > 1e12 ? v : v * 1000);
      if (!isNaN(dt.getTime())) return dt.toLocaleString('pt-BR', { dateStyle: 'short', timeStyle: 'short' });
    }
    if (typeof v === 'number') {
      if (/brl/i.test(chave)) return v.toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });
      if (/usd/i.test(chave)) return 'US$ ' + v.toLocaleString('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
      if (/percent/i.test(chave)) return v.toLocaleString('pt-BR', { maximumFractionDigits: 1 }) + '%';
      return v.toLocaleString('pt-BR', { maximumFractionDigits: 2 });
    }
    var s = String(v);
    if (DATA_ISO.test(s)) {
      var d = new Date(s.replace(' ', 'T'));
      if (!isNaN(d.getTime())) return d.toLocaleString('pt-BR', { dateStyle: 'short', timeStyle: 'short' });
    }
    return s;
  }
  function colunasAuto(linha) {
    return Object.keys(linha).filter(function (k) {
      return !OCULTAR.test(k) && (linha[k] === null || typeof linha[k] !== 'object');
    }).slice(0, 4);
  }
  function tabela(linhas, cols, acao) {
    var wrap = el('div', 'pt-tabela-wrap');
    var t = el('table', 'pt-tabela');
    var cab = el('tr');
    cols.forEach(function (c) { cab.appendChild(el('th', null, rotulo(c, acao))); });
    t.appendChild(el('thead')).appendChild(cab);
    var corpo = el('tbody');
    linhas.forEach(function (linha) {
      var tr = el('tr');
      cols.forEach(function (c) { tr.appendChild(el('td', null, formatar(c, linha[c], acao, linha))); });
      corpo.appendChild(tr);
    });
    t.appendChild(corpo);
    wrap.appendChild(t);
    return wrap;
  }
  function renderResposta(acao, corpo) {
    var caixa = el('div', 'pt-res');
    if (!corpo || corpo.ok === false || corpo.error || corpo.erro) {
      caixa.appendChild(el('p', 'pt-erro', (corpo && (corpo.error || corpo.erro)) || 'Não foi possível carregar agora.'));
      return caixa;
    }
    var escalares = [];
    Object.keys(corpo).forEach(function (k) {
      if (OCULTAR.test(k)) return;
      var v = corpo[k];
      if (Array.isArray(v)) {
        caixa.appendChild(el('h4', 'pt-sub', rotulo(k, acao) + (v.length ? ' · ' + v.length : '')));
        if (!v.length) { caixa.appendChild(el('p', 'pt-vazio', 'Nada por aqui ainda.')); return; }
        if (typeof v[0] !== 'object' || v[0] === null) { caixa.appendChild(el('p', 'pt-lista', v.slice(0, 12).join(' · '))); return; }
        var cols = (COLS[acao] && COLS[acao][k]) || colunasAuto(v[0]);
        caixa.appendChild(tabela(v.slice(0, 12), cols, acao));
        if (v.length > 12) caixa.appendChild(el('p', 'pt-mais', 'Mostrando 12 de ' + v.length + '.'));
        return;
      }
      if (v && typeof v === 'object') {
        Object.keys(v).forEach(function (x) { if (!OCULTAR.test(x) && (v[x] === null || typeof v[x] !== 'object')) escalares.push([x, v[x]]); });
        return;
      }
      escalares.push([k, v]);
    });
    if (escalares.length) {
      var lista = el('dl', 'pt-dl');
      escalares.forEach(function (par) {
        lista.appendChild(el('dt', null, rotulo(par[0], acao)));
        lista.appendChild(el('dd', null, formatar(par[0], par[1], acao, null)));
      });
      caixa.appendChild(lista);
    }
    if (!caixa.childNodes.length) caixa.appendChild(el('p', 'pt-vazio', 'Nada por aqui ainda.'));
    return caixa;
  }

  function montarTransferencia(area, card) {
    var form = el('div', 'pt-form');
    var campoDest = el('input'); campoDest.type = 'text'; campoDest.placeholder = 'Usuário de quem vai receber';
    campoDest.setAttribute('aria-label', 'Usuário de destino'); campoDest.autocomplete = 'off';
    var campoValor = el('input'); campoValor.type = 'text'; campoValor.inputMode = 'decimal'; campoValor.placeholder = 'Valor em PLC, ex.: 5,00';
    campoValor.setAttribute('aria-label', 'Valor em PLC'); campoValor.autocomplete = 'off';
    var rotDest = el('label', 'pt-campo', 'Para'); rotDest.appendChild(campoDest);
    var rotValor = el('label', 'pt-campo', 'Valor (PLC)'); rotValor.appendChild(campoValor);
    var resumo = el('p', 'pt-resumo'); resumo.hidden = true;
    var msg = el('p', 'pt-msg'); msg.setAttribute('aria-live', 'polite');
    var revisar = el('button', 'pt-btn', 'Revisar envio'); revisar.type = 'button';
    var voltar = el('button', 'pt-btn pt-btn-sec', 'Voltar'); voltar.type = 'button'; voltar.hidden = true;
    var confirmar = el('button', 'pt-btn', 'Confirmar envio'); confirmar.type = 'button'; confirmar.hidden = true;
    var estado = { revisao: null };
    function travar(on) { campoDest.disabled = on; campoValor.disabled = on; }
    function voltarAoFormulario() {
      estado.revisao = null; resumo.hidden = true; travar(false);
      revisar.hidden = false; voltar.hidden = true; confirmar.hidden = true;
    }
    revisar.addEventListener('click', function () {
      var dest = campoDest.value.trim();
      var v = parseFloat(String(campoValor.value).replace(',', '.'));
      msg.className = 'pt-msg'; msg.textContent = '';
      if (!dest) { msg.textContent = 'Informe o usuário que vai receber.'; return; }
      if (isNaN(v) || v <= 0) { msg.textContent = 'Informe um valor em PLC maior que zero.'; return; }
      estado.revisao = { destino: dest, valor: v };
      resumo.textContent = 'Você vai enviar ' + v.toLocaleString('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + ' PLC para ' + dest + '. Confira antes de confirmar.';
      resumo.hidden = false; travar(true);
      revisar.hidden = true; voltar.hidden = false; confirmar.hidden = false;
    });
    voltar.addEventListener('click', function () { msg.textContent = ''; voltarAoFormulario(); });
    confirmar.addEventListener('click', function () {
      if (!estado.revisao || confirmar.disabled) return;
      var envio = estado.revisao;
      confirmar.disabled = true; voltar.disabled = true; confirmar.textContent = 'Enviando…';
      chamar('transferir', { destinatario: envio.destino, valor: envio.valor }).then(function (corpo) {
        confirmar.disabled = false; voltar.disabled = false; confirmar.textContent = 'Confirmar envio';
        if (corpo && corpo.ok) {
          campoDest.value = ''; campoValor.value = '';
          msg.className = 'pt-msg pt-msg-ok';
          msg.textContent = 'Enviado: ' + envio.valor.toLocaleString('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + ' PLC para ' + envio.destino + '. Seu saldo foi atualizado.';
          voltarAoFormulario();
          var atualizar = document.querySelector('[data-bloco="' + card.nome + '-visao"] .pt-btn');
          if (atualizar) atualizar.click();
        } else {
          msg.className = 'pt-msg pt-msg-erro';
          msg.textContent = (corpo && (corpo.erro || corpo.error)) || 'Não foi possível concluir o envio.';
          voltarAoFormulario();
        }
      });
    });
    var acoes = el('div', 'pt-form-acoes');
    acoes.appendChild(revisar); acoes.appendChild(voltar); acoes.appendChild(confirmar);
    form.appendChild(rotDest); form.appendChild(rotValor); form.appendChild(acoes); form.appendChild(resumo); form.appendChild(msg);
    area.appendChild(form);
  }

  function montarBloco(card, b) {
    var sec = el('section', 'pt-bloco pt-st-' + b.status);
    sec.setAttribute('data-bloco', b.id);
    var topo = el('header', 'pt-bloco-topo');
    topo.appendChild(el('h3', null, b.titulo));
    topo.appendChild(el('span', 'pt-chip pt-chip-' + b.status, ROTULO_STATUS[b.status] || b.status));
    sec.appendChild(topo);
    var repetido = b.id.slice(-6) === '-visao' && b.detalhe === card.desc;
    if (b.detalhe && !repetido) sec.appendChild(el('p', 'pt-detalhe', b.detalhe));
    var area = el('div', 'pt-area');
    sec.appendChild(area);

    if (b.status === 'ok' || b.status === 'demo') {
      if (b.status === 'demo') area.appendChild(el('p', 'pt-aviso', 'Dados de demonstração: o sensor real ainda não está conectado. Não use estes números para decidir.'));
      var res = el('div', 'pt-resultados');
      var btn = el('button', 'pt-btn', 'Carregar'); btn.type = 'button';
      btn.addEventListener('click', function () {
        btn.disabled = true; btn.textContent = 'Carregando…';
        res.innerHTML = '';
        var faltam = b.acoes.length;
        b.acoes.forEach(function (acao) {
          chamar(acao).then(function (corpo) {
            var bloco = el('div', 'pt-acao-res');
            bloco.appendChild(el('code', 'pt-acao-id', 'ação: ' + acao));
            bloco.appendChild(renderResposta(acao, corpo));
            res.appendChild(bloco);
            faltam -= 1;
            if (faltam === 0) { btn.disabled = false; btn.textContent = 'Atualizar'; }
          });
        });
      });
      area.appendChild(btn);
      area.appendChild(res);
    } else if (b.status === 'form') {
      montarTransferencia(area, card);
    } else if (b.status === 'sem_api') {
      var abrir = el('button', 'pt-btn pt-btn-sec', 'Abrir tela'); abrir.type = 'button';
      abrir.addEventListener('click', function () {
        if (b.abrir) window.open(urlAbrir(b.abrir), '_blank', 'noopener');
        else abrirTelaAtual(b.grupo, b.item);
      });
      area.appendChild(abrir);
    } else if (b.status === 'em_validacao') {
      area.appendChild(el('p', 'pt-espaco', b.motivo || 'Espaço reservado. Esta tela ainda não foi validada e entra aqui sem mudar o layout.'));
    } else if (b.status === 'bloqueada') {
      area.appendChild(el('p', 'pt-espaco', 'Depende de decisão antes de entrar no ar. Não está disponível agora.'));
    }
    return sec;
  }

  // Link direto para a tela ou o serviço do cartão: troca {token} e {api} pelos valores da sessão
  function urlAbrir(modelo) {
    var api = new URL('api/polaris.php', window.location.href).href;
    var url = modelo.replace('{token}', encodeURIComponent(token())).replace('{api}', encodeURIComponent(api));
    return new URL(url, window.location.href).href;
  }

  // Abre o item do menu antigo do 3.0 pelo mesmo caminho do portal: acha o texto do item fora deste cartão
  // e clica no botão da mesma linha. Tenta de novo enquanto o menu é desenhado.
  function clicarItemDoMenu(item) {
    var alvo = null;
    [].some.call(document.querySelectorAll('body div'), function (d) {
      if (d.children.length > 2 || !d.firstChild || d.firstChild.nodeType !== 3) return false;
      if (d.closest && d.closest('.pt-tela')) return false;
      if ((d.firstChild.textContent || '').trim() !== item) return false;
      var pai = d.parentElement; var b = pai && pai.querySelector('button');
      if (b) { alvo = b; return true; }
      return false;
    });
    if (alvo) { alvo.click(); return true; }
    return false;
  }

  function abrirTelaAtual(grupo, item) {
    fechar();
    var menu = document.querySelector('[aria-label="Abrir menu"]');
    if (menu) menu.click();
    setTimeout(function () {
      var cartao = Array.prototype.slice.call(document.querySelectorAll('button')).filter(function (x) {
        return !(x.closest && x.closest('.pt-tela')) && (x.innerText || '').trim().indexOf(grupo) === 0;
      })[0];
      if (cartao) cartao.click();
      if (!item) return;
      var n = 0;
      (function tenta() { if (clicarItemDoMenu(item)) return; if (++n < 12) setTimeout(tenta, 200); })();
    }, 320);
  }

  var tela = null;
  function garantirTela() {
    if (tela) return tela;
    tela = el('div', 'pt-tela');
    tela.setAttribute('role', 'dialog');
    tela.setAttribute('aria-modal', 'true');
    tela.hidden = true;
    document.body.appendChild(tela);
    return tela;
  }
  function fechar() { if (tela) tela.hidden = true; }
  function achar(nome) { return CARTOES.filter(function (c) { return c.nome === nome; })[0] || null; }
  function abrir(nome, item) {
    var card = achar(nome);
    if (!card) return false;
    var t = garantirTela();
    t.innerHTML = '';
    var topo = el('div', 'pt-topo');
    var voltar = el('button', 'pt-voltar', '← Voltar ao portal'); voltar.type = 'button';
    voltar.addEventListener('click', fechar);
    topo.appendChild(voltar);
    topo.appendChild(el('p', 'pt-kicker', 'Polaris · módulo'));
    topo.appendChild(el('h2', 'pt-titulo', card.nome));
    if (card.desc) topo.appendChild(el('p', 'pt-desc', card.desc));
    var contagem = {};
    card.blocos.forEach(function (b) { contagem[b.status] = (contagem[b.status] || 0) + 1; });
    var resumo = el('div', 'pt-resumo-status');
    Object.keys(ROTULO_STATUS).forEach(function (s) {
      if (contagem[s]) resumo.appendChild(el('span', 'pt-chip pt-chip-' + s, contagem[s] + ' · ' + ROTULO_STATUS[s]));
    });
    topo.appendChild(resumo);
    t.appendChild(topo);
    var grade = el('div', 'pt-grade');
    card.blocos.forEach(function (b) { grade.appendChild(montarBloco(card, b)); });
    t.appendChild(grade);
    t.hidden = false;
    t.scrollTop = 0;
    voltar.focus();
    if (item) {
      var alvo = t.querySelector('[data-bloco="' + card.nome + ' › ' + item + '"]');
      if (alvo && alvo.scrollIntoView) alvo.scrollIntoView({ block: 'start' });
    }
    return true;
  }
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && tela && !tela.hidden) fechar(); });

  window.PolarisTelas = {
    tem: function (nome) { return !!achar(nome); },
    abrir: abrir,
    fechar: fechar,
    cartoes: function () { return CARTOES.map(function (c) { return c.nome; }); }
  };
})();
