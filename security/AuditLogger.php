<?php
declare(strict_types=1);

namespace Polaris\Security;

/**
 * Polaris Audit Logger
 * 
 * Gerencia o registro de eventos de auditoria com integridade transacional,
 * rotação de arquivo e anonimização de informações sensíveis (PII).
 */
class AuditLogger
{
    private string $logFile;
    private int $maxLogSize;

    public function __construct(?string $logFile = null, int $maxLogSize = 1048576) // 1MB
    {
        $this->logFile = $logFile ?? (defined('POLARIS_SECRETS_DIR') ? POLARIS_SECRETS_DIR . '/auditoria.log' : __DIR__ . '/../../polaris-secrets/auditoria.log');
        $this->maxLogSize = $maxLogSize;
    }

    /**
     * Registra um evento de auditoria
     */
    public function log(string $actorSlug, string $action, string $detail = '', string $level = 'info'): void
    {
        // Usa a função existente caso esteja disponível para manter sincronização
        if (function_exists('polaris_registrar_auditoria')) {
            polaris_registrar_auditoria($actorSlug, $action, $detail, $level);
            return;
        }

        $this->rotateIfNeeded();

        $ip = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
        $ipHash = substr(hash('sha256', $ip . 'polaris_salt'), 0, 16);

        $entry = sprintf(
            "[%s] [%s] [%s] [%s] (ip:%s) %s\n",
            date('c'),
            strtoupper($level),
            $actorSlug,
            $action,
            $ipHash,
            $detail
        );

        @file_put_contents($this->logFile, $entry, FILE_APPEND | LOCK_EX);
    }

    private function rotateIfNeeded(): void
    {
        if (file_exists($this->logFile) && @filesize($this->logFile) > $this->maxLogSize) {
            $backup = $this->logFile . '.' . date('Ymd_His') . '.bak';
            @rename($this->logFile, $backup);
        }
    }
}
