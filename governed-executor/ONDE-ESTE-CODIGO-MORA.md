# Nota de localização

Este diretório guarda o **Governed Executor**, que é um **deployable separado**,
não um módulo deste repositório.

## Por que ele está aqui

Até 05/09/2026 este código existia apenas como cópias soltas (PC, celular e
servidor), sem controle de versão nenhum — uma perda de disco apagaria o
único ativo do ecossistema sem equivalente pronto no mercado. Foi trazido
para cá porque este é o repositório do seu único consumidor
(`polaris.php`, função `polaris_ge_execute()`), e porque preservar hoje vale
mais do que esperar o repositório ideal.

**Quando for possível criar um repositório próprio** (`governed-executor`),
mova esta pasta para lá e apague-a daqui. Nada no `polaris.php` aponta para
este caminho — a ponte procura o executor no servidor, fora da raiz web,
não dentro do repositório.

## Onde ele roda de verdade

O `polaris.php` procura o executor em, nesta ordem:

    <conta>/governed-executor/php/cli/execute_action.php

resolvido a partir de `__DIR__` subindo 2 ou 3 níveis, conforme o deploy
seja o da raiz (`api/`) ou o da pasta separada (`3.0/api/`). Em ambos os
casos o destino fica **fora** de `public_html`, como o `polaris-secrets/`.

## Antes de ligar em produção

Ver `docs/VALIDATION_ROADMAP.md` — em especial a conta de banco com
privilégio mínimo (`sql/07_runtime_account.sql`) e o primeiro conector em
`mode=test`.
