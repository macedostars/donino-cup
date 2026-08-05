# Polaris — frontend (novo)

Este diretório **não existia** neste repositório antes desta implementação —
nenhum frontend React foi encontrado em nenhum repositório acessível
(`macedostars/Polaris-backend` nem `macedostars/Polaris-backend-v2`). Este é
um app React novo e mínimo (Vite), criado para hospedar os componentes
pedidos nas 3 funcionalidades implementadas. Ele **não substitui** o app
real de produção em starspolaris.com — precisa ser integrado lá onde esse
código de fato mora, ou usado como base caso não exista nenhum.

## Rodar localmente

```bash
npm install
npm run dev       # servidor de desenvolvimento
npm run build     # build de produção (gera dist/)
npm test          # suíte de testes (vitest)
```

Por padrão, as chamadas de API vão para `/api/polaris.php` (mesma origem —
o backend só libera CORS pra um único domínio, `ALLOWED_ORIGIN`, então em
produção este app precisa ser servido do mesmo domínio do backend). Para
apontar pra outro endereço em desenvolvimento, defina
`VITE_POLARIS_API_URL`.

O backend (`polaris.php`) não tem rotas REST — é um único endpoint `POST`
que despacha por um campo `acao` no corpo JSON, autenticado pelo header
`X-Polaris-Token`. O cliente em `src/api.js` segue essa mesma convenção.

## Componentes

- `src/components/ConversationSidebar.jsx` — painel lateral de histórico de
  conversas (Parte 1): lista clicável, mais recente no topo, botão de nova
  conversa, busca por palavra-chave (filtra pelo conteúdo salvo, não só o
  título).
