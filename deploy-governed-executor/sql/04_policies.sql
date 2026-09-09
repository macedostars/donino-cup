-- 04_policies.sql

DELIMITER $$

DROP TRIGGER IF EXISTS trg_alge_no_update$$
CREATE TRIGGER trg_alge_no_update
BEFORE UPDATE ON audit_logs_ge
FOR EACH ROW
BEGIN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'audit_logs_ge é imutável: UPDATE não permitido';
END$$

DROP TRIGGER IF EXISTS trg_alge_no_delete$$
CREATE TRIGGER trg_alge_no_delete
BEFORE DELETE ON audit_logs_ge
FOR EACH ROW
BEGIN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'audit_logs_ge é imutável: DELETE não permitido';
END$$

DROP TRIGGER IF EXISTS trg_approval_no_reopen$$
CREATE TRIGGER trg_approval_no_reopen
BEFORE UPDATE ON approval_requests
FOR EACH ROW
BEGIN
    IF OLD.status IN ('approved','rejected') AND NEW.status = 'pending' THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'approval_requests decididos não podem voltar a pending';
    END IF;
END$$

DELIMITER ;
