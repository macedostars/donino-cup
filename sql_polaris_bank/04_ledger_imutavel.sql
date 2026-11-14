-- Polaris Bank · Imutabilidade do ledger (OBRIGATÓRIO, rode DEPOIS do 03_ledger.sql)
-- Bloqueia UPDATE e DELETE em polaris_journal e polaris_journal_lines: lançamento não se edita nem se apaga,
-- só se corrige com novo lançamento (estorno). Até 09/11/2026 ficava fora da instalação padrão;
-- agora faz parte do passo a passo. Confirme com 05_verificar_instalacao.sql (deve dar 4).
--
-- Avisos:
--  * No phpMyAdmin, cole na aba SQL (ele aceita DELIMITER). Precisa do privilégio TRIGGER.
--  * Com log binário ligado, hospedagem compartilhada pode recusar (erro 1419, exige SUPER ou
--    log_bin_trust_function_creators=1). Se recusar, pergunte ao suporte; sem os gatilhos, use a
--    conferência (reconcile) todo dia.
--  * TRUNCATE e DROP TABLE NÃO disparam gatilhos. Em banco de teste, para limpar, use DROP TABLE e rode o 03 de novo.
--  * O serviço nunca faz UPDATE/DELETE nessas duas tabelas; polaris_accounts e polaris_withdrawals continuam atualizáveis.

DROP TRIGGER IF EXISTS trg_journal_no_update;
DROP TRIGGER IF EXISTS trg_journal_no_delete;
DROP TRIGGER IF EXISTS trg_journal_lines_no_update;
DROP TRIGGER IF EXISTS trg_journal_lines_no_delete;

DELIMITER $$

CREATE TRIGGER trg_journal_no_update BEFORE UPDATE ON polaris_journal
FOR EACH ROW BEGIN
  SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'polaris_journal é imutável: use um lançamento de estorno';
END$$

CREATE TRIGGER trg_journal_no_delete BEFORE DELETE ON polaris_journal
FOR EACH ROW BEGIN
  SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'polaris_journal é imutável: use um lançamento de estorno';
END$$

CREATE TRIGGER trg_journal_lines_no_update BEFORE UPDATE ON polaris_journal_lines
FOR EACH ROW BEGIN
  SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'polaris_journal_lines é imutável: use um lançamento de estorno';
END$$

CREATE TRIGGER trg_journal_lines_no_delete BEFORE DELETE ON polaris_journal_lines
FOR EACH ROW BEGIN
  SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'polaris_journal_lines é imutável: use um lançamento de estorno';
END$$

DELIMITER ;

-- Teste (deve FALHAR com "é imutável"):
--   UPDATE polaris_journal SET kind = 'x' WHERE id = 1;
--   DELETE FROM polaris_journal_lines WHERE id = 1;
