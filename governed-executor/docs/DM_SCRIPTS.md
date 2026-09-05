# DM Scripts — Governed Executor

> Nota: sem prova de campo ainda (ver SALES_PACKAGE.md) — usar linguagem que
> não prometa case real até haver um.

## Abertura fria (LinkedIn/e-mail, decisor técnico)

```
Oi [nome], vi que vocês estão avaliando dar mais autonomia pra IA em
[marketing/atendimento/operação]. A trava normal nesses projetos é
governança: como aprovar um agente que às vezes precisa agir de verdade
(publicar, pagar, mensagem) sem abrir mão de controle.

Construí um kernel que resolve isso na camada técnica: toda ação de risco
passa por aprovação obrigatória, cada tentativa fica em log que não pode
ser apagado nem pelo admin, e existe kill switch pra emergência.

Vale 15 min pra eu mostrar como funciona?
```

## Follow-up (sem resposta em 3-4 dias)

```
[nome], só reforçando — o ponto principal do que mostrei é que a
governança não depende de "confiar" no agente, é tecnicamente impossível
ele fazer uma ação sensível sem aprovação explícita. Faz sentido uma
conversa rápida?
```

## Resposta a objeção "já temos processo de aprovação manual"

```
Faz sentido, mas processo manual depende de alguém lembrar de seguir o
processo. Aqui a trava está no código: mesmo que o agente "esqueça" ou
seja manipulado por um prompt malicioso, a ação de alto risco não executa
sem aprovação registrada — o bloqueio não depende de disciplina humana.
```
