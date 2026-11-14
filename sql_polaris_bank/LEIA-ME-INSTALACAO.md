# Banco do Polaris Bank — ordem de instalação (correção 09/11/2026)

1. `01_polaris_users.sql`
2. `02_bank.sql`
3. `03_ledger.sql`
4. `04_ledger_imutavel.sql` — **obrigatório**. Sem ele, os lançamentos podem ser alterados ou apagados.
5. `05_verificar_instalacao.sql` — deve retornar `gatilhos_imutabilidade = 4`. Se não retornar, não libere o Bank.

Observação: em hospedagem compartilhada, o passo 4 pode ser recusado (erro 1419, log binário). Nesse caso o Bank não deve ser liberado; peça ao suporte o privilégio necessário ou use a conferência diária (reconcile).

`play_database.sql` é independente do Bank.
