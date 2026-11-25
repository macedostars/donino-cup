/* Polaris Telas 5.0 — OriginKit Full Design System
   Mapeia os módulos do portal e ações de api/polaris.php + telas interativas (#root / URLs). */
(function () {
  'use strict';
  var API = 'api/polaris.php';

  var COR_MODULO = {
    'Painel': '#4fc3f7',
    'Núcleo': '#8ab4ff',
    'Polaris Bank': '#2FE0C8',
    'Polaris Mart': '#FF9F1C',
    'Polaris Play': '#ff6e8a',
    'Radar Stars Polaris': '#5eead4',
    'Área de Jogos': '#a78bfa',
    'Live Location': '#38bdf8',
    'Chamadas': '#60a5fa',
    'Polaris Community': '#f472b6',
    'Saldo': '#34d399',
    'Operação': '#fbbf24',
    'Ajuda': '#fb923c',
    'Ajustes': '#94a3b8',
    'Negócio': '#F5B83D',
    'Pessoas': '#7dd3fc',
    'Sistema': '#6ee7b7',
    'Guias': '#c4b5fd',
    'Polaris Security': '#ff5c7a',
    'Central Master': '#F5B83D'
  };

  /* Definição dos formulários interativos reais (enviam POST para api/polaris.php) */
  var FORMS = {
    transferir: {
      titulo: 'Transferir PLC',
      btn: 'Enviar PLC',
      confirmar: true,
      campos: [
        { k: 'destinatario', lbl: 'Destinatário (usuário ou carteira)', req: true, ph: 'ex.: slug-usuario' },
        { k: 'valor_plc', lbl: 'Quantidade (PLC)', tipo: 'number', step: '0.01', req: true, ph: '10.00' },
        { k: 'memo', lbl: 'Descrição (opcional)', ph: 'Pagamento, presente...' }
      ]
    },
    // Depósito no Polaris Bank (acao pix_deposito): cobrança Pix do Mercado Pago com o dono na referência; o saldo só
    // sobe quando o Mercado Pago confirma (webhook ou conciliação). Serve qualquer cliente, não só o admin.
    pix_deposito: {
      titulo: 'Depositar com Pix',
      btn: 'Gerar Pix para depositar',
      campos: [
        { k: 'valor', lbl: 'Valor do depósito (R$)', tipo: 'number', step: '0.01', req: true, ph: '50.00' }
      ]
    },
    mp_criar_pagamento_pix: {
      titulo: 'Gerar Pix (Mercado Pago)',
      btn: 'Gerar código Pix',
      campos: [
        { k: 'valor_brl', lbl: 'Valor (R$)', tipo: 'number', step: '0.01', req: true, ph: '50.00' },
        { k: 'descricao', lbl: 'Descrição', ph: 'Depósito Polaris Bank' }
      ]
    },
    mp_criar_link_pagamento: {
      titulo: 'Criar Link de Pagamento',
      btn: 'Gerar Link',
      campos: [
        { k: 'titulo', lbl: 'Título da cobrança', req: true, ph: 'Plano Mensal' },
        { k: 'valor_brl', lbl: 'Valor (R$)', tipo: 'number', step: '0.01', req: true, ph: '99.90' }
      ]
    },
    comprar_saldo_extra: {
      titulo: 'Comprar Saldo Extra',
      btn: 'Solicitar Recarga',
      campos: [
        { k: 'pacote', lbl: 'Pacote / Valor (US$)', req: true, ph: '5 ou 10' }
      ]
    },
    mart_comprar: {
      titulo: 'Comprar no Polaris Mart',
      btn: 'Confirmar Compra',
      confirmar: true,
      campos: [
        { k: 'produto_id', lbl: 'ID do Produto', req: true, ph: 'ex.: prod-01' },
        { k: 'quantidade', lbl: 'Quantidade', tipo: 'number', val: '1', req: true }
      ]
    },
    mart_salvar_produto: {
      titulo: 'Cadastrar / Atualizar Produto no Mart',
      btn: 'Salvar Produto',
      campos: [
        { k: 'produto_id', lbl: 'ID único (sem espaços)', req: true, ph: 'ex.: pacote-ia-pro' },
        { k: 'nome', lbl: 'Nome do produto', req: true, ph: 'Ex.: Consultoria Automação' },
        { k: 'preco_dolar', lbl: 'Preço em Dólar (US$)', tipo: 'number', step: '0.01', req: true, ph: '19.90' },
        { k: 'estoque', lbl: 'Estoque disponível', tipo: 'number', val: '10', req: true },
        { k: 'tipo', lbl: 'Tipo (interno ou afiliado)', val: 'interno', ph: 'interno' },
        { k: 'url_afiliado', lbl: 'Link do parceiro (https:// se afiliado)', ph: 'https://...' },
        { k: 'descricao', lbl: 'Descrição', tipo: 'textarea', ph: 'Detalhes comerciais do item' }
      ]
    },
    importar_iptv: {
      titulo: 'Importar Canais IPTV (.m3u / .m3u8)',
      btn: 'Importar Lista IPTV',
      campos: [
        { k: 'url', lbl: 'URL da lista M3U (padrão: TV Brasil)', val: 'https://iptv-org.github.io/iptv/countries/br.m3u', req: true, ph: 'https://...' }
      ]
    },
    salvar_sobre_mim: {
      titulo: 'Atualizar Sobre Mim',
      btn: 'Salvar perfil privado',
      campos: [
        { k: 'texto', lbl: 'O que o Polaris deve lembrar sobre você', tipo: 'textarea', req: true, ph: 'Suas preferências, rotina, objetivos...' }
      ]
    },
    salvar_meu_perfil: {
      titulo: 'Atualizar Dados do Perfil',
      btn: 'Salvar perfil',
      campos: [
        { k: 'nome', lbl: 'Nome de exibição', req: true, ph: 'Seu nome' }
      ]
    },
    gerar_voz: {
      titulo: 'Sintetizar Voz (TTS)',
      btn: 'Gerar áudio',
      campos: [
        { k: 'texto', lbl: 'Texto para falar', tipo: 'textarea', req: true, ph: 'Digite a frase para o Polaris falar...' }
      ]
    },
    solicitar_livro: {
      titulo: 'Sugerir Livro ao Admin',
      btn: 'Enviar sugestão',
      campos: [
        { k: 'titulo', lbl: 'Título do livro', req: true, ph: 'Nome do livro e autor' },
        { k: 'motivo', lbl: 'Por que gostaria desse livro?', tipo: 'textarea', ph: 'Opcional' }
      ]
    },
    enviar_feedback_admin: {
      titulo: 'Falar com o Admin / Suporte',
      btn: 'Enviar mensagem',
      campos: [
        { k: 'mensagem', lbl: 'Sua mensagem', tipo: 'textarea', req: true, ph: 'Descreva sua dúvida, pedido ou feedback...' }
      ]
    },
    iniciar_tarefa: {
      titulo: 'Nova Tarefa',
      btn: 'Iniciar Tarefa',
      campos: [
        { k: 'titulo', lbl: 'Nome da tarefa', req: true, ph: 'Ex.: Revisar relatório' }
      ]
    },
    adicionar_contato: {
      titulo: 'Adicionar Contato',
      btn: 'Salvar Contato',
      campos: [
        { k: 'nome', lbl: 'Nome', req: true, ph: 'Nome completo' },
        { k: 'contato', lbl: 'Telefone ou e-mail', req: true, ph: '+55... ou email@...' }
      ]
    },
    solicitar_mudanca_plano: {
      titulo: 'Solicitar Upgrade de Plano',
      btn: 'Enviar Pedido',
      campos: [
        { k: 'plano', lbl: 'Plano desejado', req: true, ph: 'pro / master / familiar' }
      ]
    },
    rewards_resgatar: {
      titulo: 'Resgatar Pontos',
      btn: 'Resgatar',
      confirmar: true,
      campos: [
        { k: 'pontos', lbl: 'Quantidade de pontos', tipo: 'number', req: true, ph: '100' }
      ]
    },
    chamada_tocar: {
      titulo: 'Iniciar Chamada',
      btn: 'Chamar agora',
      campos: [
        { k: 'destinatario', lbl: 'Usuário (slug)', req: true, ph: 'ex.: usuario-destino' }
      ]
    },
    atualizar_localizacao: {
      titulo: 'Atualizar Minha Localização',
      btn: 'Enviar GPS',
      campos: [
        { k: 'lat', lbl: 'Latitude', req: true, ph: '-23.5505' },
        { k: 'lng', lbl: 'Longitude', req: true, ph: '-46.6333' }
      ]
    },
    publicar_post_blog: {
      titulo: 'Publicar no Blog',
      btn: 'Publicar Post',
      campos: [
        { k: 'titulo', lbl: 'Título', req: true, ph: 'Novidades Stars Polaris' },
        { k: 'conteudo', lbl: 'Conteúdo', tipo: 'textarea', req: true, ph: 'Escreva o artigo...' }
      ]
    },
    postar_rede_social: {
      titulo: 'Publicar nas Redes Sociais',
      btn: 'Publicar',
      campos: [
        { k: 'rede', lbl: 'Rede (instagram, x, linkedin, facebook, whatsapp)', req: true, ph: 'instagram' },
        { k: 'texto', lbl: 'Texto da publicação', tipo: 'textarea', req: true, ph: 'Conteúdo do post...' }
      ]
    },
    enviar_email: {
      titulo: 'Enviar E-mail',
      btn: 'Enviar E-mail',
      campos: [
        { k: 'para', lbl: 'Para', req: true, ph: 'destino@exemplo.com' },
        { k: 'assunto', lbl: 'Assunto', req: true, ph: 'Assunto' },
        { k: 'mensagem', lbl: 'Mensagem', tipo: 'textarea', req: true }
      ]
    },
    enviar_mensagem_todos: {
      titulo: 'Comunicado Geral (Todos)',
      btn: 'Enviar para todos',
      confirmar: true,
      campos: [
        { k: 'mensagem', lbl: 'Mensagem para todos os membros', tipo: 'textarea', req: true }
      ]
    },
    admin_criar_acesso_direto: {
      titulo: 'Criar Acesso Direto',
      btn: 'Gerar Token',
      campos: [
        { k: 'nome', lbl: 'Nome do convidado/lead', req: true, ph: 'Nome completo' },
        { k: 'plano', lbl: 'Plano inicial', ph: 'free / pro / plus / premium' }
      ]
    },
    criar_notificacao: {
      titulo: 'Criar Notificação',
      btn: 'Disparar Notificação',
      campos: [
        { k: 'titulo', lbl: 'Título', req: true },
        { k: 'mensagem', lbl: 'Mensagem', tipo: 'textarea', req: true }
      ]
    }
  };

  /* Todos os 20 módulos e suas funções completas */
  var MODULOS = [
    {
      nome: 'Painel',
      desc: 'Visão geral do dia — presença ao vivo, uso e alertas do ecossistema',
      hero: ['ver_quem_esta_online', 'meu_resumo_atividade'],
      blocos: [
        { id: 'Painel-online', titulo: 'Quem está online agora', detalhe: 'Membros ativos nos últimos 5 minutos e resumo de atividade.', acoes: ['ver_quem_esta_online', 'meu_resumo_atividade'], abrirApp: true },
        { id: 'Painel-notif', titulo: 'Notificações & Alertas', detalhe: 'Avisos recentes do sistema e marcação de leitura.', acoes: ['ver_notificacoes', 'marcar_notificacao_lida'] }
      ]
    },
    {
      nome: 'Núcleo',
      desc: 'A mente e os sentidos do Polaris — voz, memória, conversas, visão e busca',
      hero: ['ver_sobre_mim', 'versiculo_do_dia'],
      blocos: [
        { id: 'Voz', titulo: 'Voz & Síntese', detalhe: 'Reconhecimento de voz ao vivo e geração de áudio.', acoes: ['gerar_voz'], form: 'gerar_voz', abrirApp: true, item: 'Voz' },
        { id: 'Memória', titulo: 'Memória Criptografada', detalhe: 'Histórico entre sessões protegido com AES-256.', acoes: ['historico'], item: 'Memória' },
        { id: 'Conversas', titulo: 'Conversas & Gestão', detalhe: 'Listar, abrir, renomear, avaliar ou limpar conversas.', acoes: ['historico_conversas', 'ver_conversa', 'renomear_conversa', 'apagar_conversa', 'apagar_mensagem', 'avaliar_resposta'], item: 'Conversas' },
        { id: 'Sobre mim', titulo: 'Sobre mim & Perfil', detalhe: 'Memória privada e dados pessoais do seu perfil.', acoes: ['ver_sobre_mim'], form: 'salvar_sobre_mim', extraForms: ['salvar_meu_perfil'], item: 'Sobre mim' },
        { id: 'Busca na web', titulo: 'Busca na web & Visão', detalhe: 'Pesquisa em tempo real e análise de imagens no chat principal.', abrirApp: true, item: 'Busca na web' },
        { id: 'Versículo do dia', titulo: 'Versículo do dia', detalhe: 'Leitura diária (ACF, domínio público).', acoes: ['versiculo_do_dia'], item: 'Versículo do dia' }
      ]
    },
    {
      nome: 'Polaris Bank',
      desc: 'Carteira digital, transferências PLC, Pix, checkout Mercado Pago e extrato',
      hero: ['meu_saldo_extra', 'meu_plano'],
      blocos: [
        { id: 'Polaris Bank — Carteira', titulo: 'Carteira & Saldo Extra', detalhe: 'Saldo extra em dólares/reais e recarga rápida.', acoes: ['meu_saldo_extra', 'meu_plano'], form: 'comprar_saldo_extra', abrirApp: true, item: 'Polaris Bank — Carteira' },
        { id: 'Transferir / Sacar', titulo: 'Transferir PLC', detalhe: 'Envie Polaris Coin para outro usuário com revisão.', form: 'transferir', item: 'Transferir / Sacar' },
        { id: 'Depositar via Pix', titulo: 'Depositar com Pix (Mercado Pago)', detalhe: 'Cobrança Pix no seu nome. O saldo sobe quando o Mercado Pago confirmar o pagamento.', form: 'pix_deposito' },
        { id: 'Cobranças Mercado Pago', titulo: 'Cobranças & Links (Mercado Pago)', detalhe: 'Checkout único, cartão, link de pagamento e Pix avulso.', acoes: ['mp_chave_publica', 'mp_criar_checkout_unico', 'mp_criar_pagamento_cartao', 'mp_diagnosticar_link', 'checkout_self_service'], form: 'mp_criar_pagamento_pix', extraForms: ['mp_criar_link_pagamento'], admin: true },
        { id: 'Extrato Bancário', titulo: 'Extrato Bancário', detalhe: 'Entradas, saídas e saldo após cada lançamento.', acoes: ['meu_extrato'], abrirApp: true, item: 'Extrato Bancário' }
      ]
    },
    {
      nome: 'Polaris Mart',
      desc: 'Marketplace oficial de produtos e serviços Stars Polaris',
      hero: ['mart_catalogo', 'meu_saldo_extra'],
      blocos: [
        { id: 'Mart-catalogo', titulo: 'Catálogo Oficial', detalhe: 'Navegue pelos itens disponíveis e confira seu saldo.', acoes: ['mart_catalogo', 'meu_saldo_extra'], form: 'mart_comprar', abrirApp: true, item: 'Polaris Mart — Marketplace' },
        { id: 'Mart-admin', titulo: 'Gestão do Catálogo (Admin)', detalhe: 'Cadastrar ou atualizar produtos do marketplace.', acoes: ['mart_catalogo'], form: 'mart_salvar_produto', admin: true }
      ]
    },
    {
      nome: 'Polaris Play',
      desc: 'Cinema, séries, TV Brasil ao vivo (IPTV) e acervo em domínio público',
      hero: ['play_catalogo'],
      blocos: [
        { id: 'Polaris Play — Cinema & IPTV', titulo: 'Cinema, Séries & IPTV', detalhe: 'Catálogo completo com abertura direta do player HLS/MP4 no app.', acoes: ['play_catalogo', 'play_marcar', 'verificar_video'], abrirApp: true, item: 'Polaris Play — Cinema & IPTV' },
        { id: 'Acervo em domínio público', titulo: 'Acervo & Biblioteca', detalhe: 'Obras em domínio público e registro de downloads.', acoes: ['acervo_listar', 'acervo_marcar', 'ver_biblioteca', 'registrar_download'], abrirApp: true, item: 'Acervo em domínio público' },
        { id: 'Guias em vídeo', titulo: 'Guias em vídeo', detalhe: 'Tutoriais passo a passo em vídeo.', acoes: ['play_listar', 'guias_disponiveis', 'guia_verificar_acesso'], abrirApp: true, item: 'Guias em vídeo' },
        { id: 'Play-admin', titulo: 'Importar Canais IPTV & Catálogo (Admin)', detalhe: 'Carrega canais de TV Brasil IPTV (.m3u) e executa o seeder do catálogo no servidor.', acoes: ['play_seeder'], form: 'importar_iptv', admin: true }
      ]
    },
    {
      nome: 'Radar Stars Polaris',
      desc: 'Simulador tático 3D ultra-realista com telemetria e radar WGS84',
      hero: ['ver_localizacoes'],
      blocos: [
        { id: 'Radar & GPS ao Vivo', titulo: 'Radar Tático 3D & GPS', detalhe: 'Abre o radar WGS84 ao vivo com telemetria em tempo real.', acoes: ['radar_stars_polaris', 'maps_chave_publica'], abrir: 'radar/index.html', abrirApp: true, item: 'Radar & GPS ao Vivo' }
      ]
    },
    {
      nome: 'Área de Jogos',
      desc: 'Mundo Simulado 3D e Mundo Real (GPS), multiplayer ao vivo e Steam',
      hero: ['jogos_disponiveis'],
      blocos: [
        { id: 'Área de Jogos', titulo: 'Lobby de Jogos & Acesso', detalhe: 'Verifica acesso da conta, jogos liberados e perfil Steam.', acoes: ['jogos_disponiveis', 'jogo_verificar_acesso', 'ver_steam_perfil'], abrir: 'https://starspolaris.com/jogos/#token={token}', item: 'Área de Jogos' },
        { id: 'Área de Jogos (Mundo Simulado)', titulo: 'Mundo Simulado 3D', detalhe: 'Entrar no universo 3D multiplayer ao vivo.', abrir: 'https://starspolaris.com/jogos/mundo-simulado/#token={token}', item: 'Área de Jogos (Mundo Simulado)' },
        { id: 'Mundo Real (GPS)', titulo: 'Mundo Real (GPS)', detalhe: 'Modo GPS sincronizado com sua posição geográfica.', abrir: 'https://starspolaris.com/jogos/mundo-real/#token={token}', item: 'Mundo Real (GPS)' }
      ]
    },
    {
      nome: 'Live Location',
      desc: 'Mapa tático de satélite, coordenadas GPS e Globo 3D da comunidade',
      hero: ['ver_localizacoes', 'live_location_disponivel'],
      blocos: [
        { id: 'Mapa Tático Stars Polaris (GPS)', titulo: 'Mapa Tático & Globo 3D', detalhe: 'Posições ao vivo, verificação de acesso e abertura do Mapa/Globo 3D.', acoes: ['ver_localizacoes', 'live_location_disponivel', 'live_location_verificar_acesso', 'maps_chave_publica'], form: 'atualizar_localizacao', abrir: 'community/mapa/', abrirApp: true, item: 'Mapa Tático Stars Polaris (GPS)' }
      ]
    },
    {
      nome: 'Chamadas',
      desc: 'Salas de voz e vídeo em tempo real entre membros e suporte',
      hero: ['chamadas_disponivel', 'chamada_listar_pessoas'],
      blocos: [
        { id: 'Chamadas Stars Polaris', titulo: 'Contatos Online & Sala WebRTC', detalhe: 'Veja quem está disponível, gere token de chamada ou entre na sala ao vivo.', acoes: ['chamadas_disponivel', 'chamada_verificar_acesso', 'chamada_listar_pessoas', 'chamada_token_agora'], form: 'chamada_tocar', abrir: 'https://starspolaris.com/calls/?php={api}#token={token}', abrirApp: true, item: 'Chamadas Stars Polaris' }
      ]
    },
    {
      nome: 'Polaris Community',
      desc: 'Feed de publicações, stories de 24h, amigos, chat privado e Globo 3D',
      hero: ['feed_listar', 'notificacoes_sociais_listar', 'amigos_listar'],
      blocos: [
        { id: 'Feed', titulo: 'Feed & Portal Community', detalhe: 'Publicações e stories de 24h com acesso ao portal social completo.', acoes: ['feed_listar'], abrir: 'community/', item: 'Feed' },
        { id: 'Amigos', titulo: 'Amigos & Rede', detalhe: 'Pedidos recebidos, sugestões de amizade e bloqueios.', acoes: ['amigos_listar', 'amigos_pessoas_disponiveis', 'usuario_bloqueados_listar'], item: 'Amigos' },
        { id: 'Chat privado', titulo: 'Chat privado', detalhe: 'Conversas diretas entre membros.', acoes: ['chats_listar'], abrir: 'community/', item: 'Chat privado' },
        { id: 'Notificações da comunidade', titulo: 'Notificações sociais', detalhe: 'Curtidas, comentários, pedidos e menções.', acoes: ['notificacoes_sociais_listar'], item: 'Notificações da comunidade' }
      ]
    },
    {
      nome: 'Saldo',
      desc: 'Seu plano, consumo diário/mensal, recompensas e desempenho',
      hero: ['meu_plano', 'meu_saldo_extra', 'rewards_saldo'],
      blocos: [
        { id: 'Meu plano', titulo: 'Meu Plano & Upgrade', detalhe: 'Limites diário e mensal, saldo extra e pedido de mudança de plano.', acoes: ['meu_plano', 'meu_saldo_extra', 'aprovar_mudanca_plano'], form: 'solicitar_mudanca_plano', item: 'Meu plano' },
        { id: 'Recompensas', titulo: 'Recompensas & Indicações', detalhe: 'Pontos, código de indicação, cashback e resgate.', acoes: ['rewards_saldo', 'rewards_gerar_codigo_indicacao', 'rewards_minhas_indicacoes', 'rewards_listar_todas_indicacoes', 'rewards_creditar_cashback', 'rewards_marcar_indicacao_convertida', 'ver_status_uso'], form: 'rewards_resgatar', item: 'Recompensas' },
        { id: 'Extrato', titulo: 'Extrato & Mart', detalhe: 'Lançamentos financeiros e catálogo.', acoes: ['meu_extrato', 'mart_catalogo'], item: 'Extrato' },
        { id: 'Meu desempenho', titulo: 'Meu Desempenho & Ranking', detalhe: 'Evolução de projetos, salvar ou remover ranking.', acoes: ['ver_ranking', 'salvar_ranking', 'remover_ranking'], item: 'Meu desempenho' },
        { id: 'Custo de todos', titulo: 'Custo de todos (Admin)', detalhe: 'Consolidado de custos por usuário.', acoes: ['custos'], admin: true, item: 'Custo de todos' }
      ]
    },
    {
      nome: 'Operação',
      desc: 'Tarefas em andamento, conectores pessoais, arquivos, contatos e planilhas',
      hero: ['ver_meus_conectores', 'ver_meus_arquivos'],
      blocos: [
        { id: 'Minha tarefa', titulo: 'Minhas Tarefas', detalhe: 'Inicie, pause e conclua tarefas com cronômetro integrado.', acoes: ['pausar_tarefa', 'concluir_tarefa'], form: 'iniciar_tarefa', item: 'Minha tarefa' },
        { id: 'Ferramentas', titulo: 'Conectores & Mensageria', detalhe: 'E-mail, Discord, Telegram, Steam e planilhas.', acoes: ['ver_meus_conectores', 'salvar_conector_pessoal', 'remover_conector_pessoal', 'enviar_telegram', 'enviar_discord', 'ler_planilha', 'escrever_planilha'], form: 'enviar_email', item: 'Ferramentas' },
        { id: 'Meus arquivos', titulo: 'Meus Arquivos Privados', detalhe: 'Upload, download e remoção de livros e mídias pessoais.', acoes: ['ver_meus_arquivos', 'upload_arquivo_pessoal', 'baixar_arquivo_pessoal', 'remover_arquivo_pessoal'], item: 'Meus arquivos' },
        { id: 'Contatos', titulo: 'Meus Contatos', detalhe: 'Listar, adicionar, importar e remover contatos.', acoes: ['ver_meus_contatos', 'importar_contatos', 'remover_contato'], form: 'adicionar_contato' }
      ]
    },
    {
      nome: 'Ajuda',
      desc: 'Sugerir livros, suporte técnico e contato direto com o administrador',
      hero: [],
      blocos: [
        { id: 'Sugerir livro', titulo: 'Sugerir Livro', detalhe: 'Peça ao admin a inclusão de um livro na biblioteca do Polaris.', form: 'solicitar_livro', item: 'Sugerir livro' },
        { id: 'Falar com o admin', titulo: 'Suporte & Falar com o Admin', detalhe: 'Envie uma mensagem direta para a equipe Stars Polaris.', form: 'enviar_feedback_admin', abrirApp: true, item: 'Falar com o admin' }
      ]
    },
    {
      nome: 'Ajustes',
      desc: 'Biometria, Polaris Shield, aparência (7 temas) e segurança da conta',
      hero: [],
      blocos: [
        { id: 'Aparência', titulo: 'Aparência & Temas', detalhe: 'Escolha entre os 7 temas visuais e modo claro/escuro no app.', abrirApp: true, item: 'Aparência' },
        { id: 'Biometria', titulo: 'Biometria & Segurança', detalhe: 'Configurações de acesso biométrico e proteção de sessão.', abrirApp: true, item: 'Biometria' },
        { id: 'Polaris Shield', titulo: 'Polaris Shield', detalhe: 'Proteção e limpeza de cache no aplicativo Android nativo.', abrirApp: true, item: 'Polaris Shield' }
      ]
    },
    {
      nome: 'Negócio',
      desc: 'Dashboard executivo, vendas, cobranças, redes sociais, blog e Governed Executor',
      hero: ['dashboard_executivo', 'ver_dashboard_dados'],
      blocos: [
        { id: 'Dashboard Executivo', titulo: 'Dashboard Executivo & Financeiro', detalhe: 'KPIs, roadmap, leads e vendas por plataforma.', acoes: ['dashboard_executivo', 'ver_dashboard_dados', 'salvar_dashboard_dados', 'ver_vendas_plataforma', 'ver_leads'], admin: true, item: 'Dashboard Executivo' },
        { id: 'Cobranças (Mercado Pago)', titulo: 'Cobranças (Mercado Pago)', detalhe: 'Links gerados, status de uso e criação de novas cobranças.', acoes: ['ver_status_uso', 'mp_listar_links_pagamento', 'mp_diagnosticar_link'], form: 'mp_criar_link_pagamento', admin: true, item: 'Cobranças (Mercado Pago)' },
        { id: 'Publicar nas redes sociais', titulo: 'Redes Sociais & Blog', detalhe: 'Publique nas redes sociais e gerencie posts do blog oficial.', acoes: ['listar_posts_blog_admin', 'editar_post_blog', 'excluir_post_blog'], form: 'postar_rede_social', extraForms: ['publicar_post_blog'], admin: true, item: 'Publicar nas redes sociais' },
        { id: 'Central de Monitoramento', titulo: 'Central de Monitoramento (Security)', detalhe: 'Checklist CFTV, câmeras, NVR, rede, vistoria e aceite.', acoes: ['monitoramento_status'], admin: true, abrirApp: true, item: 'Central de Monitoramento' },
        { id: 'Conectores de risco (Governed Executor)', titulo: 'Governed Executor & Monitoramento', detalhe: 'Kill Switch de governança, fila de aprovações, conectores de risco e monitoramento.', acoes: ['ge_kill_switch_status', 'ge_kill_switch_alterar', 'ge_aprovacoes_listar', 'ge_aprovacao_decidir', 'executar_conector_risco', 'monitoramento_status'], admin: true, item: 'Conectores de risco (Governed Executor)' }
      ]
    },
    {
      nome: 'Pessoas',
      desc: 'Contas, admins, pré-cadastros, perfis secretos, pedidos de livros e comunicados',
      hero: ['master_listar_contas', 'ver_precadastros'],
      blocos: [
        { id: 'Multiusuário', titulo: 'Contas & Administradores (Master)', detalhe: 'Listar contas, criar/promover/rebaixar/renovar/revogar/restaurar/excluir e certidões LGPD.', acoes: ['master_listar_contas', 'master_listar_admins', 'master_criar_admin', 'master_promover_admin', 'master_rebaixar_admin', 'master_renovar_admin', 'master_revogar_admin', 'master_restaurar_admin', 'master_excluir_conta', 'master_listar_certidoes', 'ver_perfis'], admin: true, item: 'Multiusuário' },
        { id: 'Pré-cadastros', titulo: 'Pré-cadastros', detalhe: 'Aprovar, rejeitar, revogar ou restaurar solicitações de acesso.', acoes: ['ver_precadastros', 'aprovar_precadastro', 'rejeitar_precadastro', 'revogar_precadastro', 'restaurar_precadastro'], admin: true, item: 'Pré-cadastros' },
        { id: 'Perfil secreto', titulo: 'Perfis Secretos (Master)', detalhe: 'Listar, ler e apagar perfis criados por comando de voz.', acoes: ['listar_perfis_secretos', 'ver_perfil_secreto', 'apagar_perfil_secreto'], admin: true, item: 'Perfil secreto' },
        { id: 'Conectores das pessoas', titulo: 'Conectores & Pedidos de Livros', detalhe: 'Conectores conectados por usuário e respostas a pedidos de livros.', acoes: ['ver_conectores_todos', 'ver_pedidos_livros', 'responder_livro'], admin: true, item: 'Conectores das pessoas' },
        { id: 'Mensagem pra todos', titulo: 'Comunicados & Acesso Direto', detalhe: 'Enviar recado global ou gerar token de acesso direto para lead.', form: 'enviar_mensagem_todos', extraForms: ['admin_criar_acesso_direto'], admin: true, item: 'Mensagem pra todos' }
      ]
    },
    {
      nome: 'Sistema',
      desc: 'Diagnóstico, métricas, custos de API, feedback, mídia, notificações e auditoria',
      hero: ['diagnostico_saude', 'ver_metricas', 'saldos_apis'],
      blocos: [
        { id: 'Diagnóstico', titulo: 'Diagnóstico & Métricas', detalhe: 'Saúde, configuração, conexão, conectores e métricas em tempo real.', acoes: ['diagnostico_saude', 'diagnostico_configuracao', 'diagnostico_conexao', 'diagnostico_conectores', 'ver_metricas'], admin: true, item: 'Diagnóstico' },
        { id: 'Saldos de API', titulo: 'Saldos de API & Gastos Contínuos', detalhe: 'Créditos disponíveis nos provedores e histórico de gastos por período.', acoes: ['saldos_apis', 'historico_gastos', 'adicionar_credito_extra'], admin: true, item: 'Saldos de API' },
        { id: 'Controle do Sistema', titulo: 'Controle do Sistema & Segurança', detalhe: 'Kill switch de emergência, modo live/teste, alertas e auditoria.', acoes: ['master_kill_switch_status', 'master_modo_status', 'ver_alertas_seguranca', 'ver_auditoria'], admin: true, item: 'Controle do Sistema' },
        { id: 'Caixa de feedback', titulo: 'Feedback, Notificações & Logs', detalhe: 'Caixa de feedback, menções, mídias, localizações e painel de tarefas.', acoes: ['ver_feedback_admin', 'marcar_feedback_lido', 'ver_notificacoes', 'marcar_notificacao_lida', 'ver_mencoes', 'usuarios', 'ver_midias', 'ver_localizacoes', 'tarefas_painel'], form: 'criar_notificacao', admin: true, item: 'Caixa de feedback' }
      ]
    },
    {
      nome: 'Guias',
      desc: 'Tutoriais interativos em vídeo e acervo em domínio público',
      hero: ['guias_disponiveis'],
      blocos: [
        { id: 'Guias em vídeo', titulo: 'Guias em Vídeo', detalhe: 'Lista de guias liberados, verificação de acesso e reprodução.', acoes: ['guias_disponiveis', 'guia_verificar_acesso', 'play_listar'], item: 'Guias em vídeo' },
        { id: 'Acervo em domínio público', titulo: 'Acervo & Biblioteca', detalhe: 'Obras em domínio público disponíveis para consulta.', acoes: ['acervo_listar', 'ver_biblioteca'], item: 'Acervo em domínio público' }
      ]
    },
    {
      nome: 'Polaris Security',
      desc: 'Alertas de segurança, métricas de proteção e trilha de auditoria',
      hero: ['ver_alertas_seguranca', 'ver_metricas'],
      blocos: [
        { id: 'Segurança-Alertas', titulo: 'Alertas & Auditoria', detalhe: 'Monitoramento de ameaças, kill switch e log de auditoria.', acoes: ['ver_alertas_seguranca', 'ver_metricas', 'ver_auditoria', 'master_kill_switch_status'], admin: true, abrirApp: true }
      ]
    },
    {
      nome: 'Central Master',
      desc: 'Comando supremo do ecossistema — Kill Switch, contas, certidões LGPD e diagnóstico',
      hero: ['master_kill_switch_status', 'master_modo_status', 'diagnostico_saude'],
      blocos: [
        { id: 'Master-Controle', titulo: 'Controle Master', detalhe: 'Kill switch global, modo de operação, contas e certidões.', acoes: ['master_kill_switch_status', 'master_modo_status', 'master_listar_contas', 'master_listar_certidoes', 'diagnostico_saude'], admin: true, abrirApp: true }
      ]
    }
  ];

  var ROTULO = {
    nome: 'Nome', slug: 'Usuário', admin: 'Administrador', master: 'Master', meu_nome: 'Seu nome',
    plano: 'Plano', usuario: 'Usuário', codigo: 'Código de indicação', pontos: 'Pontos',
    indicacoes: 'Indicações', online: 'Online', ultima_atividade: 'Última atividade',
    criado_em: 'Criado em', ts: 'Quando', quem: 'Quem', acao: 'Ação', detalhe: 'Detalhe',
    status: 'Situação', valor: 'Valor', limite: 'Limite', provedor: 'Provedor', categoria: 'Categoria',
    titulo: 'Título', tipo: 'Tipo', preco_brl: 'Preço (R$)', preco_usd: 'Preço (US$)', ativo: 'Ativo',
    total: 'Total', nao_lidas: 'Não lidas', lida: 'Lida', ator_nome: 'Quem', relacao: 'Relação',
    plataformas: 'Redes conectadas', modo: 'Modo', saldo_usd: 'Saldo (US$)', saldo_brl: 'Saldo (R$)',
    balance_brl: 'Saldo (R$)', balance_plc: 'Saldo (PLC)', cotacao_usd_brl: 'Dólar (R$)',
    gasto_hoje_usd: 'Gasto hoje (US$)', limite_diario_usd: 'Limite diário (US$)',
    gasto_mes_usd: 'Gasto mês (US$)', limite_mes_usd: 'Limite mês (US$)',
    percentual_usado: 'Uso hoje', percentual_usado_mes: 'Uso mês',
    saldo_extra_usd: 'Saldo extra (US$)', saldo_extra_brl: 'Saldo extra (R$)',
    tempo_total_formatado: 'Tempo total', brl: 'R$', usd: 'US$'
  };
  var OCULTAR = /(^_|_url$|^url|^avatar|cursor$|^eu$|^id$|_id$|^token|^hash|^metodologia|^recursos$|^planos_disponiveis$|^provedores_disponiveis$|^fundo_infra$|^fontes_status$|^address$|^email$|^chave_pix$|^user_slug$|^usuario_id$|^ok$|^galeria$|^videos$)/;
  // campo de controle que não diz nada a quem usa (admin, master, texto, modo...): fica fora do resumo
  var KPI_TECNICO = /^(admin|master|administrador|texto|modo|plano|slug|nome|meu_nome|liberado|disponivel|acesso|permitido|versao|origem|fonte|cotacao_usd_brl)$/;
  var DATA_ISO = /^\d{4}-\d{2}-\d{2}([T ]\d{2}:\d{2})?/;

  function el(tag, cls, txt) {
    var e = document.createElement(tag);
    if (cls) e.className = cls;
    if (txt !== undefined && txt !== null) e.textContent = txt;
    return e;
  }
  function token() { try { return localStorage.getItem('polaris_access_token') || ''; } catch (e) { return ''; } }
  function toast(msg) {
    var old = document.querySelector('.pt-toast');
    if (old) old.remove();
    var t = el('div', 'pt-toast', msg);
    document.body.appendChild(t);
    setTimeout(function () { if (t.parentNode) t.remove(); }, 2800);
  }
  function chamar(acao, extra) {
    var corpo = Object.assign({ acao: acao }, extra || {});
    var ctrl = typeof AbortController === 'function' ? new AbortController() : null;
    var timer = ctrl ? setTimeout(function () { ctrl.abort(); }, 15000) : null;
    return fetch(API, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'X-Polaris-Token': token() },
      body: JSON.stringify(corpo),
      signal: ctrl ? ctrl.signal : undefined
    }).then(function (r) {
      if (timer) clearTimeout(timer);
      return r.text().then(function (txt) {
        var j;
        try { j = JSON.parse(txt); } catch (e) { j = { ok: false, error: 'Resposta inesperada (HTTP ' + r.status + ').' }; }
        if (!j || typeof j !== 'object' || Array.isArray(j)) j = { ok: false, error: 'Formato inválido.' };
        return j;
      });
    }).catch(function (err) {
      if (timer) clearTimeout(timer);
      if (err && err.name === 'AbortError') return { ok: false, error: 'Tempo limite esgotado na requisição.' };
      return { ok: false, error: 'Sem conexão com o servidor agora.' };
    });
  }
  function rotulo(chave) {
    if (ROTULO[chave]) return ROTULO[chave];
    var s = String(chave).replace(/_/g, ' ');
    return s.charAt(0).toUpperCase() + s.slice(1);
  }
  // 25/11/2026: nome de gente para cada consulta (antes o botão mostrava o nome da função: "Play Marcar", "Maps Chave Publica").
  // Só consulta (leitura) vira botão: ação que muda algo precisa de formulário, e sem ele o botão só dava erro.
  var ROTULO_ACAO = { "acervo_listar": "Ver acervo", "amigos_listar": "Ver amigos", "amigos_pessoas_disponiveis": "Pessoas para conectar", "chamada_listar_pessoas": "Quem posso chamar", "chamada_verificar_acesso": "Meu acesso a chamadas", "chamadas_disponivel": "Chamadas disponíveis", "chats_listar": "Minhas conversas privadas", "custos": "Custos de uso", "dashboard_executivo": "Painel executivo", "diagnostico_conectores": "Situação dos conectores", "diagnostico_conexao": "Testar conexão", "diagnostico_configuracao": "Conferir configuração", "diagnostico_saude": "Saúde do sistema", "feed_listar": "Ver feed", "ge_aprovacoes_listar": "Aprovações pendentes", "ge_kill_switch_status": "Estado da trava geral", "guia_verificar_acesso": "Meu acesso aos guias", "guias_disponiveis": "Guias disponíveis", "historico": "Histórico", "historico_conversas": "Conversas anteriores", "historico_gastos": "Histórico de gastos", "jogo_verificar_acesso": "Meu acesso aos jogos", "jogos_disponiveis": "Jogos disponíveis", "listar_perfis_secretos": "Perfis secretos", "listar_posts_blog_admin": "Posts do blog", "live_location_disponivel": "Live Location disponível", "live_location_verificar_acesso": "Meu acesso ao Live Location", "mart_catalogo": "Ver produtos", "master_kill_switch_status": "Estado da trava geral", "master_listar_admins": "Administradores", "master_listar_certidoes": "Certidões", "master_listar_contas": "Contas", "master_modo_status": "Modo de operação", "monitoramento_status": "Situação do monitoramento", "mp_listar_links_pagamento": "Links de pagamento", "meu_extrato": "Meu extrato", "meu_plano": "Meu plano", "meu_resumo_atividade": "Minha atividade", "meu_saldo_extra": "Meu saldo extra", "notificacoes_sociais_listar": "Avisos da comunidade", "play_catalogo": "Catálogo", "play_listar": "Minha lista", "radar_stars_polaris": "Ver radar", "rewards_saldo": "Meus pontos", "rewards_minhas_indicacoes": "Minhas indicações", "rewards_listar_todas_indicacoes": "Todas as indicações", "saldos_apis": "Saldo das APIs", "tarefas_painel": "Minhas tarefas", "usuario_bloqueados_listar": "Pessoas bloqueadas", "usuarios": "Minha conta", "ver_alertas_seguranca": "Alertas de segurança", "ver_auditoria": "Registro de ações", "ver_biblioteca": "Biblioteca", "ver_conectores_todos": "Todos os conectores", "ver_dashboard_dados": "Dados do painel", "ver_feedback_admin": "Opiniões recebidas", "ver_leads": "Contatos interessados", "ver_localizacoes": "Localizações", "ver_mencoes": "Menções", "ver_metricas": "Métricas", "ver_meus_arquivos": "Meus arquivos", "ver_meus_conectores": "Meus conectores", "ver_meus_contatos": "Meus contatos", "ver_midias": "Mídias", "ver_notificacoes": "Notificações", "ver_pedidos_livros": "Pedidos de livros", "ver_perfis": "Perfis", "ver_precadastros": "Pré-cadastros", "ver_quem_esta_online": "Quem está online", "ver_ranking": "Ranking", "ver_sobre_mim": "O que o Polaris sabe de mim", "ver_status_uso": "Meu uso hoje", "ver_steam_perfil": "Meu perfil Steam", "ver_vendas_plataforma": "Vendas da plataforma", "versiculo_do_dia": "Versículo do dia" };
  function tituloAcao(acao) {
    if (ROTULO_ACAO[acao]) return ROTULO_ACAO[acao];
    var t = String(acao).replace(/_/g, ' ');
    return t.charAt(0).toUpperCase() + t.slice(1);
  }
  function ehConsulta(acao) { return Object.prototype.hasOwnProperty.call(ROTULO_ACAO, acao); }
  function fmtVal(chave, v) {
    if (v === null || v === undefined || v === '') return '—';
    if (typeof v === 'boolean') return v ? 'Sim' : 'Não';
    if (typeof v === 'number') {
      if (/brl|valor_brl|preco_brl/i.test(chave)) return 'R$ ' + v.toFixed(2).replace('.', ',');
      if (/usd|gasto|limite/i.test(chave)) return 'US$ ' + v.toFixed(2);
      if (/percentual/i.test(chave)) return (v <= 1 && v > 0 ? Math.round(v * 100) : Math.round(v)) + '%';
      return v.toLocaleString('pt-BR');
    }
    var s = String(v);
    if (DATA_ISO.test(s)) {
      var d = new Date(s.replace(' ', 'T'));
      if (!isNaN(d.getTime())) return d.toLocaleString('pt-BR', { dateStyle: 'short', timeStyle: 'short' });
    }
    return s;
  }
  function urlMidiaSegura(u) {
    u = String(u || '').trim();
    if (/^https:\/\/[^\s"'<>]+$/i.test(u)) return u;
    if (/^midias-community\/[A-Za-z0-9._\/-]+$/.test(u) && u.indexOf('..') < 0) return u;
    return '';
  }
  function miniaturaProduto(item) {
    var fotos = Array.isArray(item.galeria) ? item.galeria.map(urlMidiaSegura).filter(Boolean) : [];
    var v = Array.isArray(item.videos) && item.videos[0] ? item.videos[0] : null;
    var capa = (v && urlMidiaSegura(v.capa)) || fotos[0];
    if (!capa && !(v && urlMidiaSegura(v.url))) return null;
    var box = el('div', 'pt-feed-thumb');
    if (capa) {
      var img = document.createElement('img');
      img.src = capa; img.alt = ''; img.loading = 'lazy'; img.referrerPolicy = 'no-referrer';
      box.appendChild(img);
    }
    if (v && urlMidiaSegura(v.url)) { var selo = el('span', 'pt-feed-thumb-video', '\u25B6'); selo.setAttribute('aria-label', 'tem vídeo'); box.appendChild(selo); }
    return box;
  }
  function renderLista(arr) {
    if (!arr.length) return el('p', 'pt-vazio', 'Nenhum registro encontrado.');
    var wrap = el('div', 'pt-feed');
    arr.slice(0, 12).forEach(function (item) {
      if (item && typeof item === 'object') {
        var keys = Object.keys(item).filter(function (k) { return !OCULTAR.test(k); });
        var titleKey = keys.filter(function (k) { return /nome|titulo|quem|ator_nome|acao|usuario|plano/i.test(k); })[0] || keys[0];
        var rightKey = keys.filter(function (k) { return /valor|preco|saldo|brl|usd|pontos|online|status|criado_em|ts/i.test(k) && k !== titleKey; })[0];
        var subKeys = keys.filter(function (k) { return k !== titleKey && k !== rightKey; }).slice(0, 3);
        var card = el('div', 'pt-feed-item');
        // produto do Mart com foto (ou vídeo): miniatura à esquerda; só arquivo do site ou https
        var capaFeed = miniaturaProduto(item);
        if (capaFeed) card.appendChild(capaFeed);
        var main = el('div', 'pt-feed-main');
        main.appendChild(el('div', 'pt-feed-title', fmtVal(titleKey, item[titleKey])));
        if (subKeys.length) {
          var subTxt = subKeys.map(function (k) { return rotulo(k) + ': ' + fmtVal(k, item[k]); }).join(' · ');
          main.appendChild(el('div', 'pt-feed-sub', subTxt));
        }
        card.appendChild(main);
        if (rightKey) card.appendChild(el('div', 'pt-feed-right', fmtVal(rightKey, item[rightKey])));
        wrap.appendChild(card);
      } else {
        var row = el('div', 'pt-feed-item');
        row.appendChild(el('div', 'pt-feed-title', String(item)));
        wrap.appendChild(row);
      }
    });
    if (arr.length > 12) wrap.appendChild(el('p', 'pt-mais', 'Mostrando 12 de ' + arr.length + ' itens.'));
    return wrap;
  }
  function renderResposta(acao, j) {
    if (!j || j.ok === false) return el('p', 'pt-erro', (j && (j.error || j.erro || j.mensagem)) || 'Não foi possível concluir a ação.');
    var box = el('div', 'pt-resultados');
    var keys = Object.keys(j).filter(function (k) { return !OCULTAR.test(k); });
    var scalars = [], lists = [];
    keys.forEach(function (k) {
      if (Array.isArray(j[k])) lists.push(k);
      else if (j[k] && typeof j[k] === 'object') {
        Object.keys(j[k]).forEach(function (sk) {
          if (!OCULTAR.test(sk) && typeof j[k][sk] !== 'object') scalars.push([k + '_' + sk, rotulo(sk), j[k][sk]]);
        });
      } else scalars.push([k, rotulo(k), j[k]]);
    });
    if (scalars.length) {
      var dl = el('dl', 'pt-dl');
      scalars.slice(0, 12).forEach(function (pair) {
        dl.appendChild(el('dt', null, pair[1]));
        dl.appendChild(el('dd', null, fmtVal(pair[0], pair[2])));
      });
      box.appendChild(dl);
    }
    lists.forEach(function (k) {
      box.appendChild(el('p', 'pt-sub', rotulo(k) + ' (' + j[k].length + ')'));
      box.appendChild(renderLista(j[k]));
    });
    if (!scalars.length && !lists.length) box.appendChild(el('p', 'pt-msg pt-msg-ok', j.mensagem || 'Ação concluída com sucesso.'));
    return box;
  }

  function montarForm(formKey, onDone) {
    var spec = FORMS[formKey];
    if (!spec) return null;
    var f = el('form', 'pt-form');
    var inputs = {};
    spec.campos.forEach(function (c) {
      var lbl = el('label', 'pt-campo', c.lbl);
      var inp = c.tipo === 'textarea' ? document.createElement('textarea') : document.createElement('input');
      if (c.tipo && c.tipo !== 'textarea') inp.type = c.tipo;
      if (c.step) inp.step = c.step;
      if (c.ph) inp.placeholder = c.ph;
      if (c.val) inp.value = c.val;
      if (c.req) inp.required = true;
      lbl.appendChild(inp);
      f.appendChild(lbl);
      inputs[c.k] = inp;
    });
    var msg = el('p', 'pt-msg');
    var btn = el('button', 'pt-btn', spec.btn || 'Enviar');
    btn.type = 'submit';
    f.appendChild(btn);
    f.appendChild(msg);
    f.addEventListener('submit', function (e) {
      e.preventDefault();
      if (spec.confirmar && !window.confirm('Confirmar "' + spec.titulo + '"?')) return;
      var payload = {};
      Object.keys(inputs).forEach(function (k) {
        var v = inputs[k].value.trim();
        if (v !== '') payload[k] = inputs[k].type === 'number' ? Number(v) : v;
      });
      if (formKey === 'mart_comprar' && !payload.idempotency_key) {
        payload.idempotency_key = 'mart-' + Date.now() + '-' + Math.random().toString(36).slice(2, 10);
      }
      btn.disabled = true; btn.textContent = 'Enviando…'; msg.textContent = ''; msg.className = 'pt-msg';
      // depósito: o saldo de antes é lido ANTES de gerar o Pix (um pagamento rápido não pode entrar na leitura de "antes")
      var antesDeposito = formKey === 'pix_deposito'
        ? chamar('carteira').then(function (c) { return c && c.ok !== false ? Number(c.balance_brl) : NaN; })
        : Promise.resolve(NaN);
      antesDeposito.then(function (saldoAntes) { return chamar(formKey, payload).then(function (j) { j.__saldoAntes = saldoAntes; return j; }); }).then(function (j) {
        btn.disabled = false; btn.textContent = spec.btn || 'Enviar';
        if (j && j.ok !== false) {
          msg.className = 'pt-msg pt-msg-ok';
          msg.textContent = j.mensagem || 'Concluído com sucesso!';
          toast(spec.titulo + ' concluído');
          if (formKey === 'pix_deposito' && j.pix_copia_cola) { msg.textContent = ''; mostrarPixDeposito(f, j, j.__saldoAntes); }
          if (onDone) onDone(formKey, j);
        } else {
          msg.className = 'pt-msg pt-msg-erro';
          msg.textContent = (j && (j.error || j.erro || j.mensagem)) || 'Erro ao executar.';
        }
      });
    });
    return f;
  }

  // Mostra o Pix gerado (QR e copia e cola) e confere a carteira a cada 5 s, por até 15 min, até o saldo subir.
  function mostrarPixDeposito(form, j, saldoAntes) {
    var velho = form.parentNode && form.parentNode.querySelector('.pt-pix'); if (velho) velho.remove();
    var box = el('div', 'pt-pix');
    var valor = Number(j.valor) || 0;
    box.appendChild(el('p', 'pt-pix-valor', 'R$ ' + valor.toFixed(2).replace('.', ',')));
    if (j.qr_code_base64) {
      var img = document.createElement('img');
      img.className = 'pt-pix-qr'; img.alt = 'QR code do Pix de R$ ' + valor.toFixed(2).replace('.', ',');
      img.src = 'data:image/png;base64,' + j.qr_code_base64; img.width = 200; img.height = 200;
      box.appendChild(img);
    }
    var codigo = document.createElement('input');
    codigo.readOnly = true; codigo.className = 'pt-pix-codigo'; codigo.value = j.pix_copia_cola; codigo.setAttribute('aria-label', 'Pix copia e cola');
    box.appendChild(codigo);
    var copiar = el('button', 'pt-btn', 'Copiar código Pix'); copiar.type = 'button';
    copiar.addEventListener('click', function () {
      codigo.select();
      var ok = function () { copiar.textContent = 'Copiado!'; setTimeout(function () { copiar.textContent = 'Copiar código Pix'; }, 2500); };
      if (navigator.clipboard) navigator.clipboard.writeText(codigo.value).then(ok, function () { try { document.execCommand('copy'); } catch (e) {} ok(); });
      else { try { document.execCommand('copy'); } catch (e) {} ok(); }
    });
    box.appendChild(copiar);
    var st = el('p', 'pt-msg', 'Pague no app do seu banco e fique nesta tela: o saldo aparece sozinho quando o Mercado Pago confirmar.');
    st.setAttribute('role', 'status');
    box.appendChild(st);
    form.parentNode.insertBefore(box, form.nextSibling);
    var antes = isNaN(saldoAntes) ? null : saldoAntes, inicio = Date.now();
    var saldo = function (c) { return c && c.ok !== false ? Number(c.balance_brl) : NaN; };
    (function conferir() {
      if (!document.body.contains(box)) return;
      if (Date.now() - inicio > 15 * 60 * 1000) { st.textContent = 'Ainda não chegou. Se você já pagou, o saldo aparece em alguns minutos no extrato.'; return; }
      setTimeout(function () {
        chamar('carteira').then(function (c) {
          var agora = saldo(c);
          if (antes !== null && !isNaN(agora) && !isNaN(antes) && agora > antes + 0.004) {
            st.className = 'pt-msg pt-msg-ok'; st.textContent = '✅ Pagamento recebido. O saldo já está na carteira.';
            codigo.remove(); copiar.remove(); var q = box.querySelector('.pt-pix-qr'); if (q) q.remove();
            toast('Depósito recebido');
            return;
          }
          if (antes === null && !isNaN(agora)) antes = agora;
          conferir();
        });
      }, 5000);
    })();
  }

  function urlAbrir(modelo) {
    var api = new URL('api/polaris.php', window.location.href).href;
    var tok = token();
    try { if (tok) sessionStorage.setItem('polaris_access_token', tok); } catch (e) {}
    var url = modelo
      .replace('?token={token}&', '?')
      .replace('&token={token}', '')
      .replace('?token={token}', '#token={token}')
      .replace('{token}', encodeURIComponent(tok))
      .replace('{api}', encodeURIComponent(api));
    return new URL(url, window.location.href).href;
  }
  var DESTINOS_SEM_SUBITEM = {
    'Painel': 1,
    'Polaris Bank': 1,
    'Polaris Mart': 1,
    'Polaris Play': 1,
    'Radar Stars Polaris': 1,
    'Área de Jogos': 1,
    'Live Location': 1,
    'Chamadas': 1,
    'Polaris Community': 1
  };
  var REMAP_DESTINOS = {
    'Polaris Security|Alertas & Auditoria': { grupo: 'Sistema', item: 'Auditoria' },
    'Polaris Security|*': { grupo: 'Negócio', item: 'Central de Monitoramento' },
    'Polaris Play|Acervo & Biblioteca': { grupo: 'Guias', item: 'Acervo em domínio público' },
    'Polaris Play|Acervo em domínio público': { grupo: 'Guias', item: 'Acervo em domínio público' },
    'Polaris Play|Guias em vídeo': { grupo: 'Guias', item: 'Guias em vídeo' },
    'Polaris Bank|Extrato Bancário': { grupo: 'Saldo', item: 'Extrato' },
    'Ajuda|Suporte & Falar com o Admin': { grupo: 'Ajuda', item: 'Suporte' },
    'Ajustes|Aparência & Temas': { grupo: 'Ajustes', item: 'Aparência' },
    'Ajustes|Biometria & Segurança': { grupo: 'Ajustes', item: 'Biometria' },
    'Negócio|Central de Monitoramento (Security)': { grupo: 'Negócio', item: 'Central de Monitoramento' },
    'Núcleo|Busca na web': { grupo: 'Núcleo', item: null },
    'Núcleo|Busca na web & Visão': { grupo: 'Núcleo', item: null }
  };
  function gavetaMenu() {
    return document.querySelector('[role="dialog"][aria-label="Menu"]') || document.querySelector('[aria-label="Menu"]');
  }
  function acharGrupoNaGaveta(grupo) {
    var gav = gavetaMenu();
    if (!gav) return null;
    var botoes = Array.prototype.slice.call(gav.querySelectorAll('button'));
    return botoes.filter(function (b) {
      if (!b.querySelector('svg')) return false;
      var caixa = Array.prototype.filter.call(b.children, function (c) { return c.tagName === 'DIV' && c.children.length >= 2; })[0];
      var titulo = caixa && caixa.children[0] ? (caixa.children[0].textContent || '').trim() : '';
      return titulo === grupo;
    })[0] || botoes.filter(function (b) {
      return (b.innerText || '').trim().indexOf(grupo) === 0;
    })[0] || null;
  }
  function clicarItemDoMenu(item) {
    var escopo = document.querySelector('.polaris-folha') || document.getElementById('root') || document.body;
    var alvo = null;
    [].some.call(escopo.querySelectorAll('div'), function (d) {
      if (d.children.length > 2 || !d.firstChild || d.firstChild.nodeType !== 3) return false;
      if (d.closest && (d.closest('.pt-tela') || d.closest('.pp-raiz'))) return false;
      if ((d.firstChild.textContent || '').trim() !== item) return false;
      var pai = d.parentElement; var b = pai && pai.querySelector('button');
      if (b) { alvo = b; return true; }
      return false;
    });
    if (alvo) { alvo.click(); return true; }
    return false;
  }
  function abrirConfigPessoalVoz() {
    var eng = document.querySelector('[aria-label="Configurações pessoais"], [title="Configurações pessoais"]');
    if (!eng) { toast('Configurações pessoais indisponíveis nesta tela.'); return; }
    eng.click();
    setTimeout(function () {
      var btn = Array.prototype.slice.call(document.querySelectorAll('#root button')).filter(function (b) {
        return (b.textContent || '').trim() === 'Voz';
      })[0];
      if (btn) btn.click();
    }, 120);
  }
  function abrirViaPaleta(item) {
    var fecharFolha = document.querySelector('.polaris-folha button[title="Fechar"], .polaris-folha button[aria-label="Fechar"]');
    if (fecharFolha) fecharFolha.click();
    setTimeout(function () {
      try {
        window.dispatchEvent(new KeyboardEvent('keydown', { key: 'k', code: 'KeyK', ctrlKey: true, bubbles: true, cancelable: true }));
      } catch (e) {
        toast('Abra a busca (Ctrl+K) para acessar ' + item + '.');
        return;
      }
      setTimeout(function () {
        var inp = document.querySelector('[data-testid="campo-paleta"]');
        if (!inp) { toast('Item indisponível nesta conta: ' + item + '.'); return; }
        var proto = window.HTMLInputElement && window.HTMLInputElement.prototype;
        var desc = proto && Object.getOwnPropertyDescriptor(proto, 'value');
        if (desc && desc.set) desc.set.call(inp, item); else inp.value = item;
        inp.dispatchEvent(new Event('input', { bubbles: true }));
        setTimeout(function () {
          var dlg = document.querySelector('[role="dialog"][aria-label="Buscar no Polaris"]');
          var rows = dlg ? dlg.querySelectorAll('[data-cursor]') : [];
          var row = Array.prototype.filter.call(rows, function (r) {
            var tit = r.querySelector('div > div');
            return tit && (tit.textContent || '').trim() === item;
          })[0] || rows[0];
          if (row) row.click();
          else toast('Recurso indisponível para a sua conta: ' + item + '.');
        }, 80);
      }, 120);
    }, fecharFolha ? 100 : 20);
  }
  function abrirTelaAtual(grupo, item) {
    fechar();
    if (window.PolarisPortal && window.PolarisPortal.fechar) window.PolarisPortal.fechar(true);
    if (window.PolarisCarrossel && window.PolarisCarrossel.fechar) window.PolarisCarrossel.fechar(true);
    var rootEl = document.getElementById('root');
    if (rootEl) rootEl.removeAttribute('inert');

    if (grupo === 'Central Master') {
      window.location.href = (window.location.pathname || 'index.html') + '?master=1';
      return;
    }
    if (grupo === 'Núcleo' && (item === 'Voz' || item === 'Voz & Síntese')) {
      setTimeout(abrirConfigPessoalVoz, 80);
      return;
    }
    if (grupo === 'Núcleo' && (item === 'Memória' || item === 'Conversas' || item === 'Sobre mim' || item === 'Versículo do dia')) {
      setTimeout(function () { abrirViaPaleta(item); }, 80);
      return;
    }

    var remap = (item && REMAP_DESTINOS[grupo + '|' + item]) || REMAP_DESTINOS[grupo + '|*'];
    var grupoAlvo = remap ? remap.grupo : grupo;
    var itemAlvo = remap ? remap.item : (DESTINOS_SEM_SUBITEM[grupoAlvo] ? null : item);
    if (grupoAlvo === 'Núcleo') itemAlvo = null;

    setTimeout(function () {
      var gav = gavetaMenu();
      var aberta = gav && gav.getAttribute('aria-hidden') === 'false';
      if (!aberta) {
        var menu = document.querySelector('[aria-label="Abrir menu"]');
        if (menu) menu.click();
      }
      setTimeout(function () {
        var cartao = acharGrupoNaGaveta(grupoAlvo);
        if (!cartao) { toast('Este módulo não está disponível no menu para a sua conta.'); return; }
        cartao.click();
        if (!itemAlvo) return;
        var n = 0;
        (function tenta() {
          if (clicarItemDoMenu(itemAlvo)) return;
          if (++n < 12) setTimeout(tenta, 180);
          else toast('Recurso "' + itemAlvo + '" não disponível nesta conta.');
        })();
      }, aberta ? 40 : 280);
    }, 70);
  }

  function montarBloco(mod, b) {
    var sec = el('section', 'pt-bloco');
    sec.setAttribute('data-bloco-id', b.id);
    sec.setAttribute('data-busca', (b.titulo + ' ' + (b.detalhe || '') + ' ' + (b.acoes || []).join(' ')).toLowerCase());

    var topo = el('div', 'pt-bloco-topo');
    topo.appendChild(el('h3', null, b.titulo));
    if (b.admin) topo.appendChild(el('span', 'pt-badge pt-badge-admin', 'Admin'));
    sec.appendChild(topo);
    if (b.detalhe) sec.appendChild(el('p', 'pt-detalhe', b.detalhe));

    var area = el('div', 'pt-area');
    var res = el('div', 'pt-resultados');
    var bar = el('div', 'pt-acoes-bar');

    if (b.abrir) {
      var bExt = el('button', 'pt-btn', 'Abrir ' + b.titulo + ' ↗');
      bExt.type = 'button';
      bExt.addEventListener('click', function () { window.open(urlAbrir(b.abrir), '_blank', 'noopener'); });
      bar.appendChild(bExt);
    }
    if (b.abrirApp) {
      var bApp = el('button', 'pt-btn pt-btn-sec', 'Abrir no app');
      bApp.type = 'button';
      bApp.addEventListener('click', function () { abrirTelaAtual(mod.nome, b.item || null); });
      bar.appendChild(bApp);
    }
    var consultas = (b.acoes || []).filter(ehConsulta);
    if (consultas.length) {
      b = Object.assign({}, b, { acoes: consultas });
      var bLoad = el('button', 'pt-btn', tituloAcao(b.acoes[0]));
      bLoad.type = 'button';
      bLoad.addEventListener('click', function () {
        bLoad.disabled = true; bLoad.textContent = 'Carregando…';
        res.innerHTML = '';
        res.appendChild(el('div', 'pt-skel'));
        chamar(b.acoes[0]).then(function (j) {
          res.innerHTML = '';
          var wrap = el('div', 'pt-acao-res');
          wrap.appendChild(el('span', 'pt-acao-titulo', tituloAcao(b.acoes[0])));
          wrap.appendChild(renderResposta(b.acoes[0], j));
          res.appendChild(wrap);
          bLoad.disabled = false; bLoad.textContent = 'Atualizar ' + tituloAcao(b.acoes[0]).toLowerCase();
        });
      });
      bar.appendChild(bLoad);

      b.acoes.slice(1).forEach(function (acao) {
        var chipBtn = el('button', 'pt-btn pt-btn-sec pt-btn-sm', tituloAcao(acao));
        chipBtn.type = 'button';
        chipBtn.addEventListener('click', function () {
          chipBtn.disabled = true;
          var old = chipBtn.textContent; chipBtn.textContent = '…';
          chamar(acao).then(function (j) {
            chipBtn.disabled = false; chipBtn.textContent = old;
            var wrap = el('div', 'pt-acao-res');
            wrap.appendChild(el('span', 'pt-acao-titulo', tituloAcao(acao)));
            wrap.appendChild(renderResposta(acao, j));
            res.insertBefore(wrap, res.firstChild);
          });
        });
        bar.appendChild(chipBtn);
      });
    }
    if (bar.children.length) area.appendChild(bar);

    var formsList = [];
    if (b.form) formsList.push(b.form);
    if (b.extraForms) b.extraForms.forEach(function (ef) { formsList.push(ef); });
    formsList.forEach(function (fk) {
      var fEl = montarForm(fk, function (acao, j) {
        var wrap = el('div', 'pt-acao-res');
        wrap.appendChild(el('span', 'pt-acao-titulo', tituloAcao(acao)));
        wrap.appendChild(renderResposta(acao, j));
        res.insertBefore(wrap, res.firstChild);
      });
      if (fEl) area.appendChild(fEl);
    });

    area.appendChild(res);
    sec.appendChild(area);
    return sec;
  }

  function montarHero(mod, container) {
    if (!mod.hero || !mod.hero.length) return;
    var hero = el('section', 'pt-hero');
    var top = el('div', 'pt-hero-top');
    top.appendChild(el('h3', 'pt-hero-title', 'Resumo'));
    var btnSync = el('button', 'pt-btn pt-btn-sec pt-btn-sm', 'Atualizar');
    btnSync.type = 'button';
    top.appendChild(btnSync);
    hero.appendChild(top);
    var kpis = el('div', 'pt-hero-kpis');
    hero.appendChild(kpis);
    container.appendChild(hero);

    function carregarHero() {
      kpis.innerHTML = '';
      for (var i = 0; i < 3; i++) kpis.appendChild(el('div', 'pt-skel'));
      Promise.all(mod.hero.map(function (a) { return chamar(a).then(function (j) { return [a, j]; }); })).then(function (pairs) {
        kpis.innerHTML = '';
        var count = 0;
        pairs.forEach(function (p) {
          var j = p[1];
          if (!j || j.ok === false) return;
          Object.keys(j).forEach(function (k) {
            if (count >= 4 || OCULTAR.test(k) || KPI_TECNICO.test(k)) return;
            if (Array.isArray(j[k])) {
              var card = el('div', 'pt-kpi');
              card.appendChild(el('span', 'pt-kpi-lbl', rotulo(k)));
              card.appendChild(el('span', 'pt-kpi-val', String(j[k].length)));
              kpis.appendChild(card);
              count++;
            } else if (typeof j[k] !== 'object' && typeof j[k] !== 'boolean' && j[k] !== null && j[k] !== '') {
              var card2 = el('div', 'pt-kpi');
              card2.appendChild(el('span', 'pt-kpi-lbl', rotulo(k)));
              card2.appendChild(el('span', 'pt-kpi-val', fmtVal(k, j[k])));
              kpis.appendChild(card2);
              count++;
            }
          });
        });
        hero.hidden = !count;
      });
    }
    btnSync.addEventListener('click', carregarHero);
    carregarHero();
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
  function achar(nome) { return MODULOS.filter(function (c) { return c.nome === nome; })[0] || null; }

  function abrir(nome, item) {
    // Bank, Mart, Community e Play têm tela própria no app: abre direto nela (25/11/2026)
    var DIRETO = { 'Polaris Mart': 'mart', 'Polaris Bank': 'bank', 'Polaris Community': 'comunidade', 'Polaris Play': 'play' };
    if (DIRETO[nome] && typeof window.abrirGrupoNoPainel === 'function') {
      fechar();
      if (window.PolarisPortal && window.PolarisPortal.fechar) window.PolarisPortal.fechar(true);
      var rz = document.querySelector('.pp-raiz');
      if (rz) { rz.hidden = true; rz.classList.remove('pp-aberto'); }
      document.documentElement.classList.remove('pp-portal-aberto');
      document.body.classList.remove('pp-portal-aberto');
      window.abrirGrupoNoPainel(DIRETO[nome]);
      return true;
    }
    var mod = achar(nome);
    if (!mod) return false;
    var t = garantirTela();
    t.innerHTML = '';
    t.style.setProperty('--pt-cor', COR_MODULO[mod.nome] || '#67d4ec');

    /* Sticky Topbar */
    var topbar = el('header', 'pt-topbar');
    var topIn = el('div', 'pt-topbar-in');
    var voltar = el('button', 'pt-voltar', '← Portal');
    voltar.type = 'button';
    voltar.addEventListener('click', fechar);
    var busca = document.createElement('input');
    busca.type = 'search';
    busca.className = 'pt-busca';
    busca.placeholder = 'Filtrar funções em ' + mod.nome + '…';
    // um "Abrir no app" só: se os cartões já têm o seu, o do topo sai (antes eram dois botões iguais)
    var btnApp = mod.blocos.some(function (bb) { return bb.abrirApp; }) ? null : el('button', 'pt-app-btn', 'Abrir no app');
    if (btnApp) { btnApp.type = 'button'; btnApp.addEventListener('click', function () { abrirTelaAtual(mod.nome, item || null); }); }
    topIn.appendChild(voltar);
    topIn.appendChild(busca);
    if (btnApp) topIn.appendChild(btnApp);
    topbar.appendChild(topIn);
    t.appendChild(topbar);

    /* Main Container */
    var wrap = el('div', 'pt-wrap');
    var topo = el('div', 'pt-topo');
    topo.appendChild(el('h2', 'pt-titulo', mod.nome));
    if (mod.desc) topo.appendChild(el('p', 'pt-desc', mod.desc));
    wrap.appendChild(topo);

    /* Horizontal Tabs */
    var tabs = el('nav', 'pt-tabs');
    var ativoTab = item || 'Tudo';
    var allTabs = ['Tudo'].concat(mod.blocos.map(function (b) { return b.id; }));
    var tabEls = {};

    /* Hero KPI */
    montarHero(mod, wrap);

    /* Bento Grid */
    var grade = el('div', 'pt-grade');
    var blocoEls = [];
    mod.blocos.forEach(function (b) {
      var be = montarBloco(mod, b);
      blocoEls.push({ spec: b, el: be });
      grade.appendChild(be);
    });

    function aplicarFiltro() {
      var q = busca.value.trim().toLowerCase();
      blocoEls.forEach(function (o) {
        var matchTab = ativoTab === 'Tudo' || o.spec.id === ativoTab || o.spec.item === ativoTab;
        var matchQ = !q || (o.el.getAttribute('data-busca') || '').indexOf(q) !== -1;
        o.el.hidden = !(matchTab && matchQ);
      });
    }

    allTabs.forEach(function (tid) {
      var lbl = tid === 'Tudo' ? 'Tudo (' + mod.blocos.length + ')' : (mod.blocos.filter(function (b) { return b.id === tid; })[0] || {}).titulo || tid;
      var tb = el('button', 'pt-tab' + (tid === ativoTab ? ' is-active' : ''), lbl);
      tb.type = 'button';
      tb.addEventListener('click', function () {
        ativoTab = tid;
        Object.keys(tabEls).forEach(function (k) { tabEls[k].classList.toggle('is-active', k === ativoTab); });
        aplicarFiltro();
      });
      tabEls[tid] = tb;
      tabs.appendChild(tb);
    });
    if (item && !tabEls[item]) {
      ativoTab = 'Tudo';
      if (tabEls['Tudo']) tabEls['Tudo'].classList.add('is-active');
    }
    wrap.insertBefore(tabs, wrap.children[1]);
    wrap.appendChild(grade);
    t.appendChild(wrap);

    busca.addEventListener('input', aplicarFiltro);
    aplicarFiltro();

    /* OriginKit 5.0: sonar nos módulos ao vivo + shine-card responsivo */
    var dotEl = t.querySelector('.pt-dot');
    if (dotEl && /^(Painel|Polaris Security|Radar Stars Polaris|Live Location|Chamadas|Central Master)$/.test(mod.nome)) {
      dotEl.classList.add('pt-sonar');
    }
    t.querySelectorAll('.pt-hero,.pt-bloco').forEach(function (cardEl) {
      cardEl.addEventListener('pointermove', function (ev) {
        var r = cardEl.getBoundingClientRect();
        if (!r.width || !r.height) return;
        cardEl.style.setProperty('--mx', ((ev.clientX - r.left) / r.width * 100).toFixed(1) + '%');
        cardEl.style.setProperty('--my', ((ev.clientY - r.top) / r.height * 100).toFixed(1) + '%');
      });
    });

    t.hidden = false;
    t.scrollTop = 0;
    voltar.focus();
    return true;
  }

  document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && tela && !tela.hidden) fechar(); });

  window.PolarisTelas = {
    tem: function (nome) { return !!achar(nome); },
    abrir: abrir,
    fechar: fechar,
    cartoes: function () { return MODULOS.map(function (c) { return c.nome; }); },
    versao: '5.0-originkit'
  };
})();
