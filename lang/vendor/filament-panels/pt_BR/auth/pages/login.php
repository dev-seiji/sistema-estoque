<?php

// Só as chaves trocadas; o resto vem do Filament (o Laravel junta as duas).
return [
    // Botão "Entrar", como na proposta do visual (D24).
    'form' => [
        'actions' => [
            'authenticate' => [
                'label' => 'Entrar',
            ],
        ],
    ],

    'actions' => [
        'register' => [
            'before' => 'Não tem login?',
            'label' => 'Faça aqui',
        ],
    ],
];
