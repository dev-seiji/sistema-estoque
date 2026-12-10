<?php

// Só as chaves trocadas; o resto vem do Filament (o Laravel junta as duas).
return [
    'actions' => [
        'register' => [
            'before' => 'Não tem login?',
            'label' => 'Faça aqui',
        ],
    ],
];
