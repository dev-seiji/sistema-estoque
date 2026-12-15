<?php

// Dados da oficina para cabeçalho legal, termos e tema (Fases 3 e 4). Valores vêm do .env.
return [
    'name' => env('COMPANY_NAME'),
    'cnpj' => env('COMPANY_CNPJ'),
    'address' => env('COMPANY_ADDRESS'),
    'phone' => env('COMPANY_PHONE'),
    'gunsmith_name' => env('COMPANY_GUNSMITH_NAME'),
    'gunsmith_pf_license' => env('COMPANY_GUNSMITH_PF_LICENSE'),
    'privacy_contact' => env('COMPANY_PRIVACY_CONTACT'),
    // WhatsApp do administrador no aviso de "Pedir acesso" (só números, com DDI e DDD); vazio = sem o link.
    'support_whatsapp' => env('COMPANY_SUPPORT_WHATSAPP'),
    'logo_path' => env('COMPANY_LOGO_PATH'),
    // Animação da tela de abertura após o login (relativa a public/); vazio = logo com animação em CSS.
    'loading_path' => env('COMPANY_LOADING_PATH'),
    'primary_color' => env('COMPANY_PRIMARY_COLOR'),
];
