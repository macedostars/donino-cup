# Polaris Backend

Backup versionado do backend PHP que roda em produção na HostGator
(domínio starspolaris.com/api). Este repositório existe porque o
código estava rodando no servidor sem nenhum controle de versão.

## Conteúdo

- `polaris.php` — arquivo principal do backend
- `backup.php` — script de backup
- `conectores.php` — conectores do sistema
- `conector-worker.php` — worker de conectores
- `config-referencia-completo.php` — referência de configuração
- `error_log` — log de erros capturado no momento do backup

## Importante

- Este é um **backup de referência**, não um deploy automatizado —
  mudanças aqui não refletem no servidor sozinhas, e mudanças no
  servidor não entram aqui sozinhas.
- Segredos e credenciais (pasta `polaris-secrets` da hospedagem)
  **não estão neste repositório** e não devem ser adicionados aqui.
- Snapshot feito em 03/08/2026 a partir do servidor de produção.
