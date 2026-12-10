<?php

// Só as chaves trocadas; o resto vem do Filament (o Laravel junta as duas).
return [
    'title' => 'Pedir acesso',
    'heading' => 'Pedir acesso',
    'actions' => [
        'login' => [
            'before' => 'Já tem login?',
            'label' => 'Entrar',
        ],
    ],
    'form' => [
        'actions' => [
            'register' => [
                'label' => 'Pedir acesso',
            ],
        ],
    ],
];
