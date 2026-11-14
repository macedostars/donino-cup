-- Verificação pós-instalação do Polaris Bank (rodar depois de 01, 02, 03 e 04).
-- Resultado esperado: gatilhos_imutabilidade = 4.
-- Se vier menor que 4, o ledger NÃO está protegido: rode 04_ledger_imutavel.sql antes de liberar o Bank.
SELECT COUNT(*) AS gatilhos_imutabilidade
FROM information_schema.triggers
WHERE trigger_schema = DATABASE()
  AND trigger_name IN ('trg_journal_no_update', 'trg_journal_no_delete',
                       'trg_journal_lines_no_update', 'trg_journal_lines_no_delete');
