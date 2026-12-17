<?php

// Só o bloco do upload temporário; as outras chaves vêm de vendor/livewire/livewire/config/livewire.php (mergeConfigFrom).
return [

    'temporary_file_upload' => [
        'disk' => env('LIVEWIRE_TEMPORARY_FILE_UPLOAD_DISK'),
        // Nenhuma tela tem campo de arquivo, mas toda página do painel aceitaria o upload temporário do Livewire
        // (12 MB por arquivo em storage/app/private/livewire-tmp, sem limpeza). Aqui o endpoint recusa todo arquivo
        // antes de gravar. Se um dia entrar um campo de arquivo, trocar por regras próprias (D30).
        'rules' => ['prohibited'],
        'directory' => null,
        'middleware' => null,
        'preview_mimes' => [
            'png', 'gif', 'bmp', 'svg', 'wav', 'mp4',
            'mov', 'avi', 'wmv', 'mp3', 'm4a',
            'jpg', 'jpeg', 'mpga', 'webp', 'wma',
        ],
        'max_upload_time' => 5,
        'cleanup' => true,
    ],

];
