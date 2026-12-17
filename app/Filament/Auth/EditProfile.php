<?php

namespace App\Filament\Auth;

use Filament\Auth\Pages\EditProfile as BaseEditProfile;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Component;

class EditProfile extends BaseEditProfile
{
    // D34: o mesmo e-mail normalizado do cadastro de usuários; o índice único do PostgreSQL diferencia maiúsculas.
    protected function getEmailFormComponent(): Component
    {
        $normalizar = fn (?string $state): ?string => $state === null ? null : mb_strtolower(trim($state));

        /** @var TextInput $email */
        $email = parent::getEmailFormComponent();

        return $email->mutateStateForValidationUsing($normalizar)->dehydrateStateUsing($normalizar);
    }
}
