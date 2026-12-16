<?php

// Backup diário (Fase 5): o script grava o log, o BackupStatusWidget lê. Ler sempre config('backup.log_path'), nunca env() (F5-021).
return [
    // ?: e não o padrão do env(): "BACKUP_LOG_PATH=" vazio (como no .env.example) também cai no caminho padrão no Windows.
    'log_path' => env('BACKUP_LOG_PATH') ?: 'C:\ProgramData\SistemaEstoque\logs\backup.log',
];
